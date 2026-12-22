<?php

declare(strict_types=1);

namespace Clicktrack\Http;

final class Request
{
    private ?string $rawBody;

    public function __construct(
        public readonly string $method,
        public readonly string $path,
        public readonly array $query = [],
        public readonly array $post = [],
        public readonly array $server = [],
        ?string $rawBody = null,
    ) {
        $this->rawBody = $rawBody;
    }

    public static function capture(): self
    {
        $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
        if ($path !== '/') $path = rtrim($path, '/');
        return new self(strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')), $path, $_GET, $_POST, $_SERVER);
    }

    public function input(string $key, mixed $default = null): mixed
    {
        return $this->post[$key] ?? $this->query[$key] ?? $default;
    }

    public function string(string $key, string $default = ''): string
    {
        $value = $this->input($key, $default);
        return is_scalar($value) ? trim((string) $value) : $default;
    }

    public function json(): array
    {
        return json_decode_array($this->raw(), []);
    }

    public function raw(int $maxBytes = 1048576): string
    {
        if ($this->rawBody === null) {
            $stream = @fopen('php://input', 'rb');
            $this->rawBody = $stream ? (string) stream_get_contents($stream, $maxBytes) : '';
            if ($stream) fclose($stream);
        }
        return $this->rawBody;
    }

    public function header(string $name, ?string $default = null): ?string
    {
        $upper = strtoupper(str_replace('-', '_', $name));
        if ($upper === 'CONTENT_TYPE' || $upper === 'CONTENT_LENGTH') {
            return isset($this->server[$upper]) ? (string) $this->server[$upper] : $default;
        }
        if ($upper === 'AUTHORIZATION' && isset($this->server['REDIRECT_HTTP_AUTHORIZATION'])) {
            return (string) $this->server['REDIRECT_HTTP_AUTHORIZATION'];
        }
        $key = 'HTTP_' . $upper;
        return isset($this->server[$key]) ? (string) $this->server[$key] : $default;
    }

    public function ip(): string
    {
        if ((bool) config('app.trust_proxy', false)) {
            $forwarded = (string) $this->header('X-Forwarded-For', '');
            $first = trim(explode(',', $forwarded)[0]);
            if ($first !== '' && filter_var($first, FILTER_VALIDATE_IP)) return $first;
        }
        return (string) ($this->server['REMOTE_ADDR'] ?? '0.0.0.0');
    }

    public function userAgent(): string
    {
        return substr((string) $this->header('User-Agent', ''), 0, 255);
    }

    public function bearerToken(): ?string
    {
        $auth = (string) $this->header('Authorization', '');
        if (preg_match('/^Bearer\s+(\S+)$/i', $auth, $m)) return $m[1];
        $alt = $this->header('X-Api-Key');
        return $alt !== null && $alt !== '' ? trim($alt) : null;
    }

    public function wantsJson(): bool
    {
        return str_starts_with($this->path, '/api/')
            || str_contains((string) $this->header('Accept', ''), 'application/json');
    }
}
