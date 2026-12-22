<?php

declare(strict_types=1);

namespace Clicktrack\Http;

use RuntimeException;

/** Thrown to stop handling and send a specific response (redirects, 403, 404, 419...). */
final class HttpException extends RuntimeException
{
    public function __construct(public readonly Response $response)
    {
        parent::__construct('HTTP ' . $response->status, $response->status);
    }

    public static function notFound(string $message = 'Not found'): self
    {
        return new self(Response::text($message, 404));
    }
}
