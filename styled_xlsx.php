<?php
/* Minimal XLSX writer used by Finance and HR exports.
   Produces a real Office Open XML workbook with the light-red D.E.V.S template
   without needing ZipArchive or a third-party library. */

function devsXlsxEsc($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_XML1, 'UTF-8');
}

function devsXlsxColumn(int $number): string
{
    $label = '';
    while ($number > 0) {
        $number--;
        $label = chr(65 + ($number % 26)) . $label;
        $number = intdiv($number, 26);
    }
    return $label;
}

function devsXlsxTextLength($value): int
{
    $value = (string)$value;
    if (function_exists('mb_strlen')) {
        return mb_strlen($value, 'UTF-8');
    }
    return strlen($value);
}

function devsXlsxMoneyDisplay($value): string
{
    return '₱' . number_format((float)$value, 2, '.', ',');
}

function devsXlsxCellText($value, bool $money = false): string
{
    if ($money && is_numeric($value)) {
        return devsXlsxMoneyDisplay($value);
    }
    return (string)$value;
}

function devsXlsxLineCount(string $value, float $width): int
{
    $usableWidth = max(1.0, $width - 2.0);
    $lines = 0;
    foreach (preg_split('/\R/u', $value) ?: [''] as $line) {
        $lines += max(1, (int)ceil(devsXlsxTextLength($line) / $usableWidth));
    }
    return max(1, $lines);
}

function devsXlsxWidth(array $values): float
{
    $maxLength = 0;
    foreach ($values as $value) {
        foreach (preg_split('/\R/u', (string)$value) ?: [''] as $line) {
            $maxLength = max($maxLength, devsXlsxTextLength($line));
        }
    }
    return max(12, min(120, round($maxLength * 1.15 + 4, 1)));
}

function devsXlsxStylesXml(): string
{
    return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        . '<numFmts count="1"><numFmt numFmtId="164" formatCode="&quot;₱&quot;#,##0.00"/></numFmts>'
        . '<fonts count="6">'
        . '<font><sz val="11"/><color rgb="FF2B1A1A"/><name val="Calibri"/></font>'
        . '<font><b/><sz val="18"/><color rgb="FF8B1A1A"/><name val="Calibri"/></font>'
        . '<font><b/><sz val="14"/><color rgb="FF7F1D1D"/><name val="Calibri"/></font>'
        . '<font><sz val="10"/><color rgb="FF6B3B3B"/><name val="Calibri"/></font>'
        . '<font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>'
        . '<font><b/><sz val="11"/><color rgb="FF8B1A1A"/><name val="Calibri"/></font>'
        . '</fonts>'
        . '<fills count="7">'
        . '<fill><patternFill patternType="none"/></fill>'
        . '<fill><patternFill patternType="gray125"/></fill>'
        . '<fill><patternFill patternType="solid"><fgColor rgb="FFFDEAEA"/><bgColor indexed="64"/></patternFill></fill>'
        . '<fill><patternFill patternType="solid"><fgColor rgb="FFF8D7DA"/><bgColor indexed="64"/></patternFill></fill>'
        . '<fill><patternFill patternType="solid"><fgColor rgb="FFFFF5F5"/><bgColor indexed="64"/></patternFill></fill>'
        . '<fill><patternFill patternType="solid"><fgColor rgb="FFFFF8F8"/><bgColor indexed="64"/></patternFill></fill>'
        . '<fill><patternFill patternType="solid"><fgColor rgb="FFC2181A"/><bgColor indexed="64"/></patternFill></fill>'
        . '</fills>'
        . '<borders count="4">'
        . '<border><left/><right/><top/><bottom/><diagonal/></border>'
        . '<border>'
        . '<left style="thin"><color rgb="FFF0CACA"/></left><right style="thin"><color rgb="FFF0CACA"/></right>'
        . '<top style="thin"><color rgb="FFF0CACA"/></top><bottom style="thin"><color rgb="FFF0CACA"/></bottom><diagonal/>'
        . '</border>'
        . '<border>'
        . '<left style="thin"><color rgb="FFF0CACA"/></left><right style="thin"><color rgb="FFF0CACA"/></right>'
        . '<top style="medium"><color rgb="FFC2181A"/></top><bottom style="thin"><color rgb="FFF0CACA"/></bottom><diagonal/>'
        . '</border>'
        . '<border><left/><right/><top/><bottom style="medium"><color rgb="FFC2181A"/></bottom><diagonal/></border>'
        . '</borders>'
        . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
        . '<cellXfs count="14">'
        . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
        . '<xf numFmtId="0" fontId="1" fillId="2" borderId="3" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center" wrapText="1"/></xf>'
        . '<xf numFmtId="0" fontId="2" fillId="3" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center" wrapText="1"/></xf>'
        . '<xf numFmtId="0" fontId="3" fillId="4" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center" wrapText="1"/></xf>'
        . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
        . '<xf numFmtId="0" fontId="4" fillId="6" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center" wrapText="1"/></xf>'
        . '<xf numFmtId="164" fontId="4" fillId="6" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyNumberFormat="1" applyAlignment="1"><alignment horizontal="right" vertical="center" wrapText="1"/></xf>'
        . '<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1" applyAlignment="1"><alignment vertical="top" wrapText="1"/></xf>'
        . '<xf numFmtId="0" fontId="0" fillId="5" borderId="1" xfId="0" applyFill="1" applyBorder="1" applyAlignment="1"><alignment vertical="top" wrapText="1"/></xf>'
        . '<xf numFmtId="164" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1" applyNumberFormat="1" applyAlignment="1"><alignment horizontal="right" vertical="top" wrapText="1"/></xf>'
        . '<xf numFmtId="164" fontId="0" fillId="5" borderId="1" xfId="0" applyFill="1" applyBorder="1" applyNumberFormat="1" applyAlignment="1"><alignment horizontal="right" vertical="top" wrapText="1"/></xf>'
        . '<xf numFmtId="0" fontId="5" fillId="2" borderId="2" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center" wrapText="1"/></xf>'
        . '<xf numFmtId="164" fontId="5" fillId="2" borderId="2" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyNumberFormat="1" applyAlignment="1"><alignment horizontal="right" vertical="center" wrapText="1"/></xf>'
        . '<xf numFmtId="0" fontId="5" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf>'
        . '</cellXfs>'
        . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
        . '</styleSheet>';
}

function devsXlsxSheetXml(array $columns, array $rows, array $metaLines, array $moneyColumns, $total, string $totalLabel): string
{
    $colCount = max(1, count($columns));
    $lastCol = devsXlsxColumn($colCount);
    $moneyColumns = array_values(array_unique(array_map('intval', $moneyColumns)));

    // Measure headers and every displayed value so narrow columns never show ###.
    $columnValues = array_fill(0, $colCount, []);
    foreach ($columns as $i => $column) {
        $columnValues[$i][] = (string)($column['label'] ?? ('Column ' . ($i + 1)));
    }
    foreach ($rows as $row) {
        foreach ($columns as $i => $column) {
            $columnValues[$i][] = devsXlsxCellText($row[$i] ?? '', in_array($i, $moneyColumns, true));
        }
    }
    if ($total !== null) {
        $columnValues[$colCount - 1][] = devsXlsxMoneyDisplay($total);
    }

    $widths = [];
    $cols = '<cols>';
    foreach ($columns as $i => $column) {
        $widths[$i] = devsXlsxWidth($columnValues[$i] ?? []);
        $cols .= '<col min="' . ($i + 1) . '" max="' . ($i + 1) . '" width="' . $widths[$i]
            . '" customWidth="1" bestFit="1"/>';
    }
    $cols .= '</cols>';

    $metaWidth = max(10.0, array_sum($widths));
    $merges = [];
    $sheetData = '';
    $rowNumber = 1;

    foreach ($metaLines as $index => $line) {
        $style = $index === 0 ? 1 : ($index === 1 ? 2 : 3);
        $baseHeight = $index === 0 ? 30 : ($index === 1 ? 22 : 18);
        $height = max($baseHeight, devsXlsxLineCount((string)$line, $metaWidth) * 15 + 6);
        $sheetData .= '<row r="' . $rowNumber . '" ht="' . $height . '" customHeight="1">'
            . '<c r="A' . $rowNumber . '" s="' . $style . '" t="inlineStr"><is><t xml:space="preserve">' . devsXlsxEsc($line) . '</t></is></c>'
            . '</row>';
        if ($colCount > 1) $merges[] = 'A' . $rowNumber . ':' . $lastCol . $rowNumber;
        $rowNumber++;
    }

    $sheetData .= '<row r="' . $rowNumber . '" ht="10" customHeight="1"></row>';
    $rowNumber++;
    $headerRow = $rowNumber;

    $headerHeight = 24;
    $headerCells = '';
    foreach ($columns as $i => $column) {
        $ref = devsXlsxColumn($i + 1) . $rowNumber;
        $style = in_array($i, $moneyColumns, true) ? 6 : 5;
        $label = (string)($column['label'] ?? '');
        $headerHeight = max($headerHeight, devsXlsxLineCount($label, $widths[$i]) * 15 + 6);
        $headerCells .= '<c r="' . $ref . '" s="' . $style . '" t="inlineStr"><is><t xml:space="preserve">'
            . devsXlsxEsc($label) . '</t></is></c>';
    }
    $sheetData .= '<row r="' . $rowNumber . '" ht="' . $headerHeight . '" customHeight="1">' . $headerCells . '</row>';
    $rowNumber++;

    foreach ($rows as $rowIndex => $values) {
        $cells = '';
        $alt = $rowIndex % 2 === 1;
        $rowHeight = 0;
        foreach ($columns as $colIndex => $column) {
            $ref = devsXlsxColumn($colIndex + 1) . $rowNumber;
            $value = $values[$colIndex] ?? '';
            $isMoney = in_array($colIndex, $moneyColumns, true) && is_numeric($value);
            $display = devsXlsxCellText($value, $isMoney);
            $rowHeight = max($rowHeight, devsXlsxLineCount($display, $widths[$colIndex]) * 15 + 4);
            if ($isMoney) {
                $style = $alt ? 10 : 9;
                $cells .= '<c r="' . $ref . '" s="' . $style . '"><v>' . number_format((float)$value, 2, '.', '') . '</v></c>';
            } else {
                $style = $alt ? 8 : 7;
                $cells .= '<c r="' . $ref . '" s="' . $style . '" t="inlineStr"><is><t xml:space="preserve">' . devsXlsxEsc($value) . '</t></is></c>';
            }
        }
        $rowOpen = '<row r="' . $rowNumber . '"';
        if ($rowHeight > 18) $rowOpen .= ' ht="' . $rowHeight . '" customHeight="1"';
        $sheetData .= $rowOpen . '>' . $cells . '</row>';
        $rowNumber++;
    }

    if ($total !== null) {
        $cells = '';
        $totalHeight = 22;
        if ($colCount > 1) {
            $labelWidth = max(10.0, array_sum(array_slice($widths, 0, $colCount - 1)));
            $cells .= '<c r="A' . $rowNumber . '" s="11" t="inlineStr"><is><t xml:space="preserve">' . devsXlsxEsc($totalLabel) . '</t></is></c>';
            $merges[] = 'A' . $rowNumber . ':' . devsXlsxColumn($colCount - 1) . $rowNumber;
            $totalHeight = max($totalHeight, devsXlsxLineCount($totalLabel, $labelWidth) * 15 + 6);
        }
        $totalDisplay = devsXlsxMoneyDisplay($total);
        $totalHeight = max($totalHeight, devsXlsxLineCount($totalDisplay, $widths[$colCount - 1]) * 15 + 6);
        $cells .= '<c r="' . ($colCount > 1 ? $lastCol : 'A') . $rowNumber . '" s="12"><v>'
            . number_format((float)$total, 2, '.', '') . '</v></c>';
        $sheetData .= '<row r="' . $rowNumber . '" ht="' . $totalHeight . '" customHeight="1">' . $cells . '</row>';
        $rowNumber++;
    }

    $footerText = 'D.E.V.S Management Inc. · Confidential';
    $footerHeight = max(20, devsXlsxLineCount($footerText, $metaWidth) * 15 + 6);
    $sheetData .= '<row r="' . $rowNumber . '" ht="' . $footerHeight . '" customHeight="1">'
        . '<c r="A' . $rowNumber . '" s="13" t="inlineStr"><is><t xml:space="preserve">' . devsXlsxEsc($footerText) . '</t></is></c>'
        . '</row>';
    if ($colCount > 1) $merges[] = 'A' . $rowNumber . ':' . $lastCol . $rowNumber;
    $rowNumber++;

    $mergeXml = '';
    if ($merges) {
        $mergeXml = '<mergeCells count="' . count($merges) . '">';
        foreach ($merges as $ref) $mergeXml .= '<mergeCell ref="' . $ref . '"/>';
        $mergeXml .= '</mergeCells>';
    }

    return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        . '<dimension ref="A1:' . $lastCol . ($rowNumber - 1) . '"/>'
        . '<sheetViews><sheetView workbookViewId="0"><pane ySplit="' . $headerRow . '" topLeftCell="A' . ($headerRow + 1) . '" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
        . '<sheetFormatPr defaultRowHeight="18"/>' . $cols
        . '<sheetData>' . $sheetData . '</sheetData>' . $mergeXml
        . '<pageMargins left="0.4" right="0.4" top="0.6" bottom="0.6" header="0.2" footer="0.2"/>'
        . '</worksheet>';
}

function devsXlsxZip(array $entries): string
{
    $stream = fopen('php://temp', 'w+');
    $offset = 0;
    $central = [];

    foreach ($entries as $name => $data) {
        $crc = crc32($data);
        $size = strlen($data);
        $nameLength = strlen($name);

        fwrite($stream, pack('VvvvvvVVVvv', 0x04034b50, 20, 0, 0, 0, 0, $crc, $size, $size, $nameLength, 0));
        fwrite($stream, $name);
        fwrite($stream, $data);

        $central[] = pack(
            'VvvvvvvVVVvvvvvVV',
            0x02014b50, 20, 20, 0, 0, 0, 0,
            $crc, $size, $size,
            $nameLength, 0, 0, 0, 0, 0, $offset
        ) . $name;
        $offset += 30 + $nameLength + $size;
    }

    $centralOffset = $offset;
    $centralSize = 0;
    foreach ($central as $entry) {
        fwrite($stream, $entry);
        $centralSize += strlen($entry);
    }

    fwrite($stream, pack('VvvvvVVv', 0x06054b50, 0, 0, count($central), count($central), $centralSize, $centralOffset, 0));
    rewind($stream);
    $zip = stream_get_contents($stream);
    fclose($stream);
    return $zip;
}

function sendStyledXlsx(array $config): void
{
    $title = (string)($config['title'] ?? 'Report');
    $filename = preg_replace('/[^A-Za-z0-9_-]+/', '_', (string)($config['filename'] ?? 'DEVS_Report')) . '.xlsx';
    $metaLines = array_values(array_filter(array_map('strval', $config['metaLines'] ?? []), 'strlen'));
    $columns = [];
    foreach (($config['columns'] ?? []) as $column) {
        if (!is_array($column)) continue;
        $columns[] = ['label' => (string)($column['label'] ?? '')];
    }
    if (!$columns) $columns[] = ['label' => 'Record'];
    $rows = [];
    foreach (($config['rows'] ?? []) as $row) {
        $rows[] = is_array($row) ? array_values($row) : [(string)$row];
    }
    $moneyColumns = array_map('intval', $config['moneyColumns'] ?? []);
    $total = isset($config['total']) && $config['total'] !== '' ? (float)$config['total'] : null;
    $totalLabel = (string)($config['totalLabel'] ?? 'TOTAL');

    $sheet = devsXlsxSheetXml($columns, $rows, $metaLines, $moneyColumns, $total, $totalLabel);
    $created = gmdate('Y-m-d\TH:i:s\Z');

    $entries = [
        '[Content_Types].xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            . '<Override PartName="/docProps/core.xml" ContentType="application/vnd.openxmlformats-package.core-properties+xml"/>'
            . '<Override PartName="/docProps/app.xml" ContentType="application/vnd.openxmlformats-officedocument.extended-properties+xml"/>'
            . '</Types>',
        '_rels/.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/package/2006/relationships/metadata/core-properties" Target="docProps/core.xml"/>'
            . '<Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/extended-properties" Target="docProps/app.xml"/>'
            . '</Relationships>',
        'docProps/core.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<cp:coreProperties xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties" xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:dcterms="http://purl.org/dc/terms/" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">'
            . '<dc:title>' . devsXlsxEsc($title) . '</dc:title><dc:creator>D.E.V.S Management Inc.</dc:creator>'
            . '<cp:lastModifiedBy>D.E.V.S Management Inc.</cp:lastModifiedBy>'
            . '<dcterms:created xsi:type="dcterms:W3CDTF">' . $created . '</dcterms:created>'
            . '<dcterms:modified xsi:type="dcterms:W3CDTF">' . $created . '</dcterms:modified>'
            . '</cp:coreProperties>',
        'docProps/app.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Properties xmlns="http://schemas.openxmlformats.org/officeDocument/2006/extended-properties">'
            . '<Application>D.E.V.S Finance &amp; HR Export</Application></Properties>',
        'xl/workbook.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheets><sheet name="Report" sheetId="1" r:id="rId1"/></sheets></workbook>',
        'xl/_rels/workbook.xml.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            . '</Relationships>',
        'xl/styles.xml' => devsXlsxStylesXml(),
        'xl/worksheets/sheet1.xml' => $sheet
    ];

    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Cache-Control: no-store, no-cache, must-revalidate');
    echo devsXlsxZip($entries);
    exit;
}
