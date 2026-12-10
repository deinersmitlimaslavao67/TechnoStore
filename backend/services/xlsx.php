<?php

require_once dirname(__DIR__) . '/src/autoload.php';

use App\Core\Response;
use App\Services\XlsxExporter;

/**
 * Wrapper de compatibilidad retroactiva sobre App\Services\XlsxExporter.
 */
class XlsxWriter extends XlsxExporter
{
    public function agregarHoja(string $nombre, array $columnas, array $filas, array $sumar = []): self
    {
        return $this->addSheet($nombre, $columnas, $filas, $sumar);
    }

    public function guardarTemporal(): string
    {
        return $this->saveToTempFile();
    }

    public function enviar(string $nombreArchivo): void
    {
        $binary = $this->exportBinary();
        $safeName = preg_replace('/[^A-Za-z0-9_.-]/', '_', $nombreArchivo);

        Response::binary($binary, [
            'Content-Type'           => $this->contentType(),
            'Content-Disposition'    => 'attachment; filename="' . $safeName . '"',
            'Content-Length'         => (string) strlen($binary),
            'Cache-Control'          => 'no-store, no-cache, must-revalidate',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
