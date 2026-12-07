<?php

require_once dirname(__DIR__) . '/src/autoload.php';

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
        $this->send($nombreArchivo);
    }
}
