<?php

declare(strict_types=1);

namespace App\Infrastructure\Export;

use App\Services\Contract\ExporterInterface;

use RuntimeException;
use ZipArchive;

/**
 * Generador de archivos Excel (.xlsx) sin librerías externas mediante ZipArchive + OpenXML.
 */
class XlsxExporter implements ExporterInterface
{
    private const ESTILO_ENCABEZADO = 1;
    private const ESTILO_TEXTO      = 2;
    private const ESTILO_ENTERO     = 3;
    private const ESTILO_DINERO     = 4;
    private const ESTILO_TOTAL_TXT  = 5;
    private const ESTILO_TOTAL_ENT  = 6;
    private const ESTILO_TOTAL_DIN  = 7;
    private const ESTILO_NOTA       = 8;

    /** @var array<int, array{nombre: string, columnas: array, filas: array, sumar: string[]}> */
    private array $sheets = [];

    public function reset(): self
    {
        $this->sheets = [];

        return $this;
    }

    public function contentType(): string
    {
        return 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';
    }

    /**
     * Agrega una hoja al libro.
     *
     * @param array<int, array{0: string, 1: string, 2: string}> $columns [Título, clave, texto|entero|dinero]
     * @param array<int, array<string, mixed>> $rows
     * @param string[] $sumFields Campos que llevan fila final de TOTAL con fórmula SUM
     */
    public function addSheet(string $name, array $columns, array $rows, array $sumFields = []): self
    {
        $this->sheets[] = [
            'nombre'   => $this->sanitizeSheetName($name, count($this->sheets) + 1),
            'columnas' => $columns,
            'filas'    => $rows,
            'sumar'    => $sumFields,
        ];

        return $this;
    }

    /**
     * Genera el libro .xlsx completo y devuelve su contenido binario en memoria sin emitir salida directa.
     */
    public function exportBinary(): string
    {
        $tmp = $this->saveToTempFile();

        try {
            $binary = file_get_contents($tmp);
            if ($binary === false) {
                throw new RuntimeException('No se pudo leer el archivo temporal del reporte.', 500);
            }

            return $binary;
        } finally {
            @unlink($tmp);
        }
    }

    /**
     * Construye el archivo .xlsx en una ruta temporal y la retorna (el llamador debe borrarla).
     */
    protected function saveToTempFile(): string
    {
        if (!class_exists(ZipArchive::class)) {
            throw new RuntimeException(
                'Falta la extensión zip de PHP. En XAMPP abre php.ini, quita el ; de la línea extension=zip y reinicia Apache.',
                500
            );
        }
        if ($this->sheets === []) {
            throw new RuntimeException('El reporte no tiene hojas.', 400);
        }

        $tmp = tempnam(sys_get_temp_dir(), 'xlsx');
        if ($tmp === false) {
            throw new RuntimeException('No se pudo crear el archivo temporal del reporte.', 500);
        }

        $zip = new ZipArchive();
        if ($zip->open($tmp, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            @unlink($tmp);
            throw new RuntimeException('No se pudo crear el archivo temporal del reporte.', 500);
        }

        $types = '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>';
        $sheetsXml = '';
        $relsXml = '';

        foreach ($this->sheets as $index => $sheet) {
            $n = $index + 1;
            $types .= '<Override PartName="/xl/worksheets/sheet' . $n . '.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
            $sheetsXml .= '<sheet name="' . $this->escapeXml($sheet['nombre']) . '" sheetId="' . $n . '" r:id="rId' . $n . '"/>';
            $relsXml .= '<Relationship Id="rId' . $n . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet' . $n . '.xml"/>';
            $zip->addFromString('xl/worksheets/sheet' . $n . '.xml', $this->buildSheetXml($sheet, $index === 0));
        }

        $relsXml .= '<Relationship Id="rId' . (count($this->sheets) + 1) . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>';

        $zip->addFromString(
            '[Content_Types].xml',
            '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>' . $types . '</Types>'
        );
        $zip->addFromString(
            '_rels/.rels',
            '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '</Relationships>'
        );
        $zip->addFromString(
            'xl/workbook.xml',
            '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<bookViews><workbookView/></bookViews><sheets>' . $sheetsXml . '</sheets></workbook>'
        );
        $zip->addFromString(
            'xl/_rels/workbook.xml.rels',
            '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' . $relsXml . '</Relationships>'
        );
        $zip->addFromString('xl/styles.xml', $this->buildStylesXml());

        if ($zip->close() !== true) {
            @unlink($tmp);
            throw new RuntimeException('No se pudo terminar el archivo Excel.', 500);
        }

        return $tmp;
    }

    // Excel admite máximo 31 caracteres y prohíbe [ ] : * ? / \
    private function sanitizeSheetName(string $name, int $index): string
    {
        $clean = trim((string) preg_replace('/[\[\]:*?\/\\\\]/u', ' ', $name));
        if ($clean === '') {
            $clean = 'Hoja' . $index;
        }
        return mb_substr($clean, 0, 31);
    }

    private function escapeXml(mixed $text): string
    {
        $clean = (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', (string) $text);
        return htmlspecialchars($clean, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    private function columnLetter(int $index): string
    {
        $letter = '';
        $index++;
        while ($index > 0) {
            $mod = ($index - 1) % 26;
            $letter = chr(65 + $mod) . $letter;
            $index = intdiv($index - 1, 26);
        }
        return $letter;
    }

    private function formatNumber(mixed $value): string
    {
        $formatted = number_format((float) $value, 2, '.', '');
        return rtrim(rtrim($formatted, '0'), '.');
    }

    private function textCell(string $ref, int $style, mixed $text): string
    {
        return '<c r="' . $ref . '" s="' . $style . '" t="inlineStr"><is><t xml:space="preserve">'
            . $this->escapeXml($text) . '</t></is></c>';
    }

    private function buildSheetXml(array $sheet, bool $isFirst): string
    {
        $cols = $sheet['columnas'];
        $rows = $sheet['filas'];
        $nCols = count($cols);
        $nRows = count($rows);

        $widths = [];
        foreach ($cols as $i => $col) {
            $max = mb_strlen($col[0]);
            foreach ($rows as $row) {
                $val = $row[$col[1]] ?? '';
                $len = mb_strlen($col[2] === 'texto' ? (string) $val : number_format((float) $val, 0, '.', ','));
                if ($len > $max) {
                    $max = $len;
                }
            }
            $widths[$i] = max(11, min(60, $max + 3));
        }

        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n";
        $xml .= '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">';
        $xml .= '<sheetViews><sheetView workbookViewId="0"' . ($isFirst ? ' tabSelected="1"' : '') . '>'
            . '<pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/>'
            . '<selection pane="bottomLeft" activeCell="A2" sqref="A2"/></sheetView></sheetViews>';
        $xml .= '<sheetFormatPr defaultRowHeight="15"/>';
        $xml .= '<cols>';
        foreach ($widths as $i => $width) {
            $xml .= '<col min="' . ($i + 1) . '" max="' . ($i + 1) . '" width="' . $width . '" customWidth="1"/>';
        }
        $xml .= '</cols><sheetData>';

        $xml .= '<row r="1" ht="24" customHeight="1">';
        foreach ($cols as $i => $col) {
            $xml .= $this->textCell($this->columnLetter($i) . '1', self::ESTILO_ENCABEZADO, $col[0]);
        }
        $xml .= '</row>';

        $r = 2;
        foreach ($rows as $row) {
            $xml .= '<row r="' . $r . '">';
            foreach ($cols as $i => $col) {
                $ref = $this->columnLetter($i) . $r;
                $val = $row[$col[1]] ?? null;
                if ($val === null || $val === '') {
                    $xml .= '<c r="' . $ref . '" s="' . self::ESTILO_TEXTO . '"/>';
                } elseif ($col[2] === 'entero' && is_numeric($val)) {
                    $xml .= '<c r="' . $ref . '" s="' . self::ESTILO_ENTERO . '"><v>' . $this->formatNumber($val) . '</v></c>';
                } elseif ($col[2] === 'dinero' && is_numeric($val)) {
                    $xml .= '<c r="' . $ref . '" s="' . self::ESTILO_DINERO . '"><v>' . $this->formatNumber($val) . '</v></c>';
                } else {
                    $xml .= $this->textCell($ref, self::ESTILO_TEXTO, $val);
                }
            }
            $xml .= '</row>';
            $r++;
        }

        if ($nRows === 0) {
            $xml .= '<row r="2">' . $this->textCell('A2', self::ESTILO_NOTA, 'No hay registros para este reporte.') . '</row>';
            $r = 3;
        } elseif (!empty($sheet['sumar'])) {
            $xml .= '<row r="' . $r . '">';
            foreach ($cols as $i => $col) {
                $ref = $this->columnLetter($i) . $r;
                if ($i === 0) {
                    $xml .= $this->textCell($ref, self::ESTILO_TOTAL_TXT, 'TOTAL');
                } elseif (in_array($col[1], $sheet['sumar'], true)) {
                    $sum = 0.0;
                    foreach ($rows as $row) {
                        $sum += (float) ($row[$col[1]] ?? 0);
                    }
                    $style = ($col[2] === 'dinero') ? self::ESTILO_TOTAL_DIN : self::ESTILO_TOTAL_ENT;
                    $letter = $this->columnLetter($i);
                    $xml .= '<c r="' . $ref . '" s="' . $style . '"><f>SUM(' . $letter . '2:' . $letter . ($nRows + 1) . ')</f><v>'
                        . $this->formatNumber($sum) . '</v></c>';
                } else {
                    $xml .= '<c r="' . $ref . '" s="' . self::ESTILO_TOTAL_TXT . '"/>';
                }
            }
            $xml .= '</row>';
        }

        $xml .= '</sheetData>';
        if ($nRows > 0) {
            $xml .= '<autoFilter ref="A1:' . $this->columnLetter($nCols - 1) . ($nRows + 1) . '"/>';
        }
        $xml .= '<pageMargins left="0.7" right="0.7" top="0.75" bottom="0.75" header="0.3" footer="0.3"/>';
        $xml .= '<ignoredErrors><ignoredError sqref="A1:' . $this->columnLetter($nCols - 1) . ($r + 1) . '" numberStoredAsText="1"/></ignoredErrors>';
        $xml .= '</worksheet>';

        return $xml;
    }

    private function buildStylesXml(): string
    {
        $border = '<border><left style="thin"><color rgb="FFBFBFBF"/></left><right style="thin"><color rgb="FFBFBFBF"/></right>'
            . '<top style="thin"><color rgb="FFBFBFBF"/></top><bottom style="thin"><color rgb="FFBFBFBF"/></bottom><diagonal/></border>';

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
            . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<numFmts count="1"><numFmt numFmtId="164" formatCode="&quot;$&quot;#,##0"/></numFmts>'
            . '<fonts count="4">'
            .   '<font><sz val="11"/><name val="Calibri"/><family val="2"/></font>'
            .   '<font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/><family val="2"/></font>'
            .   '<font><b/><sz val="11"/><name val="Calibri"/><family val="2"/></font>'
            .   '<font><i/><sz val="11"/><color rgb="FF777777"/><name val="Calibri"/><family val="2"/></font>'
            . '</fonts>'
            . '<fills count="4">'
            .   '<fill><patternFill patternType="none"/></fill>'
            .   '<fill><patternFill patternType="gray125"/></fill>'
            .   '<fill><patternFill patternType="solid"><fgColor rgb="FF1F4E79"/><bgColor indexed="64"/></patternFill></fill>'
            .   '<fill><patternFill patternType="solid"><fgColor rgb="FFFFF2CC"/><bgColor indexed="64"/></patternFill></fill>'
            . '</fills>'
            . '<borders count="2"><border><left/><right/><top/><bottom/><diagonal/></border>' . $border . '</borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="9">'
            .   '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            .   '<xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf>'
            .   '<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1" applyAlignment="1"><alignment vertical="center"/></xf>'
            .   '<xf numFmtId="3" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyBorder="1"/>'
            .   '<xf numFmtId="164" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyBorder="1"/>'
            .   '<xf numFmtId="0" fontId="2" fillId="3" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1"/>'
            .   '<xf numFmtId="3" fontId="2" fillId="3" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1"/>'
            .   '<xf numFmtId="164" fontId="2" fillId="3" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1"/>'
            .   '<xf numFmtId="0" fontId="3" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
            . '</cellXfs>'
            . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
            . '</styleSheet>';
    }
}
