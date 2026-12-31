<?php

declare(strict_types=1);

namespace Clicktrack\Controllers;

use Clicktrack\Http\Request;
use Clicktrack\Http\Response;
use Clicktrack\Repositories\CheckRepository;
use Clicktrack\Services\BadgeRenderer;

/**
 * Public status badges. The badge key is separate from the ping token, so
 * publishing a badge never exposes the URL that can change a check's status.
 *
 *   /badge/{key}.svg   SVG image   (?label=nightly%20backup to change the label)
 *   /badge/{key}.json  shields.io endpoint JSON
 */
final class BadgeController extends Controller
{
    public function svg(Request $request, string $key): Response
    {
        [$label, $status] = $this->resolve($request, $key);
        return (new Response((new BadgeRenderer())->svg($label, $status), 200, ['Content-Type' => 'image/svg+xml; charset=utf-8']))
            ->withHeader('Cache-Control', 'no-cache, max-age=0')
            ->withHeader('Access-Control-Allow-Origin', '*');
    }

    public function json(Request $request, string $key): Response
    {
        [$label, $status] = $this->resolve($request, $key);
        return Response::json((new BadgeRenderer())->shields($label, $status))
            ->withHeader('Cache-Control', 'no-cache, max-age=0')
            ->withHeader('Access-Control-Allow-Origin', '*');
    }

    /** @return array{0:string,1:string} */
    private function resolve(Request $request, string $key): array
    {
        $check = (new CheckRepository())->findByBadgeKey($key);
        $label = substr(trim((string) ($request->query['label'] ?? '')), 0, 40);
        if ($check === null) return [$label !== '' ? $label : 'check', 'unknown'];
        return [$label !== '' ? $label : (string) $check['name'], (string) $check['status']];
    }
}
