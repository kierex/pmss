<?php
/**
 * Minimal pure-PHP PDF writer for tabular reports (no Composer / extensions beyond mbstring).
 * Uses the built-in Helvetica fonts, so nothing has to be embedded. A4, portrait or landscape,
 * repeating page header + column headings, zebra rows, wrapped cells, optional totals row,
 * and "Page X of Y" footer.
 */
class SimplePdf {
    private const REG = [278,278,355,556,556,889,667,191,333,333,389,584,278,333,278,278,
        556,556,556,556,556,556,556,556,556,556,278,278,584,584,584,556,1015,
        667,667,722,722,667,611,778,722,278,500,667,556,833,722,778,667,778,722,667,611,722,667,944,667,667,611,
        278,278,278,469,556,333,
        556,556,500,556,556,278,556,556,222,222,500,222,833,556,556,556,556,333,500,278,556,500,722,500,500,500,
        334,260,334,584];
    private const BOLD = [278,333,474,556,556,889,722,238,333,333,389,584,278,333,278,278,
        556,556,556,556,556,556,556,556,556,556,333,333,584,584,584,611,975,
        722,722,722,722,667,611,778,722,278,556,722,611,833,722,778,667,778,722,667,611,722,667,944,667,667,611,
        333,278,333,584,556,333,
        556,611,556,611,556,333,611,611,278,278,556,278,889,611,611,611,611,389,556,333,611,556,778,556,556,500,
        389,280,389,584];

    private float $w;
    private float $h;
    private float $margin = 36.0;
    private array $pages = [];
    private string $cur = '';
    private float $y = 0.0;
    private string $title;
    private string $appName;
    private array $meta;
    private array $headers = [];
    private array $colW = [];
    private array $aligns = [];
    private int $headerBottom = 0;

    public function __construct(string $appName, string $title, array $meta = [], bool $landscape = true) {
        $this->appName = $appName;
        $this->title = $title;
        $this->meta = $meta;
        $this->w = $landscape ? 841.89 : 595.28;
        $this->h = $landscape ? 595.28 : 841.89;
    }

    /* ── text helpers ── */
    private static function win(string $s): string {
        $s = str_replace(['₱', '–', '—', '•', '’', '‘', '“', '”', '…'], ['PHP ', '-', '-', '*', "'", "'", '"', '"', '...'], $s);
        $s = preg_replace('/[\x00-\x08\x0B-\x1F\x7F]/', '', $s);
        if (function_exists('mb_convert_encoding')) {
            $c = @mb_convert_encoding($s, 'Windows-1252', 'UTF-8');
            if ($c !== false) return $c;
        }
        return preg_replace('/[^\x20-\x7E\n]/', '?', $s);
    }
    private static function esc(string $s): string {
        return str_replace(['\\', '(', ')', "\r"], ['\\\\', '\\(', '\\)', ''], $s);
    }
    private function tw(string $s, float $size, bool $bold = false): float {
        $tbl = $bold ? self::BOLD : self::REG;
        $t = 0;
        $n = strlen($s);
        for ($i = 0; $i < $n; $i++) {
            $o = ord($s[$i]) - 32;
            $t += ($o >= 0 && $o < 95) ? $tbl[$o] : 556;
        }
        return $t * $size / 1000;
    }
    /** Wrap a (Windows-1252) string to a max width; returns lines. */
    private function wrap(string $s, float $maxW, float $size, bool $bold = false): array {
        $out = [];
        foreach (preg_split('/\R/', $s) as $para) {
            $line = '';
            foreach (preg_split('/\s+/', trim($para)) as $word) {
                if ($word === '') continue;
                // hard-break words wider than the column
                while ($this->tw($word, $size, $bold) > $maxW && strlen($word) > 1) {
                    $cut = strlen($word) - 1;
                    while ($cut > 1 && $this->tw(substr($word, 0, $cut), $size, $bold) > $maxW) $cut--;
                    if ($line !== '') { $out[] = $line; $line = ''; }
                    $out[] = substr($word, 0, $cut);
                    $word = substr($word, $cut);
                }
                $try = $line === '' ? $word : $line . ' ' . $word;
                if ($line !== '' && $this->tw($try, $size, $bold) > $maxW) { $out[] = $line; $line = $word; }
                else $line = $try;
            }
            $out[] = $line;
        }
        return $out ?: [''];
    }

    /* ── drawing primitives (y measured from the top of the page) ── */
    private function text(float $x, float $y, string $s, float $size, bool $bold = false, string $color = '0 g'): void {
        $this->cur .= sprintf("BT %s /%s %.2F Tf %.2F %.2F Td (%s) Tj ET\n",
            $color, $bold ? 'F2' : 'F1', $size, $x, $this->h - $y, self::esc($s));
    }
    private function rect(float $x, float $yTop, float $w, float $hgt, string $fill): void {
        $this->cur .= sprintf("%s %.2F %.2F %.2F %.2F re f\n", $fill, $x, $this->h - $yTop - $hgt, $w, $hgt);
    }
    private function hline(float $y, float $x1, float $x2, string $color = '0.8 G'): void {
        $this->cur .= sprintf("%s 0.5 w %.2F %.2F m %.2F %.2F l S\n", $color, $x1, $this->h - $y, $x2, $this->h - $y);
    }

    private function newPage(): void {
        if ($this->cur !== '') $this->pages[] = $this->cur;
        $this->cur = '';
        $y = $this->margin;
        $this->text($this->margin, $y + 12, self::win($this->appName), 14, true, '0.10 0.29 0.48 rg');
        $this->text($this->margin, $y + 28, self::win($this->title), 11, true);
        $y += 42;
        foreach ($this->meta as $m) {
            $this->text($this->margin, $y + 8, self::win($m), 8.5, false, '0.35 g');
            $y += 11;
        }
        $y += 4;
        $this->hline($y, $this->margin, $this->w - $this->margin, '0.10 0.29 0.48 RG');
        $this->y = $y + 8;
        if ($this->headers) $this->drawHeaderRow();
    }

    private function drawHeaderRow(): void {
        $x = $this->margin;
        $lines = [];
        $maxL = 1;
        foreach ($this->headers as $i => $hd) {
            $lines[$i] = $this->wrap(self::win($hd), $this->colW[$i] - 8, 8.5, true);
            $maxL = max($maxL, count($lines[$i]));
        }
        $rh = $maxL * 11 + 6;
        $this->rect($this->margin, $this->y, array_sum($this->colW), $rh, '0.10 0.29 0.48 rg');
        foreach ($this->headers as $i => $hd) {
            $ly = $this->y + 11;
            foreach ($lines[$i] as $ln) {
                $tx = $this->aligns[$i] === 'R' ? $x + $this->colW[$i] - 4 - $this->tw($ln, 8.5, true) : $x + 4;
                $this->text($tx, $ly, $ln, 8.5, true, '1 g');
                $ly += 11;
            }
            $x += $this->colW[$i];
        }
        $this->y += $rh;
    }

    /**
     * @param string[] $headers      column headings
     * @param array[]  $rows         row arrays of already-formatted strings (same order as headers)
     * @param string[] $aligns       'L' or 'R' per column
     * @param ?array   $totalsRow    optional bold final row
     */
    public function table(array $headers, array $rows, array $aligns = [], ?array $totalsRow = null): void {
        $n = count($headers);
        $this->headers = $headers;
        $this->aligns = [];
        for ($i = 0; $i < $n; $i++) $this->aligns[$i] = ($aligns[$i] ?? 'L') === 'R' ? 'R' : 'L';

        // Column widths: natural width of the widest cell (sampled), then scaled to fit the page
        $avail = $this->w - 2 * $this->margin;
        $nat = [];
        $sample = array_slice($rows, 0, 300);
        if ($totalsRow) $sample[] = $totalsRow;
        for ($i = 0; $i < $n; $i++) {
            $m = $this->tw(self::win($headers[$i]), 8.5, true);
            foreach ($sample as $r) $m = max($m, $this->tw(self::win((string)($r[$i] ?? '')), 8.5));
            $nat[$i] = min(max($m + 10, 34), 230);
        }
        $sum = array_sum($nat);
        $this->colW = [];
        foreach ($nat as $i => $wd) $this->colW[$i] = $wd * $avail / $sum;

        $this->newPage();
        $limit = $this->h - $this->margin - 22;
        $all = $rows;
        if ($totalsRow) $all[] = $totalsRow;
        $last = count($all) - 1;
        $zebra = false;
        foreach ($all as $ri => $r) {
            $isTotal = $totalsRow && $ri === $last;
            $cells = [];
            $maxL = 1;
            for ($i = 0; $i < $n; $i++) {
                $cells[$i] = $this->wrap(self::win((string)($r[$i] ?? '')), $this->colW[$i] - 8, 8.5, $isTotal);
                $maxL = max($maxL, count($cells[$i]));
            }
            $rh = $maxL * 11 + 5;
            if ($this->y + $rh > $limit) $this->newPage();
            if ($isTotal) $this->rect($this->margin, $this->y, array_sum($this->colW), $rh, '0.88 0.92 0.97 rg');
            elseif ($zebra) $this->rect($this->margin, $this->y, array_sum($this->colW), $rh, '0.965 g');
            $x = $this->margin;
            for ($i = 0; $i < $n; $i++) {
                $ly = $this->y + 10.5;
                foreach ($cells[$i] as $ln) {
                    $tx = $this->aligns[$i] === 'R' ? $x + $this->colW[$i] - 4 - $this->tw($ln, 8.5, $isTotal) : $x + 4;
                    $this->text($tx, $ly, $ln, 8.5, $isTotal);
                    $ly += 11;
                }
                $x += $this->colW[$i];
            }
            $this->hline($this->y + $rh, $this->margin, $this->margin + array_sum($this->colW), '0.88 G');
            $this->y += $rh;
            $zebra = !$zebra;
        }
        if (!$rows) {
            $this->text($this->margin + 4, $this->y + 14, 'No data for this report.', 9, false, '0.4 g');
        }
    }

    public function output(): string {
        if ($this->cur !== '') { $this->pages[] = $this->cur; $this->cur = ''; }
        if (!$this->pages) $this->pages[] = '';
        $total = count($this->pages);
        $stamp = 'Generated ' . date('M d, Y h:i A');
        foreach ($this->pages as $i => &$content) {
            $f = sprintf("BT 0.4 g /F1 8 Tf %.2F %.2F Td (%s) Tj ET\n", $this->margin, 22.0, self::esc($stamp));
            $label = 'Page ' . ($i + 1) . ' of ' . $total;
            $f .= sprintf("BT 0.4 g /F1 8 Tf %.2F %.2F Td (%s) Tj ET\n", $this->w - $this->margin - $this->tw($label, 8), 22.0, self::esc($label));
            $content .= $f;
        }
        unset($content);

        $objs = [];
        $objs[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $kids = [];
        $first = 5;
        for ($i = 0; $i < $total; $i++) $kids[] = ($first + $i * 2) . ' 0 R';
        $objs[2] = '<< /Type /Pages /Kids [' . implode(' ', $kids) . '] /Count ' . $total . ' >>';
        $objs[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
        $objs[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';
        foreach ($this->pages as $i => $content) {
            $pn = $first + $i * 2;
            $objs[$pn] = sprintf('<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %.2F %.2F] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents %d 0 R >>',
                $this->w, $this->h, $pn + 1);
            $objs[$pn + 1] = '<< /Length ' . strlen($content) . " >>\nstream\n" . $content . "endstream";
        }

        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [];
        ksort($objs);
        foreach ($objs as $num => $body) {
            $offsets[$num] = strlen($pdf);
            $pdf .= $num . " 0 obj\n" . $body . "\nendobj\n";
        }
        $xref = strlen($pdf);
        $max = max(array_keys($objs));
        $pdf .= "xref\n0 " . ($max + 1) . "\n0000000000 65535 f \n";
        for ($i = 1; $i <= $max; $i++) $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
        $pdf .= "trailer\n<< /Size " . ($max + 1) . " /Root 1 0 R >>\nstartxref\n" . $xref . "\n%%EOF";
        return $pdf;
    }
}
