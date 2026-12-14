<?php
/**
 * v43: Excel (.xlsx) export.
 *
 * Every report that can be exported as CSV can also be exported as an Excel workbook: csv_download() writes an
 * .xlsx with the same columns when the link carries fmt=xlsx (export_links() prints both buttons). The Payroll
 * Batch Register (I and II) has its own workbook layout with the title, the Earnings / Deductions group header,
 * the department sub-totals and the grand total.
 *
 * The workbook is written by hand (Office Open XML, packed with a small built-in ZIP writer), so no PHP extension
 * other than zlib is needed; without zlib the parts are stored uncompressed. Numbers become real numbers in
 * Excel (#,##0.00 for amounts); codes such as employee numbers with leading zeros, TINs or account numbers stay
 * text.
 */

/** The export format asked for in the link: 'xlsx' or 'csv'. */
function export_format(): string
{
    return strtolower((string)($_GET['fmt'] ?? '')) === 'xlsx' ? 'xlsx' : 'csv';
}

/** The same export link asking for the Excel workbook. */
function export_url_xlsx(string $url): string
{
    $url = preg_replace('/([?&])fmt=[^&]*&?/', '$1', $url);
    $url = rtrim((string)$url, '?&');
    return $url . (strpos($url, '?') === false ? '?' : '&') . 'fmt=xlsx';
}

/**
 * The export buttons of a report: Excel and CSV ($url = the CSV export link, not escaped).
 * $attrs is added to both links (for example data-expand-link).
 */
function export_links(string $url, string $class = 'btn', string $attrs = '', string $csvLabel = 'Export CSV', string $xlsxLabel = 'Export Excel'): string
{
    $a = $attrs !== '' ? ' ' . trim($attrs) : '';
    return '<a class="' . h($class) . '"' . $a . ' href="' . h(export_url_xlsx($url)) . '" title="Excel workbook (.xlsx)">' . h($xlsxLabel) . '</a>'
        . '<a class="' . h($class) . '"' . $a . ' href="' . h($url) . '" title="Comma separated values (.csv)">' . h($csvLabel) . '</a>';
}

/* ------------------------------------------------------------------------------------------- cells and styles */

/** Style numbers of the workbook (cellXfs). */
const XLSXW_STYLES = [
    'text' => 0, 'bold' => 1, 'num' => 2, 'num_bold' => 3, 'head' => 4, 'title' => 5, 'sub' => 6, 'int' => 7,
    'total' => 8, 'total_num' => 9, 'group' => 10, 'subtotal' => 11, 'subtotal_num' => 12, 'int_bold' => 13, 'total_int' => 14,
];

/** A plain value as an Excel cell: [kind, value] with kind n (number) or s (text). $amount = format as #,##0.00. */
function xlsxw_auto($v): array
{
    if ($v === null || $v === '') {
        return ['s', ''];
    }
    if (is_bool($v)) {
        return ['n', $v ? 1 : 0];
    }
    if (is_int($v) || is_float($v)) {
        return ['n', $v];
    }
    $s = trim((string)$v);
    // amounts and counts: 1234, -1234.50, 1,234.50 (not codes with leading zeros, nor long digit strings)
    if (preg_match('/^-?(\d{1,3}(,\d{3})+|\d+)(\.\d+)?$/', $s)) {
        $digits = ltrim(str_replace([',', '-'], '', strtok($s, '.')), '');
        $lead = strlen($digits) > 1 && $digits[0] === '0';
        $plain = strpos($s, '.') === false && strpos($s, ',') === false;   // a bare digit string: a code when long
        if (!$lead && strlen($digits) <= ($plain ? 7 : 12)) {
            return ['n', (float)str_replace(',', '', $s)];
        }
    }
    return ['s', (string)$v];
}

/** Text safe for XML (control characters removed). */
function xlsxw_x(string $s): string
{
    $s = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $s);
    if (function_exists('mb_check_encoding') && !mb_check_encoding($s, 'UTF-8')) {
        $s = mb_convert_encoding($s, 'UTF-8', 'Windows-1252');
    }
    return htmlspecialchars((string)$s, ENT_QUOTES | ENT_XML1, 'UTF-8');
}

/** Column letters of a 0-based column number (0 = A). */
function xlsxw_col(int $i): string
{
    $s = '';
    for ($i++; $i > 0; $i = intdiv($i - 1, 26)) {
        $s = chr(65 + ($i - 1) % 26) . $s;
    }
    return $s;
}

/**
 * One worksheet as XML. $sheet: rows (list of rows; a cell is a plain value or ['v' => value, 's' => style name,
 * 't' => 'n'|'s' to force the kind]), merges (['A1:D1', ...]), widths ([col => width]), freeze ([rows, cols] kept
 * in view), filter (a range for the AutoFilter, e.g. 'A5:K5').
 */
function xlsxw_sheet_xml(array $sheet): string
{
    $rowsXml = '';
    $maxCol = 0;
    $auto = [];
    foreach (array_values($sheet['rows'] ?? []) as $ri => $row) {
        $r = $ri + 1;
        $cells = '';
        foreach (array_values((array)$row) as $ci => $cell) {
            $style = null;
            $kind = null;
            if (is_array($cell)) {
                $style = $cell['s'] ?? null;
                $kind = $cell['t'] ?? null;
                $cell = $cell['v'] ?? '';
            }
            [$t, $v] = xlsxw_auto($cell);
            if ($kind === 's') {
                [$t, $v] = ['s', (string)$cell];
            } elseif ($kind === 'n' && $t === 's' && $v !== '') {
                [$t, $v] = is_numeric(str_replace(',', '', (string)$v)) ? ['n', (float)str_replace(',', '', (string)$v)] : ['s', $v];
            }
            if ($style === null) {
                $style = $t === 'n' ? (is_float($v) && ($v != floor($v) || preg_match('/\./', (string)$cell)) ? 'num' : 'int') : 'text';
            }
            $sid = XLSXW_STYLES[$style] ?? 0;
            $ref = xlsxw_col($ci) . $r;
            $maxCol = max($maxCol, $ci);
            if ($t === 'n') {
                $cells .= '<c r="' . $ref . '" s="' . $sid . '"><v>' . (is_float($v) ? rtrim(rtrim(sprintf('%.6F', $v), '0'), '.') : (int)$v) . '</v></c>';
                $len = strlen(number_format((float)$v, 2)) + 1;
            } elseif ($v === '') {
                if ($sid) {
                    $cells .= '<c r="' . $ref . '" s="' . $sid . '"/>';
                }
                $len = 0;
            } else {
                $cells .= '<c r="' . $ref . '" s="' . $sid . '" t="inlineStr"><is><t xml:space="preserve">' . xlsxw_x((string)$v) . '</t></is></c>';
                $len = function_exists('mb_strlen') ? mb_strlen((string)$v, 'UTF-8') : strlen((string)$v);
                if (in_array($style, ['title', 'sub', 'group'], true)) {
                    $len = 0;   // titles spill over the next cells; group headers are merged
                }
            }
            $auto[$ci] = max($auto[$ci] ?? 0, $len);
        }
        $ht = !empty($sheet['heights'][$ri]) ? ' ht="' . (float)$sheet['heights'][$ri] . '" customHeight="1"' : '';
        $rowsXml .= '<row r="' . $r . '"' . $ht . '>' . $cells . '</row>';
    }
    $cols = '';
    for ($c = 0; $c <= $maxCol; $c++) {
        $w = $sheet['widths'][$c] ?? min(48, max(9, ($auto[$c] ?? 0) + 2));
        $cols .= '<col min="' . ($c + 1) . '" max="' . ($c + 1) . '" width="' . round((float)$w, 2) . '" customWidth="1"/>';
    }
    $view = '<sheetView workbookViewId="0"';
    $pane = '';
    if (!empty($sheet['freeze']) && (($sheet['freeze'][0] ?? 0) > 0 || ($sheet['freeze'][1] ?? 0) > 0)) {
        [$fr, $fc] = [(int)$sheet['freeze'][0], (int)($sheet['freeze'][1] ?? 0)];
        $top = xlsxw_col($fc) . ($fr + 1);
        $active = $fr && $fc ? 'bottomRight' : ($fr ? 'bottomLeft' : 'topRight');
        $pane = '<pane' . ($fc ? ' xSplit="' . $fc . '"' : '') . ($fr ? ' ySplit="' . $fr . '"' : '') . ' topLeftCell="' . $top . '" activePane="' . $active . '" state="frozen"/>'
            . '<selection pane="' . $active . '" activeCell="' . $top . '" sqref="' . $top . '"/>';
    }
    $view .= $pane !== '' ? '>' . $pane . '</sheetView>' : '/>';
    $merges = '';
    if (!empty($sheet['merges'])) {
        $merges = '<mergeCells count="' . count($sheet['merges']) . '">';
        foreach ($sheet['merges'] as $m) {
            $merges .= '<mergeCell ref="' . $m . '"/>';
        }
        $merges .= '</mergeCells>';
    }
    $dim = 'A1:' . xlsxw_col($maxCol) . max(1, count($sheet['rows'] ?? []));
    return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
        . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
        . (!empty($sheet['fit']) ? '<sheetPr><pageSetUpPr fitToPage="1"/></sheetPr>' : '')
        . '<dimension ref="' . $dim . '"/><sheetViews>' . $view . '</sheetViews><sheetFormatPr defaultRowHeight="15"/>'
        . ($cols !== '' ? '<cols>' . $cols . '</cols>' : '')
        . '<sheetData>' . $rowsXml . '</sheetData>'
        . (!empty($sheet['filter']) ? '<autoFilter ref="' . $sheet['filter'] . '"/>' : '')
        . $merges
        . '<pageMargins left="0.4" right="0.4" top="0.5" bottom="0.5" header="0.3" footer="0.3"/>'
        . '<pageSetup' . (!empty($sheet['paper']) ? ' paperSize="' . (int)$sheet['paper'] . '"' : '') . ' orientation="' . (!empty($sheet['landscape']) ? 'landscape' : 'portrait') . '"' . (!empty($sheet['fit']) ? ' fitToWidth="1" fitToHeight="0"' : '') . '/>'
        . '</worksheet>';
}

/** The styles part: fonts, fills, borders and the cell formats named in XLSXW_STYLES. */
function xlsxw_styles_xml(): string
{
    $fonts = '<font><sz val="10"/><name val="Arial"/><family val="2"/></font>'
        . '<font><b/><sz val="10"/><name val="Arial"/><family val="2"/></font>'
        . '<font><b/><sz val="14"/><color rgb="FF1F2A44"/><name val="Arial"/><family val="2"/></font>'
        . '<font><sz val="9"/><color rgb="FF555555"/><name val="Arial"/><family val="2"/></font>'
        . '<font><b/><sz val="10"/><color rgb="FFFFFFFF"/><name val="Arial"/><family val="2"/></font>';
    $fills = '<fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill>'
        . '<fill><patternFill patternType="solid"><fgColor rgb="FFDCE3EE"/><bgColor indexed="64"/></patternFill></fill>'
        . '<fill><patternFill patternType="solid"><fgColor rgb="FF1F2A44"/><bgColor indexed="64"/></patternFill></fill>'
        . '<fill><patternFill patternType="solid"><fgColor rgb="FFF2F4F8"/><bgColor indexed="64"/></patternFill></fill>';
    $thin = '<left style="thin"><color rgb="FF9AA5B8"/></left><right style="thin"><color rgb="FF9AA5B8"/></right><top style="thin"><color rgb="FF9AA5B8"/></top><bottom style="thin"><color rgb="FF9AA5B8"/></bottom><diagonal/>';
    $borders = '<border><left/><right/><top/><bottom/><diagonal/></border>'
        . '<border>' . $thin . '</border>'
        . '<border><left/><right/><top style="thin"><color rgb="FF1F2A44"/></top><bottom style="double"><color rgb="FF1F2A44"/></bottom><diagonal/></border>'
        . '<border><left/><right/><top style="thin"><color rgb="FF9AA5B8"/></top><bottom/><diagonal/></border>';
    // [numFmt, font, fill, border, align]
    $xf = [
        'text' => [0, 0, 0, 0, ''],
        'bold' => [0, 1, 0, 0, ''],
        'num' => [164, 0, 0, 0, ''],
        'num_bold' => [164, 1, 0, 0, ''],
        'head' => [0, 1, 2, 1, '<alignment horizontal="center" vertical="center" wrapText="1"/>'],
        'title' => [0, 2, 0, 0, ''],
        'sub' => [0, 3, 0, 0, ''],
        'int' => [0, 0, 0, 0, ''],
        'total' => [0, 1, 0, 2, ''],
        'total_num' => [164, 1, 0, 2, ''],
        'group' => [0, 4, 3, 1, '<alignment horizontal="center" vertical="center"/>'],
        'subtotal' => [0, 1, 4, 3, ''],
        'subtotal_num' => [164, 1, 4, 3, ''],
        'int_bold' => [0, 1, 0, 0, ''],
        'total_int' => [0, 1, 0, 2, ''],
    ];
    $xfs = '';
    foreach (XLSXW_STYLES as $name => $i) {
        [$nf, $font, $fill, $border, $align] = $xf[$name];
        $xfs .= '<xf numFmtId="' . $nf . '" fontId="' . $font . '" fillId="' . $fill . '" borderId="' . $border . '" xfId="0"'
            . ($nf ? ' applyNumberFormat="1"' : '') . ($font ? ' applyFont="1"' : '') . ($fill ? ' applyFill="1"' : '') . ($border ? ' applyBorder="1"' : '')
            . ($align !== '' ? ' applyAlignment="1">' . $align . '</xf>' : '/>');
    }
    return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
        . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        . '<numFmts count="1"><numFmt numFmtId="164" formatCode="#,##0.00;-#,##0.00;&quot;-&quot;"/></numFmts>'
        . '<fonts count="5">' . $fonts . '</fonts><fills count="5">' . $fills . '</fills><borders count="4">' . $borders . '</borders>'
        . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
        . '<cellXfs count="' . count(XLSXW_STYLES) . '">' . $xfs . '</cellXfs>'
        . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
        . '</styleSheet>';
}

/** A worksheet name Excel accepts (31 characters, without : \ / ? * [ ]), unique in the book. */
function xlsxw_sheet_name(string $n, array $taken): string
{
    $n = trim(preg_replace('/[:\\\\\/?*\[\]]+/', ' ', $n)) ?: 'Sheet';
    $n = function_exists('mb_substr') ? mb_substr($n, 0, 31, 'UTF-8') : substr($n, 0, 31);
    $base = $n;
    for ($i = 2; in_array(strtolower($n), $taken, true); $i++) {
        $n = (function_exists('mb_substr') ? mb_substr($base, 0, 27, 'UTF-8') : substr($base, 0, 27)) . ' (' . $i . ')';
    }
    return $n;
}

/** The complete .xlsx file of one or more worksheets (see xlsxw_sheet_xml for a sheet). */
function xlsxw_book(array $sheets, string $title = ''): string
{
    if (!$sheets) {
        $sheets = [['name' => 'Sheet1', 'rows' => []]];
    }
    $files = [];
    $wbSheets = '';
    $wbRels = '';
    $ctSheets = '';
    $taken = [];
    $defined = '';
    foreach (array_values($sheets) as $i => $sh) {
        $n = $i + 1;
        $name = xlsxw_sheet_name((string)($sh['name'] ?? 'Sheet' . $n), $taken);
        $taken[] = strtolower($name);
        $files['xl/worksheets/sheet' . $n . '.xml'] = xlsxw_sheet_xml($sh);
        $wbSheets .= '<sheet name="' . xlsxw_x($name) . '" sheetId="' . $n . '" r:id="rId' . $n . '"/>';
        $wbRels .= '<Relationship Id="rId' . $n . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet' . $n . '.xml"/>';
        $ctSheets .= '<Override PartName="/xl/worksheets/sheet' . $n . '.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
        if (!empty($sh['filter'])) {
            $defined .= '<definedName name="_xlnm._FilterDatabase" localSheetId="' . $i . '" hidden="1">\'' . str_replace("'", "''", xlsxw_x($name)) . '\'!' . preg_replace('/([A-Z]+)(\d+)/', '\$$1\$$2', $sh['filter']) . '</definedName>';
        }
        if (!empty($sh['print_titles'])) {
            $defined .= '<definedName name="_xlnm.Print_Titles" localSheetId="' . $i . '">\'' . str_replace("'", "''", xlsxw_x($name)) . '\'!' . $sh['print_titles'] . '</definedName>';
        }
    }
    $n = count($sheets);
    $files['[Content_Types].xml'] = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
        . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
        . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/>'
        . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
        . $ctSheets
        . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
        . '<Override PartName="/docProps/core.xml" ContentType="application/vnd.openxmlformats-package.core-properties+xml"/>'
        . '<Override PartName="/docProps/app.xml" ContentType="application/vnd.openxmlformats-officedocument.extended-properties+xml"/>'
        . '</Types>';
    $files['_rels/.rels'] = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
        . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
        . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
        . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/package/2006/relationships/metadata/core-properties" Target="docProps/core.xml"/>'
        . '<Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/extended-properties" Target="docProps/app.xml"/>'
        . '</Relationships>';
    $files['xl/workbook.xml'] = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
        . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
        . '<bookViews><workbookView xWindow="0" yWindow="0" windowWidth="28800" windowHeight="15000"/></bookViews>'
        . '<sheets>' . $wbSheets . '</sheets>' . ($defined !== '' ? '<definedNames>' . $defined . '</definedNames>' : '') . '</workbook>';
    $files['xl/_rels/workbook.xml.rels'] = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
        . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' . $wbRels
        . '<Relationship Id="rId' . ($n + 1) . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
        . '</Relationships>';
    $files['xl/styles.xml'] = xlsxw_styles_xml();
    $now = gmdate('Y-m-d\TH:i:s\Z');
    $app = function_exists('setting') ? (string)setting('system_name', 'G-SMaRT HRIS') : 'G-SMaRT HRIS';
    $files['docProps/core.xml'] = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
        . '<cp:coreProperties xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties" xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:dcterms="http://purl.org/dc/terms/" xmlns:dcmitype="http://purl.org/dc/dcmitype/" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">'
        . '<dc:title>' . xlsxw_x($title) . '</dc:title><dc:creator>' . xlsxw_x($app) . '</dc:creator>'
        . '<dcterms:created xsi:type="dcterms:W3CDTF">' . $now . '</dcterms:created><dcterms:modified xsi:type="dcterms:W3CDTF">' . $now . '</dcterms:modified>'
        . '</cp:coreProperties>';
    $files['docProps/app.xml'] = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
        . '<Properties xmlns="http://schemas.openxmlformats.org/officeDocument/2006/extended-properties"><Application>' . xlsxw_x($app) . '</Application></Properties>';
    return xlsxw_zip($files);
}

/** A ZIP archive of [name => content] (deflated when zlib is there, else stored). */
function xlsxw_zip(array $files): string
{
    $out = '';
    $central = '';
    $t = getdate();
    $dosTime = ($t['hours'] << 11) | ($t['minutes'] << 5) | intdiv($t['seconds'], 2);
    $dosDate = (max(0, $t['year'] - 1980) << 9) | ($t['mon'] << 5) | $t['mday'];
    foreach ($files as $name => $data) {
        $data = (string)$data;
        $crc = crc32($data);
        $deflate = function_exists('gzdeflate');
        $body = $deflate ? gzdeflate($data, 6) : $data;
        $method = $deflate ? 8 : 0;
        $offset = strlen($out);
        $out .= "PK\x03\x04" . pack('vvvvvVVVvv', 20, 0x0800, $method, $dosTime, $dosDate, $crc, strlen($body), strlen($data), strlen($name), 0) . $name . $body;
        $central .= "PK\x01\x02" . pack('vvvvvvVVVvvvvvVV', 20, 20, 0x0800, $method, $dosTime, $dosDate, $crc, strlen($body), strlen($data), strlen($name), 0, 0, 0, 0, 0, $offset) . $name;
    }
    return $out . $central . "PK\x05\x06" . pack('vvvvVVv', 0, 0, count($files), count($files), strlen($central), strlen($out), 0);
}

/** Send a workbook to the browser and stop. */
function xlsxw_send(string $filename, string $bin): void
{
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    $filename = preg_replace('/[^A-Za-z0-9._ -]+/', '_', $filename);
    if (!preg_match('/\.xlsx$/i', $filename)) {
        $filename = preg_replace('/\.csv$/i', '', $filename) . '.xlsx';
    }
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Content-Length: ' . strlen($bin));
    header('Cache-Control: private, max-age=0');
    echo $bin;
    exit;
}

/** The rows of a CSV export as an Excel workbook (header row bold, kept in view, with a filter). */
function xlsxw_download(string $filename, array $header, array $rowsData): void
{
    $rows = [];
    if ($header) {
        $rows[] = array_map(fn($h) => ['v' => (string)$h, 's' => 'head'], array_values($header));
    }
    foreach ($rowsData as $r) {
        $rows[] = array_values((array)$r);
    }
    $name = preg_replace('/\.(csv|xlsx)$/i', '', basename($filename));
    $sheet = ['name' => ucfirst(str_replace('_', ' ', preg_replace('/_\d{8}.*$/', '', $name))) ?: 'Export', 'rows' => $rows,
        'freeze' => $header ? [1, 0] : null, 'landscape' => count($header) > 6, 'fit' => count($header) > 6];
    if ($header && $rowsData) {
        $sheet['filter'] = 'A1:' . xlsxw_col(count($header) - 1) . (count($rows));
        $sheet['print_titles'] = '$1:$1';
    }
    xlsxw_send($name . '.xlsx', xlsxw_book([$sheet], $name));
}
