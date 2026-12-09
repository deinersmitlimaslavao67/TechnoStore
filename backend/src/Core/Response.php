<?php

namespace App\Core;

/**
 * Utilidad para emitir respuestas JSON uniformes y finalizar la ejecución.
 */
final class Response
{
    public static function json(array $data = [], int $status = 200): never
    {
        http_response_code($status);
        if (!headers_sent()) {
            header('Content-Type: application/json; charset=utf-8');
        }
        echo json_encode(['success' => true] + $data, JSON_UNESCAPED_UNICODE);
        exit;
    }

    public static function error(string $msg, int $status = 400): never
    {
        http_response_code($status);
        if (!headers_sent()) {
            header('Content-Type: application/json; charset=utf-8');
        }
        echo json_encode(['success' => false, 'error' => $msg], JSON_UNESCAPED_UNICODE);
        exit;
    }
}
