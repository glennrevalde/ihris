<?php
/**
 * v42: a small PDF writer for the payslips (A4 portrait, Helvetica), with images.
 *
 * Same drawing calls as the payslip layout uses (text, line, rect, width) plus image(), so the company logo prints
 * on the downloaded PDF payslip like on the screen. Coordinates are in points from the top-left corner of the
 * page; text y is the baseline. Colours are gray levels: 0 = black, 1 = white. Text is written in the
 * Windows-1252 (WinAnsi) character set, so names with ñ, é, … print correctly.
 */
final class GsPdfDoc
{
    private const W_REG = [0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,278,278,355,556,556,889,667,191,333,333,389,584,278,333,278,278,556,556,556,556,556,556,556,556,556,556,278,278,584,584,584,556,1015,667,667,722,722,667,611,778,722,278,500,667,556,833,722,778,667,778,722,667,611,722,667,944,667,667,611,278,278,278,469,556,333,556,556,500,556,556,278,556,556,222,222,500,222,833,556,556,556,556,333,500,278,556,500,722,500,500,500,334,260,334,584,350,556,350,222,556,333,1000,556,556,333,1000,667,333,1000,350,611,350,350,222,222,333,333,350,556,1000,333,1000,500,333,944,350,500,667,278,333,556,556,556,556,260,556,333,737,370,556,584,333,737,333,400,584,333,333,333,556,537,278,333,333,365,556,834,834,834,611,667,667,667,667,667,667,1000,722,667,667,667,667,278,278,278,278,722,722,778,778,778,778,778,584,778,722,722,722,722,667,667,611,556,556,556,556,556,556,889,500,556,556,556,556,278,278,278,278,556,556,556,556,556,556,556,584,611,556,556,556,556,500,556,500];
    private const W_BOLD = [0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,278,333,474,556,556,889,722,238,333,333,389,584,278,333,278,278,556,556,556,556,556,556,556,556,556,556,333,333,584,584,584,611,975,722,722,722,722,667,611,778,722,278,556,722,611,833,722,778,667,778,722,667,611,722,667,944,667,667,611,333,278,333,584,556,333,556,611,556,611,556,333,611,611,278,278,556,278,889,611,611,611,611,389,556,333,611,556,778,556,556,500,389,280,389,584,350,556,350,278,556,500,1000,556,556,333,1000,667,333,1000,350,611,350,350,278,278,500,500,350,556,1000,333,1000,556,333,944,350,500,667,278,333,556,556,556,556,280,556,333,737,370,556,584,333,737,333,400,584,333,333,333,611,556,278,333,333,365,556,834,834,834,611,722,722,722,722,722,722,1000,722,667,667,667,667,278,278,278,278,722,722,778,778,778,778,778,584,778,722,722,722,722,667,667,611,556,556,556,556,556,556,889,556,556,556,556,556,278,278,278,278,611,611,611,611,611,611,611,584,611,611,611,611,611,556,611,556];

    private float $w;
    private float $h;
    /** @var string[] content stream of every page */
    private array $pages = [];
    /** @var array<string, array{data:string, w:int, h:int, cs:string, decode:string, name:string}> images by file key */
    private array $images = [];

    public function __construct(float $width = 595.28, float $height = 841.89)
    {
        $this->w = $width;
        $this->h = $height;
    }

    public function width(): float
    {
        return $this->w;
    }

    public function height(): float
    {
        return $this->h;
    }

    public function addPage(): void
    {
        $this->pages[] = '';
    }

    private function put(string $ops): void
    {
        if (!$this->pages) {
            $this->addPage();
        }
        $this->pages[count($this->pages) - 1] .= $ops . "\n";
    }

    private static function n(float $v): string
    {
        $s = rtrim(rtrim(sprintf('%.3F', $v), '0'), '.');
        return $s === '-0' || $s === '' ? '0' : $s;
    }

    /** UTF-8 text in the WinAnsi set (characters outside it become "?"). */
    private static function ansi(string $s): string
    {
        if ($s === '' || !preg_match('/[\x80-\xFF]/', $s)) {
            return $s;
        }
        if (function_exists('mb_convert_encoding')) {
            $out = '';
            foreach (preg_split('//u', $s, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $ch) {
                $c = @mb_convert_encoding($ch, 'Windows-1252', 'UTF-8');
                $out .= ($c === false || $c === '' || ($c === '?' && $ch !== '?')) ? '?' : $c;
            }
            return $out;
        }
        $c = function_exists('iconv') ? @iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $s) : false;
        return $c === false ? preg_replace('/[\x80-\xFF]+/', '?', $s) : $c;
    }

    /** Width of a text in points. */
    public function textWidth(string $s, float $size = 9, bool $bold = false): float
    {
        $t = self::ansi($s);
        $tab = $bold ? self::W_BOLD : self::W_REG;
        $sum = 0;
        $len = strlen($t);
        for ($i = 0; $i < $len; $i++) {
            $sum += $tab[ord($t[$i])] ?: 556;
        }
        return $sum * $size / 1000;
    }

    /** Text at (x, baseline y); align L, C or R around x; gray 0 = black ... 1 = white. */
    public function text(float $x, float $y, string $s, float $size = 9, bool $bold = false, string $align = 'L', float $gray = 0): void
    {
        if ($s === '') {
            return;
        }
        $wd = $align === 'L' ? 0 : $this->textWidth($s, $size, $bold);
        if ($align === 'C') {
            $x -= $wd / 2;
        } elseif ($align === 'R') {
            $x -= $wd;
        }
        $t = strtr(self::ansi($s), ['\\' => '\\\\', '(' => '\\(', ')' => '\\)', "\r" => '', "\n" => ' ']);
        $this->put('BT ' . self::n($gray) . ' g /' . ($bold ? 'F2' : 'F1') . ' ' . self::n($size) . ' Tf ' . self::n($x) . ' ' . self::n($this->h - $y) . ' Td (' . $t . ') Tj ET');
    }

    public function line(float $x1, float $y1, float $x2, float $y2, float $width = 0.5, float $gray = 0): void
    {
        $this->put('q ' . self::n($gray) . ' G ' . self::n($width) . ' w ' . self::n($x1) . ' ' . self::n($this->h - $y1) . ' m ' . self::n($x2) . ' ' . self::n($this->h - $y2) . ' l S Q');
    }

    /** Rectangle with its top-left corner at (x, y); $fill = gray level of the fill (null = no fill). */
    public function rect(float $x, float $y, float $w, float $h, ?float $fill = null, bool $stroke = true, float $width = 0.5): void
    {
        if ($fill === null && !$stroke) {
            return;
        }
        $op = $fill !== null && $stroke ? 'B' : ($fill !== null ? 'f' : 'S');
        $this->put('q ' . ($fill !== null ? self::n($fill) . ' g ' : '') . self::n($width) . ' w ' . self::n($x) . ' ' . self::n($this->h - $y - $h) . ' ' . self::n($w) . ' ' . self::n($h) . ' re ' . $op . ' Q');
    }

    /**
     * Load an image file (JPG directly; PNG, GIF and WEBP through GD, flattened on white).
     * Returns [key, width px, height px] or null when it cannot be read.
     */
    public function loadImage(string $file): ?array
    {
        $key = md5($file . '|' . (string)@filemtime($file));
        if (isset($this->images[$key])) {
            return [$key, $this->images[$key]['w'], $this->images[$key]['h']];
        }
        $info = @getimagesize($file);
        if (!$info) {
            return null;
        }
        $data = null;
        $ch = (int)($info['channels'] ?? 3);
        if ($info[2] === IMAGETYPE_JPEG) {
            $data = (string)@file_get_contents($file);
            $cs = $ch === 4 ? 'DeviceCMYK' : ($ch === 1 ? 'DeviceGray' : 'DeviceRGB');
            $decode = $ch === 4 ? ' /Decode [1 0 1 0 1 0 1 0]' : '';
        }
        if (($data === null || $data === '') && function_exists('imagecreatefromstring')) {
            $src = @imagecreatefromstring((string)@file_get_contents($file));
            if (!$src) {
                return null;
            }
            $w = imagesx($src);
            $h = imagesy($src);
            $flat = imagecreatetruecolor($w, $h);
            imagefill($flat, 0, 0, imagecolorallocate($flat, 255, 255, 255));
            imagecopy($flat, $src, 0, 0, 0, 0, $w, $h);
            ob_start();
            imagejpeg($flat, null, 92);
            $data = (string)ob_get_clean();
            imagedestroy($src);
            imagedestroy($flat);
            $info[0] = $w;
            $info[1] = $h;
            $cs = 'DeviceRGB';
            $decode = '';
        }
        if ($data === null || $data === '') {
            return null;
        }
        $this->images[$key] = ['data' => $data, 'w' => (int)$info[0], 'h' => (int)$info[1], 'cs' => $cs, 'decode' => $decode, 'name' => 'Im' . (count($this->images) + 1)];
        return [$key, (int)$info[0], (int)$info[1]];
    }

    /** Draw a loaded image (key from loadImage) with its top-left corner at (x, y), w x h points. */
    public function image(string $key, float $x, float $y, float $w, float $h): void
    {
        if (!isset($this->images[$key])) {
            return;
        }
        $this->put('q ' . self::n($w) . ' 0 0 ' . self::n($h) . ' ' . self::n($x) . ' ' . self::n($this->h - $y - $h) . ' cm /' . $this->images[$key]['name'] . ' Do Q');
    }

    /** The PDF document as a string. */
    public function output(): string
    {
        if (!$this->pages) {
            $this->addPage();
        }
        $objs = [];   // object number => body
        $objs[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $objs[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
        $objs[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';
        $n = 5;
        $xo = '';
        foreach ($this->images as $img) {
            $objs[$n] = "<< /Type /XObject /Subtype /Image /Width {$img['w']} /Height {$img['h']} /ColorSpace /{$img['cs']} /BitsPerComponent 8 /Filter /DCTDecode{$img['decode']} /Length " . strlen($img['data']) . " >>\nstream\n" . $img['data'] . "\nendstream";
            $xo .= '/' . $img['name'] . ' ' . $n . ' 0 R ';
            $n++;
        }
        $res = '<< /ProcSet [/PDF /Text /ImageC /ImageB] /Font << /F1 3 0 R /F2 4 0 R >>' . ($xo !== '' ? ' /XObject << ' . $xo . '>>' : '') . ' >>';
        $kids = [];
        foreach ($this->pages as $content) {
            $zip = function_exists('gzcompress');
            $body = $zip ? gzcompress($content) : $content;
            $objs[$n] = '<< /Length ' . strlen($body) . ($zip ? ' /Filter /FlateDecode' : '') . " >>\nstream\n" . $body . "\nendstream";
            $objs[$n + 1] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 ' . self::n($this->w) . ' ' . self::n($this->h) . '] /Resources ' . $res . ' /Contents ' . $n . ' 0 R >>';
            $kids[] = ($n + 1) . ' 0 R';
            $n += 2;
        }
        $objs[2] = '<< /Type /Pages /Kids [' . implode(' ', $kids) . '] /Count ' . count($kids) . ' >>';
        ksort($objs);
        $out = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [];
        foreach ($objs as $i => $body) {
            $offsets[$i] = strlen($out);
            $out .= $i . " 0 obj\n" . $body . "\nendobj\n";
        }
        $xref = strlen($out);
        $count = max(array_keys($objs)) + 1;
        $out .= "xref\n0 " . $count . "\n0000000000 65535 f \n";
        for ($i = 1; $i < $count; $i++) {
            $out .= sprintf('%010d 00000 n ', $offsets[$i] ?? 0) . "\n";
        }
        return $out . "trailer\n<< /Size " . $count . " /Root 1 0 R >>\nstartxref\n" . $xref . "\n%%EOF";
    }
}
