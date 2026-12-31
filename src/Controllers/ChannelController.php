<?php

declare(strict_types=1);

namespace Clicktrack\Controllers;

use Clicktrack\Http\Flash;
use Clicktrack\Http\Request;
use Clicktrack\Http\Response;
use Clicktrack\Repositories\ChannelRepository;
use Clicktrack\Services\Channels\ChannelRegistry;
use Clicktrack\Services\NotificationDispatcher;

final class ChannelController extends Controller
{
    public function index(Request $request): Response
    {
        $this->requireUser();
        $repo = new ChannelRepository();
        $channels = $repo->listAll();
        $types = ChannelRegistry::all();
        $summaries = [];
        foreach ($channels as $channel) {
            $config = $repo->config($channel);
            $summaries[(int) $channel['id']] = $config === null
                ? '⚠ settings unreadable (APP_KEY changed?)'
                : (isset($types[$channel['type']]) ? $types[$channel['type']]->summary($config) : '');
        }
        return $this->view('channels.index', [
            'title' => 'Alert channels',
            'channels' => $channels,
            'types' => $types,
            'summaries' => $summaries,
            'usage' => $repo->usageCounts(),
        ]);
    }

    public function create(Request $request): Response
    {
        $this->requireUser();
        $type = (string) ($request->query['type'] ?? 'email');
        if (!ChannelRegistry::exists($type)) $type = 'email';
        return $this->view('channels.create', [
            'title' => 'New alert channel',
            'channel' => null,
            'type' => $type,
            'types' => ChannelRegistry::all(),
            'config' => [],
            'old' => Flash::pullOld(),
            'errors' => Flash::take('errors', []),
        ]);
    }

    public function store(Request $request): Response
    {
        $this->requireUser();
        $this->verifyCsrf($request);
        $type = $request->string('type');
        if (!ChannelRegistry::exists($type)) return $this->backWithErrors('/channels/create', $request->post, ['type' => 'Choose a channel type.']);

        $name = $request->string('name');
        [$config, $errors] = ChannelRegistry::get($type)->validate((array) ($request->post['config'] ?? []));
        if ($name === '') $errors['name'] = 'Give the channel a name.';
        if ($errors) return $this->backWithErrors('/channels/create?type=' . urlencode($type), $request->post, $errors);

        $repo = new ChannelRepository();
        $id = $repo->create(substr($name, 0, 120), $type, $config);
        if ($request->input('attach_all') === '1') $repo->attachToAllChecks($id);
        $this->audit($request, 'channel.created', 'channel', $id, ['type' => $type, 'name' => $name]);
        $this->flash('success', 'Channel added. Use "Send test" to make sure it works.');
        return $this->redirect('/channels');
    }

    public function edit(Request $request, string $id): Response
    {
        $this->requireUser();
        $channel = $this->findChannel($id);
        $config = (new ChannelRepository())->config($channel) ?? [];
        return $this->view('channels.edit', [
            'title' => 'Edit ' . $channel['name'],
            'channel' => $channel,
            'type' => $channel['type'],
            'types' => ChannelRegistry::all(),
            'config' => $config,
            'old' => Flash::pullOld(),
            'errors' => Flash::take('errors', []),
        ]);
    }

    public function update(Request $request, string $id): Response
    {
        $this->requireUser();
        $this->verifyCsrf($request);
        $channel = $this->findChannel($id);
        $repo = new ChannelRepository();
        $name = $request->string('name');
        [$config, $errors] = ChannelRegistry::get((string) $channel['type'])->validate((array) ($request->post['config'] ?? []), $repo->config($channel) ?? []);
        if ($name === '') $errors['name'] = 'Give the channel a name.';
        if ($errors) return $this->backWithErrors('/channels/' . $channel['id'] . '/edit', $request->post, $errors);

        $repo->update((int) $channel['id'], substr($name, 0, 120), $config, $request->input('is_active') === '1');
        $this->audit($request, 'channel.updated', 'channel', (int) $channel['id']);
        $this->flash('success', 'Channel saved.');
        return $this->redirect('/channels');
    }

    public function destroy(Request $request, string $id): Response
    {
        $this->requireUser();
        $this->verifyCsrf($request);
        $channel = $this->findChannel($id);
        (new ChannelRepository())->delete((int) $channel['id']);
        $this->audit($request, 'channel.deleted', 'channel', (int) $channel['id'], ['name' => $channel['name']]);
        $this->flash('success', 'Channel deleted.');
        return $this->redirect('/channels');
    }

    public function test(Request $request, string $id): Response
    {
        $this->requireUser();
        $this->verifyCsrf($request);
        $channel = $this->findChannel($id);
        $error = (new NotificationDispatcher())->sendTest($channel);
        $this->audit($request, 'channel.tested', 'channel', (int) $channel['id'], ['ok' => $error === null]);
        $error === null
            ? $this->flash('success', 'Test alert sent to "' . $channel['name'] . '".')
            : $this->flash('error', 'Test alert failed: ' . $error);
        return $this->redirect('/channels');
    }

    private function findChannel(string $id): array
    {
        $channel = ctype_digit($id) ? (new ChannelRepository())->find((int) $id) : null;
        if (!$channel) throw $this->notFound();
        return $channel;
    }
}
