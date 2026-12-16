<?php

namespace App\Support;

use RuntimeException;
use ZipArchive;

/**
 * Genera un .xlsx sencillo (sin dependencias): una hoja por tabla, encabezado en
 * negrita, números como números y fechas dd/mm/aaaa como fechas, para que en Excel
 * se puedan sumar, ordenar y filtrar.
 *
 *   (new XlsxWriter)->sheet('Resumen', $rows, ['Indicador', 'Valor'])->save($path);
 */
class XlsxWriter
{
    // Estilos (índices de cellXfs en styles.xml).
    private const S_TEXT = 0;
    private const S_HEAD = 1;
    private const S_MONEY = 2;
    private const S_INT = 3;
    private const S_DATE = 4;
    private const S_TITLE = 5;
    private const S_MUTED = 6;

    private array $sheets = [];

    /**
     * Agrega una hoja. $intro son líneas sueltas antes de la tabla (título, período, notas):
     * la primera va como título.
     */
    public function sheet(string $name, array $rows, array $head = [], array $intro = []): self
    {
        $this->sheets[] = ['name' => $this->sheetName($name), 'rows' => $rows, 'head' => $head, 'intro' => $intro];

        return $this;
    }

    public function save(string $path): void
    {
        if (!class_exists(ZipArchive::class)) {
            throw new RuntimeException('Falta la extensión zip de PHP para generar Excel.');
        }
        if (!$this->sheets) {
            $this->sheet('Hoja1', []);
        }

        $zip = new ZipArchive();
        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('No se pudo crear el archivo Excel.');
        }

        $n = count($this->sheets);
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            . implode('', array_map(fn ($i) => '<Override PartName="/xl/worksheets/sheet' . $i . '.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>', range(1, $n)))
            . '</Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '</Relationships>');
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets>'
            . implode('', array_map(fn ($i, $s) => '<sheet name="' . $this->esc($s['name']) . '" sheetId="' . ($i + 1) . '" r:id="rId' . ($i + 1) . '"/>', array_keys($this->sheets), $this->sheets))
            . '</sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . implode('', array_map(fn ($i) => '<Relationship Id="rId' . $i . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet' . $i . '.xml"/>', range(1, $n)))
            . '<Relationship Id="rId' . ($n + 1) . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            . '</Relationships>');
        $zip->addFromString('xl/styles.xml', $this->styles());
        foreach ($this->sheets as $i => $s) {
            $zip->addFromString('xl/worksheets/sheet' . ($i + 1) . '.xml', $this->sheetXml($s));
        }
        $zip->close();
    }

    private function styles(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<numFmts count="1"><numFmt numFmtId="164" formatCode="dd/mm/yyyy"/></numFmts>'
            . '<fonts count="4"><font><sz val="11"/><name val="Calibri"/></font>'
            . '<font><b/><sz val="11"/><name val="Calibri"/></font>'
            . '<font><b/><sz val="14"/><name val="Calibri"/></font>'
            . '<font><i/><sz val="10"/><color rgb="FF6B7280"/><name val="Calibri"/></font></fonts>'
            . '<fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FFF3E8EF"/><bgColor indexed="64"/></patternFill></fill></fills>'
            . '<borders count="2"><border><left/><right/><top/><bottom/><diagonal/></border>'
            . '<border><left/><right/><top/><bottom style="thin"><color rgb="FFA85585"/></bottom><diagonal/></border></borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="7">'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            . '<xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1"/>'
            . '<xf numFmtId="4" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
            . '<xf numFmtId="3" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
            . '<xf numFmtId="164" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
            . '<xf numFmtId="0" fontId="2" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
            . '<xf numFmtId="0" fontId="3" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
            . '</cellXfs></styleSheet>';
    }

    private function sheetXml(array $s): string
    {
        $xml = '';
        $r = 0;
        $widths = [];
        $put = function (array $cells, ?int $style = null) use (&$xml, &$r, &$widths) {
            $r++;
            $xml .= '<row r="' . $r . '">';
            foreach (array_values($cells) as $c => $value) {
                [$cell, $len] = $this->cell($c, $r, $value, $style);
                $xml .= $cell;
                if ($style !== self::S_TITLE && $style !== self::S_MUTED) {
                    $widths[$c] = max($widths[$c] ?? 8, min(60, $len + 2));
                }
            }
            $xml .= '</row>';
        };

        foreach (array_values($s['intro']) as $i => $line) {
            $put([$line], $i === 0 ? self::S_TITLE : self::S_MUTED);
        }
        if ($s['intro']) {
            $r++; // fila en blanco
        }
        $headRow = null;
        if ($s['head']) {
            $put($s['head'], self::S_HEAD);
            $headRow = $r;
        }
        foreach ($s['rows'] as $row) {
            $put(is_array($row) ? $row : [$row]);
        }

        $cols = $widths ? '<cols>' . implode('', array_map(fn ($c, $w) => '<col min="' . ($c + 1) . '" max="' . ($c + 1) . '" width="' . $w . '" customWidth="1"/>', array_keys($widths), $widths)) . '</cols>' : '';
        // Encabezado fijo al desplazarse y filtros en la tabla.
        $view = $headRow ? '<sheetViews><sheetView workbookViewId="0"><pane ySplit="' . $headRow . '" topLeftCell="A' . ($headRow + 1) . '" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>' : '';
        $filter = $headRow && $s['rows'] ? '<autoFilter ref="A' . $headRow . ':' . $this->col(count($s['head']) - 1) . ($headRow + count($s['rows'])) . '"/>' : '';

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . $view . $cols . '<sheetData>' . $xml . '</sheetData>' . $filter . '</worksheet>';
    }

    /** Celda tipada: [xml, ancho aproximado]. */
    private function cell(int $c, int $r, $value, ?int $style): array
    {
        $ref = $this->col($c) . $r;
        $text = $value === null ? '' : (string) $value;

        if ($style === null) {
            // Número de la vista («1,234.50», «-20.00», «15»). Los largos sin separador
            // (teléfonos, documentos) y los que empiezan con 0 quedan como texto.
            if (is_int($value) || is_float($value)) {
                $num = (float) $value;
                $style = is_int($value) ? self::S_INT : self::S_MONEY;
            } elseif (preg_match('/^-?\d{1,3}(,\d{3})*\.\d+$/', $text) || preg_match('/^-?\d+\.\d+$/', $text)) {
                $num = (float) str_replace(',', '', $text);
                $style = self::S_MONEY;
            } elseif (preg_match('/^-?(0|[1-9]\d{0,5}|\d{1,3}(,\d{3})+)$/', $text)) {
                $num = (float) str_replace(',', '', $text);
                $style = self::S_INT;
            } elseif (preg_match('#^(\d{2})/(\d{2})/(\d{4})$#', $text, $m) && checkdate((int) $m[2], (int) $m[1], (int) $m[3])) {
                // Días desde 1899-12-30 (el día 0 de Excel).
                $num = (int) ((gmmktime(0, 0, 0, (int) $m[2], (int) $m[1], (int) $m[3]) - gmmktime(0, 0, 0, 12, 30, 1899)) / 86400);
                $style = self::S_DATE;
            }
            if (isset($num)) {
                return ['<c r="' . $ref . '" s="' . $style . '"><v>' . $num . '</v></c>', mb_strlen($text)];
            }
            $style = self::S_TEXT;
        }

        return ['<c r="' . $ref . '" s="' . $style . '" t="inlineStr"><is><t xml:space="preserve">' . $this->esc($text) . '</t></is></c>', mb_strlen($text)];
    }

    private function col(int $i): string
    {
        $s = '';
        for ($i++; $i > 0; $i = intdiv($i - 1, 26)) {
            $s = chr(65 + ($i - 1) % 26) . $s;
        }

        return $s;
    }

    /** Nombre de hoja válido y único: 31 caracteres, sin []:*?/\ . */
    private function sheetName(string $name): string
    {
        $base = trim(preg_replace('/[\[\]:*?\/\\\\]+/', ' ', $name)) ?: 'Hoja';
        if (mb_strlen($base) > 31) {
            // Se corta en una palabra entera.
            $cut = mb_substr($base, 0, 32);
            $base = mb_strrpos($cut, ' ') > 10 ? mb_substr($cut, 0, mb_strrpos($cut, ' ')) : mb_substr($base, 0, 31);
        }
        $used = array_map('mb_strtolower', array_column($this->sheets, 'name'));
        $candidate = $base;
        for ($i = 2; in_array(mb_strtolower($candidate), $used, true); $i++) {
            $candidate = mb_substr($base, 0, 31 - strlen(" ($i)")) . " ($i)";
        }

        return $candidate;
    }

    private function esc(string $s): string
    {
        // Quita caracteres de control que XML no admite.
        return htmlspecialchars(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $s), ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
