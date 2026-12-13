<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Utilidad para emitir respuestas HTTP/JSON uniformes sin llamar a exit.
 */
final class Response
{
    public static function sendHeaders(array $headers): void
    {
        if (headers_sent()) {
            return;
        }
        foreach ($headers as $name => $value) {
            header("$name: $value");
        }
    }

    public static function json(array $data = [], int $status = 200): void
    {
        http_response_code($status);
        self::sendHeaders(['Content-Type' => 'application/json; charset=utf-8']);
        echo json_encode(['success' => true] + $data, JSON_UNESCAPED_UNICODE);
    }

    public static function error(string $msg, int $status = 400): void
    {
        http_response_code($status);
        self::sendHeaders(['Content-Type' => 'application/json; charset=utf-8']);
        echo json_encode(['success' => false, 'error' => $msg], JSON_UNESCAPED_UNICODE);
    }

    public static function jsonRaw(
        array $data,
        int $status = 200,
        int $flags = JSON_UNESCAPED_UNICODE,
        array $headers = []
    ): void {
        http_response_code($status);
        self::sendHeaders(['Content-Type' => 'application/json; charset=utf-8'] + $headers);
        echo json_encode($data, $flags);
    }

    public static function binary(string $content, array $headers = [], int $status = 200): void
    {
        http_response_code($status);
        self::sendHeaders($headers);
        echo $content;
    }
}
