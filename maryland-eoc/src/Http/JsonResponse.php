<?php

declare(strict_types=1);

namespace MarylandEoc\Http;

use JsonException;

final class JsonResponse
{
    /** @param array<string, mixed>|list<mixed> $payload */
    public static function send(array $payload, int $status = 200): never
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

        try {
            echo json_encode(
                $payload,
                JSON_THROW_ON_ERROR
                | JSON_UNESCAPED_SLASHES
                | JSON_UNESCAPED_UNICODE
                | JSON_INVALID_UTF8_SUBSTITUTE
            );
        } catch (JsonException) {
            http_response_code(500);
            echo '{"ok":false,"error":"Response encoding failed."}';
        }

        exit;
    }
}

