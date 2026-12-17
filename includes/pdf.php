<?php
/**
 * SimplePDF — a small dependency-free PDF writer (core fonts, text, shapes, tables).
 * Used for certificate and report downloads, so the project needs no Composer packages.
 * Coordinates are in points (1/72 inch) measured from the TOP-LEFT corner.
 */
class SimplePDF
{
    private float $w;
    private float $h;
    private array $pages = [];
    private int $page = -1;
    private array $fonts = [];          // name => index
    private static ?array $widths = null;
    private string $font = 'Helvetica';
    private float $size = 11;
    private string $textColor = '0 0 0';
    public float $marginX = 40;
    public float $marginTop = 50;
    public float $marginBottom = 50;
    public float $y = 50;
    private $headerCb = null;
    private $footerCb = null;
    private string $title = '';

    public function __construct(string $orientation = 'P', string $title = '')
    {
        [$this->w, $this->h] = $orientation === 'L' ? [841.89, 595.28] : [595.28, 841.89];
        $this->title = $title;
        if (self::$widths === null) self::$widths = require __DIR__ . '/pdf_fonts.php';
    }

    public function width(): float { return $this->w; }
    public function height(): float { return $this->h; }
    public function onHeader(callable $cb): void { $this->headerCb = $cb; }
    public function onFooter(callable $cb): void { $this->footerCb = $cb; }

    public function addPage(): void
    {
        if ($this->page >= 0 && $this->footerCb) ($this->footerCb)($this, $this->page + 1);
        $this->pages[] = '';
        $this->page++;
        $this->y = $this->marginTop;
        if ($this->headerCb) ($this->headerCb)($this, $this->page + 1);
        $this->setFont($this->font, $this->size);
    }

    private function out(string $s): void { $this->pages[$this->page] .= $s . "\n"; }

    public function setFont(string $font, float $size): void
    {
        if (!isset(self::$widths[$font])) $font = 'Helvetica';
        $this->font = $font;
        $this->size = $size;
        if (!isset($this->fonts[$font])) $this->fonts[$font] = count($this->fonts) + 1;
    }

    private static function rgb(string $hex): string
    {
        $hex = ltrim($hex, '#');
        if (strlen($hex) === 3) $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
        return sprintf('%.3F %.3F %.3F', hexdec(substr($hex, 0, 2)) / 255, hexdec(substr($hex, 2, 2)) / 255, hexdec(substr($hex, 4, 2)) / 255);
    }
    public function textColor(string $hex): void { $this->textColor = self::rgb($hex); }
    public function fillColor(string $hex): void { $this->out(self::rgb($hex) . ' rg'); }
    public function drawColor(string $hex): void { $this->out(self::rgb($hex) . ' RG'); }
    public function lineWidth(float $w): void { $this->out(sprintf('%.2F w', $w)); }

    private static function encode(string $s): string
    {
        $s = str_replace(['₹', '★', '✓'], ['Rs.', '*', 'v'], $s);
        if (function_exists('mb_convert_encoding')) $s = mb_convert_encoding($s, 'Windows-1252', 'UTF-8');
        elseif (function_exists('iconv')) $s = (string) iconv('UTF-8', 'Windows-1252//TRANSLIT', $s);
        return $s;
    }

    public function stringWidth(string $s, ?string $font = null, ?float $size = null): float
    {
        $font = $font ?? $this->font;
        $size = $size ?? $this->size;
        $enc = self::encode($s);
        $w = 0;
        $tbl = self::$widths[$font];
        for ($i = 0, $n = strlen($enc); $i < $n; $i++) $w += $tbl[ord($enc[$i])] ?? 500;
        return $w * $size / 1000;
    }

    public function text(float $x, float $y, string $s): void
    {
        $enc = str_replace(['\\', '(', ')', "\r"], ['\\\\', '\\(', '\\)', ''], self::encode($s));
        $this->out(sprintf('BT %s rg /F%d %.2F Tf %.2F %.2F Td (%s) Tj ET', $this->textColor, $this->fonts[$this->font], $this->size, $x, $this->h - $y, $enc));
    }

    public function textCenter(float $y, string $s, ?float $x1 = null, ?float $x2 = null): void
    {
        $x1 = $x1 ?? 0;
        $x2 = $x2 ?? $this->w;
        $this->text($x1 + (($x2 - $x1) - $this->stringWidth($s)) / 2, $y, $s);
    }

    public function textRight(float $xRight, float $y, string $s): void
    {
        $this->text($xRight - $this->stringWidth($s), $y, $s);
    }

    /** Fit text into width by truncating with an ellipsis. */
    public function fit(string $s, float $maxW): string
    {
        if ($this->stringWidth($s) <= $maxW) return $s;
        while ($s !== '' && $this->stringWidth($s . '...') > $maxW) $s = mb_substr($s, 0, -1);
        return $s . '...';
    }

    /** Word-wrap into lines no wider than $maxW. */
    public function wrap(string $s, float $maxW): array
    {
        $lines = [];
        foreach (preg_split('/\R/', $s) as $para) {
            $line = '';
            foreach (preg_split('/\s+/', trim($para)) as $word) {
                $try = $line === '' ? $word : $line . ' ' . $word;
                if ($this->stringWidth($try) <= $maxW || $line === '') $line = $try;
                else { $lines[] = $line; $line = $word; }
            }
            $lines[] = $line;
        }
        return $lines;
    }

    public function rect(float $x, float $y, float $w, float $h, string $style = 'S'): void
    {
        $op = ['S' => 'S', 'F' => 'f', 'FD' => 'B', 'DF' => 'B'][$style] ?? 'S';
        $this->out(sprintf('%.2F %.2F %.2F %.2F re %s', $x, $this->h - $y - $h, $w, $h, $op));
    }

    public function line(float $x1, float $y1, float $x2, float $y2): void
    {
        $this->out(sprintf('%.2F %.2F m %.2F %.2F l S', $x1, $this->h - $y1, $x2, $this->h - $y2));
    }

    public function circle(float $cx, float $cy, float $r, string $style = 'S'): void
    {
        $k = 0.5523 * $r;
        $cy = $this->h - $cy;
        $op = ['S' => 'S', 'F' => 'f', 'FD' => 'B'][$style] ?? 'S';
        $this->out(sprintf(
            '%.2F %.2F m %.2F %.2F %.2F %.2F %.2F %.2F c %.2F %.2F %.2F %.2F %.2F %.2F c %.2F %.2F %.2F %.2F %.2F %.2F c %.2F %.2F %.2F %.2F %.2F %.2F c %s',
            $cx + $r, $cy,
            $cx + $r, $cy + $k, $cx + $k, $cy + $r, $cx, $cy + $r,
            $cx - $k, $cy + $r, $cx - $r, $cy + $k, $cx - $r, $cy,
            $cx - $r, $cy - $k, $cx - $k, $cy - $r, $cx, $cy - $r,
            $cx + $k, $cy - $r, $cx + $r, $cy - $k, $cx + $r, $cy,
            $op
        ));
    }

    public function triangle(array $p, string $style = 'F'): void
    {
        $op = $style === 'F' ? 'f' : 'S';
        $this->out(sprintf('%.2F %.2F m %.2F %.2F l %.2F %.2F l h %s', $p[0], $this->h - $p[1], $p[2], $this->h - $p[3], $p[4], $this->h - $p[5], $op));
    }

    /** Ensure there is $need vertical space left, otherwise start a new page. Returns true if a page was added. */
    public function ensureSpace(float $need): bool
    {
        if ($this->y + $need > $this->h - $this->marginBottom) { $this->addPage(); return true; }
        return false;
    }

    /**
     * Draw a data table with repeating header rows and zebra striping.
     * @param array $cols [['label'=>..., 'w'=>fraction|points, 'align'=>'L|R|C'], ...]
     */
    public function table(array $cols, array $rows): void
    {
        $avail = $this->w - 2 * $this->marginX;
        $sum = array_sum(array_column($cols, 'w'));
        foreach ($cols as &$c) $c['pw'] = $c['w'] / $sum * $avail;
        unset($c);
        $rowH = 20;
        $drawHead = function () use ($cols, $rowH) {
            $this->fillColor('#0b1736');
            $this->rect($this->marginX, $this->y, $this->w - 2 * $this->marginX, $rowH, 'F');
            $this->setFont('Helvetica-Bold', 8.5);
            $this->textColor('#ffffff');
            $x = $this->marginX;
            foreach ($cols as $c) {
                $label = $this->fit(strtoupper($c['label']), $c['pw'] - 10);
                $this->cell($x, $this->y + 13.5, $c['pw'], $label, $c['align'] ?? 'L');
                $x += $c['pw'];
            }
            $this->y += $rowH;
        };
        $drawHead();
        $i = 0;
        foreach ($rows as $row) {
            if ($this->ensureSpace($rowH)) $drawHead();
            if ($i % 2 === 1) {
                $this->fillColor('#f1f4f9');
                $this->rect($this->marginX, $this->y, $this->w - 2 * $this->marginX, $rowH, 'F');
            }
            $this->setFont('Helvetica', 8.5);
            $this->textColor('#1c2540');
            $x = $this->marginX;
            foreach (array_values($row) as $j => $val) {
                if (!isset($cols[$j])) break;
                $txt = $this->fit((string) $val, $cols[$j]['pw'] - 10);
                $this->cell($x, $this->y + 13.5, $cols[$j]['pw'], $txt, $cols[$j]['align'] ?? 'L');
                $x += $cols[$j]['pw'];
            }
            $this->drawColor('#e3e8f0');
            $this->lineWidth(0.5);
            $this->line($this->marginX, $this->y + $rowH, $this->w - $this->marginX, $this->y + $rowH);
            $this->y += $rowH;
            $i++;
        }
        if (!$rows) {
            $this->setFont('Helvetica-Oblique', 9);
            $this->textColor('#8792ab');
            $this->textCenter($this->y + 18, 'No records found for the selected filters.');
            $this->y += 28;
        }
    }

    private function cell(float $x, float $baseline, float $w, string $txt, string $align): void
    {
        if ($align === 'R') $this->textRight($x + $w - 5, $baseline, $txt);
        elseif ($align === 'C') $this->textCenter($baseline, $txt, $x, $x + $w);
        else $this->text($x + 5, $baseline, $txt);
    }

    /** Build the PDF document as a string. */
    public function render(): string
    {
        if ($this->page < 0) $this->addPage();
        if ($this->footerCb) ($this->footerCb)($this, $this->page + 1);
        $this->footerCb = null;

        $objs = [];
        $fontObj = [];
        $n = 3; // 1 catalog, 2 pages, 3 info
        foreach ($this->fonts as $name => $idx) {
            $fontObj[$idx] = ++$n;
            $objs[$n] = "<< /Type /Font /Subtype /Type1 /BaseFont /$name /Encoding /WinAnsiEncoding >>";
        }
        $fontRes = '';
        foreach ($fontObj as $idx => $obj) $fontRes .= "/F$idx $obj 0 R ";
        $kids = [];
        $compress = function_exists('gzcompress');
        foreach ($this->pages as $content) {
            $data = $compress ? gzcompress($content) : $content;
            $contentObj = ++$n;
            $objs[$contentObj] = '<< ' . ($compress ? '/Filter /FlateDecode ' : '') . '/Length ' . strlen($data) . " >>\nstream\n" . $data . "\nendstream";
            $pageObj = ++$n;
            $objs[$pageObj] = sprintf('<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %.2F %.2F] /Resources << /Font << %s>> >> /Contents %d 0 R >>', $this->w, $this->h, $fontRes, $contentObj);
            $kids[] = "$pageObj 0 R";
        }
        $objs[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $objs[2] = '<< /Type /Pages /Kids [' . implode(' ', $kids) . '] /Count ' . count($kids) . ' >>';
        $t = str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], self::encode($this->title));
        $objs[3] = '<< /Title (' . $t . ') /Producer (EduSphere CMS SimplePDF) /CreationDate (D:' . date('YmdHis') . ') >>';
        ksort($objs);

        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [];
        foreach ($objs as $id => $body) {
            $offsets[$id] = strlen($pdf);
            $pdf .= "$id 0 obj\n$body\nendobj\n";
        }
        $xref = strlen($pdf);
        $count = max(array_keys($objs)) + 1;
        $pdf .= "xref\n0 $count\n0000000000 65535 f \n";
        for ($i = 1; $i < $count; $i++) $pdf .= sprintf("%010d 00000 n \n", $offsets[$i] ?? 0);
        $pdf .= "trailer\n<< /Size $count /Root 1 0 R /Info 3 0 R >>\nstartxref\n$xref\n%%EOF";
        return $pdf;
    }

    public function output(string $filename, bool $inline = false): void
    {
        $data = $this->render();
        while (ob_get_level()) ob_end_clean();
        header('Content-Type: application/pdf');
        header('Content-Length: ' . strlen($data));
        header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . str_replace('"', '', $filename) . '"');
        header('Cache-Control: private, max-age=0, must-revalidate');
        echo $data;
        exit;
    }
}
