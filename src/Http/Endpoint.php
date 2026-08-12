<?php

declare(strict_types=1);

namespace MarylandEoc\Http;

use Throwable;

final class Endpoint
{
    /** @param callable(): array<string, mixed>|list<mixed> $handler */
    public static function run(callable $handler): never
    {
        $requestId = bin2hex(random_bytes(8));
        header('X-Request-ID: ' . $requestId);

        try {
            JsonResponse::send([
                'ok' => true,
                'data' => $handler(),
                'generated_at' => date(DATE_ATOM),
            ]);
        } catch (Throwable $exception) {
            error_log(json_encode([
                'message' => 'Dashboard endpoint failed',
                'request_id' => $requestId,
                'exception' => $exception::class,
                'error' => $exception->getMessage(),
            ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

            JsonResponse::send([
                'ok' => false,
                'error' => 'Dashboard query failed.',
                'request_id' => $requestId,
            ], 500);
        }
    }
}

