<?php

namespace App\Controllers;

use DirectoryIterator;

/**
 * Controlador para listar los anexos y documentos del proyecto por categoría.
 */
class ResourceController
{
    private const CATEGORIES = [
        'srs'              => 'docs/Anexos/SRS',
        'mer'              => 'docs/Anexos/MER',
        'pac'              => 'docs/PAC',
        'quality'          => 'docs/Herramientas de calidad',
        'user_manual'      => 'docs/Anexos/Manuales/Usuario',
        'technical_manual' => 'docs/Anexos/Manuales/Tecnico',
    ];

    private const ALLOWED_EXTENSIONS = [
        'pdf', 'drawio', 'doc', 'docx', 'odt', 'rtf',
        'xls', 'xlsx', 'ods', 'csv', 'ppt', 'pptx', 'odp',
        'png', 'jpg', 'jpeg', 'gif', 'webp',
    ];

    public static function collect(?string $rootDir = null): array
    {
        $root = realpath($rootDir ?? dirname(__DIR__, 3));
        if ($root === false) {
            return [];
        }

        $result = [];
        foreach (self::CATEGORIES as $id => $relativeDirectory) {
            $result[$id] = [];
            $directory = realpath($root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativeDirectory));
            if ($directory === false || !is_dir($directory)) {
                continue;
            }

            foreach (new DirectoryIterator($directory) as $entry) {
                if ($entry->isDot() || !$entry->isFile() || $entry->isLink()) {
                    continue;
                }

                $extension = strtolower($entry->getExtension());
                if (!in_array($extension, self::ALLOWED_EXTENSIONS, true)) {
                    continue;
                }

                $path = realpath($entry->getPathname());
                if ($path === false || dirname($path) !== $directory) {
                    continue;
                }

                $relativePath = $relativeDirectory . '/' . $entry->getFilename();
                $encodedPath  = implode('/', array_map('rawurlencode', explode('/', $relativePath)));
                $name         = $entry->getBasename('.' . $entry->getExtension());

                if ($id === 'srs' && stripos($name, 'v2.0') !== false) {
                    $name = 'SRS 2.0';
                } elseif ($id === 'srs' && stripos($name, 'SRS') !== false) {
                    $name = 'SRS original';
                } elseif ($id === 'mer' && stripos($name, 'MER') !== false) {
                    $name = 'Modelo entidad-relación';
                }

                $result[$id][] = [
                    'name'      => $name,
                    'extension' => $extension,
                    'url'       => $encodedPath,
                ];
            }

            usort($result[$id], static fn(array $left, array $right): int => strnatcasecmp($left['name'], $right['name']));
        }

        return $result;
    }

    public static function listResources(): void
    {
        if (!headers_sent()) {
            header('Content-Type: application/json; charset=utf-8');
            header('Cache-Control: no-store');
            header('X-Content-Type-Options: nosniff');
        }

        $root = realpath(dirname(__DIR__, 3));
        if ($root === false) {
            http_response_code(500);
            echo json_encode(['error' => 'No se pudo localizar la carpeta del proyecto.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        echo json_encode(
            ['categories' => self::collect($root)],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        );
    }
}
