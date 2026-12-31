<?php

declare(strict_types=1);

namespace Clicktrack\Controllers;

use Clicktrack\Http\HttpException;
use Clicktrack\Http\Request;
use Clicktrack\Http\Response;
use Clicktrack\Repositories\AuditRepository;
use Clicktrack\Repositories\ChannelRepository;
use Clicktrack\Repositories\CheckRepository;
use Clicktrack\Repositories\FlipRepository;
use Clicktrack\Repositories\PingRepository;
use Clicktrack\Schedule\Schedule;
use Clicktrack\Services\ApiAuthenticator;
use Clicktrack\Services\CheckValidator;
use Clicktrack\Services\StatusService;
use Clicktrack\Support\Clock;

/**
 * JSON API, authenticated with "Authorization: Bearer ct_...".
 * See docs/API.md for the full reference.
 */
final class ApiController extends Controller
{
    private ?array $key = null;

    public function listChecks(Request $request): Response
    {
        $this->authenticate($request);
        $checks = (new CheckRepository())->list([
            'status' => (string) ($request->query['status'] ?? ''),
            'tag' => (string) ($request->query['tag'] ?? ''),
            'q' => (string) ($request->query['q'] ?? ''),
        ]);
        return Response::json(['checks' => array_map([$this, 'serializeCheck'], $checks)]);
    }

    public function getCheck(Request $request, string $id): Response
    {
        $this->authenticate($request);
        $check = $this->check($id);
        $data = $this->serializeCheck($check);
        $data['channels'] = (new CheckRepository())->channelIds((int) $check['id']);
        return Response::json(['check' => $data]);
    }

    public function createCheck(Request $request): Response
    {
        $this->authenticate($request);
        $input = $request->json();
        [$data, $errors, $channelIds] = (new CheckValidator())->validate($input);
        if ($errors) return $this->validationError($errors);

        $checks = new CheckRepository();
        $id = $checks->create($data);
        $channels = array_key_exists('channels', $input)
            ? $this->validChannels($channelIds)
            : array_map('intval', array_column(array_filter((new ChannelRepository())->listAll(), static fn ($c) => (int) $c['is_active'] === 1), 'id'));
        $checks->syncChannels($id, $channels);
        $this->record($request, 'check.created', $id, ['name' => $data['name']]);
        return Response::json(['check' => $this->serializeCheck((array) $checks->find($id))], 201);
    }

    public function updateCheck(Request $request, string $id): Response
    {
        $this->authenticate($request);
        $check = $this->check($id);
        $input = $request->json();
        [$data, $errors, $channelIds] = (new CheckValidator())->validate($input, $check);
        if ($errors) return $this->validationError($errors);

        $checks = new CheckRepository();
        $checks->update((int) $check['id'], $data);
        if (array_key_exists('channels', $input)) $checks->syncChannels((int) $check['id'], $this->validChannels($channelIds));
        $this->record($request, 'check.updated', (int) $check['id']);
        return Response::json(['check' => $this->serializeCheck((array) $checks->find((int) $check['id']))]);
    }

    public function deleteCheck(Request $request, string $id): Response
    {
        $this->authenticate($request);
        $check = $this->check($id);
        (new CheckRepository())->delete((int) $check['id']);
        $this->record($request, 'check.deleted', (int) $check['id'], ['name' => $check['name']]);
        return Response::json(['deleted' => true, 'id' => (int) $check['id']]);
    }

    public function pauseCheck(Request $request, string $id): Response
    {
        $this->authenticate($request);
        $check = $this->check($id);
        (new StatusService())->pause($check);
        $this->record($request, 'check.paused', (int) $check['id']);
        return Response::json(['check' => $this->serializeCheck((array) (new CheckRepository())->find((int) $check['id']))]);
    }

    public function resumeCheck(Request $request, string $id): Response
    {
        $this->authenticate($request);
        $check = $this->check($id);
        (new StatusService())->resume($check);
        $this->record($request, 'check.resumed', (int) $check['id']);
        return Response::json(['check' => $this->serializeCheck((array) (new CheckRepository())->find((int) $check['id']))]);
    }

    public function listPings(Request $request, string $id): Response
    {
        $this->authenticate($request);
        $check = $this->check($id);
        $limit = max(1, min(500, (int) ($request->query['limit'] ?? 50)));
        $before = isset($request->query['before']) && ctype_digit((string) $request->query['before']) ? (int) $request->query['before'] : null;
        $pings = (new PingRepository())->forCheck((int) $check['id'], $limit, $before);
        return Response::json(['pings' => array_map(static fn (array $p): array => [
            'id' => (int) $p['id'],
            'kind' => $p['kind'],
            'exit_code' => $p['exit_code'] === null ? null : (int) $p['exit_code'],
            'duration_ms' => $p['duration_ms'] === null ? null : (int) $p['duration_ms'],
            'method' => $p['method'],
            'body' => $p['body'],
            'source_ip' => $p['source_ip'],
            'user_agent' => $p['user_agent'],
            'received_at' => iso_time($p['received_at']),
        ], $pings)]);
    }

    public function listFlips(Request $request, string $id): Response
    {
        $this->authenticate($request);
        $check = $this->check($id);
        $flips = (new FlipRepository())->forCheck((int) $check['id'], max(1, min(500, (int) ($request->query['limit'] ?? 50))));
        return Response::json(['flips' => array_map(static fn (array $f): array => [
            'id' => (int) $f['id'],
            'from' => $f['from_status'],
            'to' => $f['to_status'],
            'reason' => $f['reason'],
            'at' => iso_time($f['created_at']),
        ], $flips)]);
    }

    public function listChannels(Request $request): Response
    {
        $this->authenticate($request);
        return Response::json(['channels' => array_map(static fn (array $c): array => [
            'id' => (int) $c['id'],
            'name' => $c['name'],
            'type' => $c['type'],
            'active' => (int) $c['is_active'] === 1,
        ], (new ChannelRepository())->listAll())]);
    }

    public function serializeCheck(array $c): array
    {
        return [
            'id' => (int) $c['id'],
            'name' => $c['name'],
            'slug' => $c['slug'],
            'description' => $c['description'],
            'tags' => $c['tags'] === '' ? [] : explode(' ', (string) $c['tags']),
            'status' => $c['status'],
            'schedule' => [
                'kind' => $c['schedule_kind'],
                'interval_seconds' => $c['schedule_kind'] === 'interval' ? (int) $c['interval_seconds'] : null,
                'cron_expression' => $c['schedule_kind'] === 'cron' ? $c['cron_expression'] : null,
                'timezone' => $c['timezone'],
                'description' => Schedule::describe($c),
            ],
            'grace_seconds' => (int) $c['grace_seconds'],
            'max_runtime_seconds' => $c['max_runtime_seconds'] === null ? null : (int) $c['max_runtime_seconds'],
            'last_ping_at' => iso_time($c['last_ping_at']),
            'last_duration_ms' => $c['last_duration_ms'] === null ? null : (int) $c['last_duration_ms'],
            'next_due_at' => iso_time($c['next_due_at']),
            'status_changed_at' => iso_time($c['status_changed_at']),
            'ping_url' => app_url('ping/' . $c['ping_token']),
            'badge_url' => app_url('badge/' . $c['badge_key'] . '.svg'),
            'dashboard_url' => app_url('checks/' . (int) $c['id']),
            'created_at' => iso_time($c['created_at']),
            'updated_at' => iso_time($c['updated_at']),
        ];
    }

    private function authenticate(Request $request): void
    {
        $this->key = (new ApiAuthenticator())->authenticate($request);
    }

    private function check(string $id): array
    {
        $check = ctype_digit($id) ? (new CheckRepository())->find((int) $id) : null;
        if (!$check) throw new HttpException(Response::json(['error' => 'not_found', 'message' => 'No check with that ID.'], 404));
        return $check;
    }

    private function validationError(array $errors): Response
    {
        return Response::json(['error' => 'validation_failed', 'message' => 'Some fields are invalid.', 'fields' => $errors], 422);
    }

    /** @param int[] $ids @return int[] */
    private function validChannels(array $ids): array
    {
        $existing = array_map('intval', array_column((new ChannelRepository())->listAll(), 'id'));
        return array_values(array_intersect($ids, $existing));
    }

    private function record(Request $request, string $action, ?int $id, array $context = []): void
    {
        (new AuditRepository())->record(null, $action, 'check', $id, $context + ['api_key' => $this->key['key_prefix'] ?? ''], $request->ip());
    }
}
