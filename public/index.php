<?php

declare(strict_types=1);

use Clicktrack\Bootstrap;
use Clicktrack\Controllers\ApiController;
use Clicktrack\Controllers\ApiKeyController;
use Clicktrack\Controllers\AuditController;
use Clicktrack\Controllers\AuthController;
use Clicktrack\Controllers\BadgeController;
use Clicktrack\Controllers\ChannelController;
use Clicktrack\Controllers\CheckController;
use Clicktrack\Controllers\DashboardController;
use Clicktrack\Controllers\HealthController;
use Clicktrack\Controllers\NotificationController;
use Clicktrack\Controllers\PingController;
use Clicktrack\Controllers\SettingsController;
use Clicktrack\Controllers\SetupController;
use Clicktrack\Database;
use Clicktrack\Http\HttpException;
use Clicktrack\Http\Request;
use Clicktrack\Http\Response;
use Clicktrack\Http\Router;
use Clicktrack\Http\View;
use Clicktrack\Support\Log;

require_once dirname(__DIR__) . '/src/Bootstrap.php';
Bootstrap::autoload();

$request = Request::capture();

// Pings, badges, the API and health checks never need a session cookie.
$stateless = (bool) preg_match('#^/(ping|badge|api|health)(/|$)#', $request->path);

try {
    Bootstrap::boot(!$stateless);
    Database::ensureSchema();
} catch (Throwable $e) {
    error_log('Clicktrack boot failed: ' . $e->getMessage());
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    echo "Clicktrack could not start. Run `php cli/doctor.php` on the server for details.\n";
    exit;
}

$router = new Router();

// Public
$router->get('/health', [HealthController::class, 'show']);
$router->add(['GET', 'POST'], '/ping/{token}', [PingController::class, 'handle']);
$router->add(['GET', 'POST'], '/ping/{token}/{action}', [PingController::class, 'handle']);
$router->add(['OPTIONS'], '/ping/{token}', [PingController::class, 'options']);
$router->add(['OPTIONS'], '/ping/{token}/{action}', [PingController::class, 'options']);
$router->get('/badge/{key}.svg', [BadgeController::class, 'svg']);
$router->get('/badge/{key}.json', [BadgeController::class, 'json']);

// Account
$router->get('/setup', [SetupController::class, 'show']);
$router->post('/setup', [SetupController::class, 'store']);
$router->get('/login', [AuthController::class, 'show']);
$router->post('/login', [AuthController::class, 'login']);
$router->post('/logout', [AuthController::class, 'logout']);

// Dashboard
$router->get('/', [DashboardController::class, 'index']);
$router->get('/checks', [CheckController::class, 'index']);
$router->get('/checks/create', [CheckController::class, 'create']);
$router->get('/checks/cron-preview', [CheckController::class, 'cronPreview']);
$router->post('/checks', [CheckController::class, 'store']);
$router->get('/checks/{id}', [CheckController::class, 'show']);
$router->get('/checks/{id}/edit', [CheckController::class, 'edit']);
$router->add(['PUT'], '/checks/{id}', [CheckController::class, 'update']);
$router->add(['DELETE'], '/checks/{id}', [CheckController::class, 'destroy']);
$router->post('/checks/{id}/pause', [CheckController::class, 'pause']);
$router->post('/checks/{id}/resume', [CheckController::class, 'resume']);
$router->post('/checks/{id}/rotate-token', [CheckController::class, 'rotateToken']);

$router->get('/channels', [ChannelController::class, 'index']);
$router->get('/channels/create', [ChannelController::class, 'create']);
$router->post('/channels', [ChannelController::class, 'store']);
$router->get('/channels/{id}/edit', [ChannelController::class, 'edit']);
$router->add(['PUT'], '/channels/{id}', [ChannelController::class, 'update']);
$router->add(['DELETE'], '/channels/{id}', [ChannelController::class, 'destroy']);
$router->post('/channels/{id}/test', [ChannelController::class, 'test']);

$router->get('/alerts', [NotificationController::class, 'index']);
$router->post('/alerts/{id}/retry', [NotificationController::class, 'retry']);

$router->get('/api-keys', [ApiKeyController::class, 'index']);
$router->post('/api-keys', [ApiKeyController::class, 'store']);
$router->post('/api-keys/{id}/revoke', [ApiKeyController::class, 'revoke']);

$router->get('/settings', [SettingsController::class, 'index']);
$router->post('/settings/retention', [SettingsController::class, 'retention']);
$router->post('/settings/profile', [SettingsController::class, 'profile']);
$router->post('/settings/password', [SettingsController::class, 'password']);
$router->get('/audit', [AuditController::class, 'index']);

// JSON API v1
$router->get('/api/v1/checks', [ApiController::class, 'listChecks']);
$router->post('/api/v1/checks', [ApiController::class, 'createCheck']);
$router->get('/api/v1/checks/{id}', [ApiController::class, 'getCheck']);
$router->add(['PATCH', 'PUT'], '/api/v1/checks/{id}', [ApiController::class, 'updateCheck']);
$router->add(['DELETE'], '/api/v1/checks/{id}', [ApiController::class, 'deleteCheck']);
$router->post('/api/v1/checks/{id}/pause', [ApiController::class, 'pauseCheck']);
$router->post('/api/v1/checks/{id}/resume', [ApiController::class, 'resumeCheck']);
$router->get('/api/v1/checks/{id}/pings', [ApiController::class, 'listPings']);
$router->get('/api/v1/checks/{id}/flips', [ApiController::class, 'listFlips']);
$router->get('/api/v1/channels', [ApiController::class, 'listChannels']);

try {
    $response = $router->dispatch($request);
} catch (HttpException $e) {
    $response = $e->response;
    $plain = str_starts_with($response->headers['Content-Type'] ?? '', 'text/plain');
    if ($response->status === 404 && $plain && str_starts_with($request->path, '/api/')) {
        $response = Response::json(['error' => 'not_found', 'message' => 'Unknown endpoint.'], 404);
    } elseif ($response->status === 404 && $plain && !$stateless) {
        $response = Response::html(View::render('errors.404', ['title' => 'Not found'], 'plain'), 404);
    }
} catch (Throwable $e) {
    Log::error($e->getMessage(), ['file' => $e->getFile(), 'line' => $e->getLine(), 'path' => $request->path]);
    $debug = (bool) config('app.debug', false);
    $response = $request->wantsJson()
        ? Response::json(['error' => 'server_error', 'message' => $debug ? $e->getMessage() : 'Something went wrong.'], 500)
        : Response::html(View::render('errors.500', ['title' => 'Server error', 'error' => $debug ? $e : null], 'plain'), 500);
}

// Security headers for every response.
$response = $response
    ->withHeader('X-Content-Type-Options', 'nosniff')
    ->withHeader('Referrer-Policy', 'same-origin');
if (!$stateless) {
    $response = $response
        ->withHeader('X-Frame-Options', 'DENY')
        ->withHeader('Content-Security-Policy', "default-src 'self'; img-src 'self' data:; style-src 'self'; script-src 'self'; connect-src 'self'; frame-ancestors 'none'; base-uri 'self'; form-action 'self'")
        ->withHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');
}

$response->send($request->method !== 'HEAD');
