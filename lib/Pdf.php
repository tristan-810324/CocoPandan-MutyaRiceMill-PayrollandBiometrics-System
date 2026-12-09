<?php
declare(strict_types=1);

/**
 * Minimal PDF writer (no external library): A4 pages, Helvetica and
 * Helvetica-Bold, text, lines and filled boxes. Coordinates are in points
 * measured from the TOP-left corner of the page.
 *
 * Text is converted to Windows-1252 (the encoding of the standard PDF
 * fonts), so the peso sign is written as "PHP".
 */
final class Pdf
{
    private const HELVETICA = [
        32 => 278, 278, 355, 556, 556, 889, 667, 191, 333, 333, 389, 584, 278, 333, 278, 278,
        556, 556, 556, 556, 556, 556, 556, 556, 556, 556, 278, 278, 584, 584, 584, 556,
        1015, 667, 667, 722, 722, 667, 611, 778, 722, 278, 500, 667, 556, 833, 722, 778,
        667, 778, 722, 667, 611, 722, 667, 944, 667, 667, 611, 278, 278, 278, 469, 556,
        333, 556, 556, 500, 556, 556, 278, 556, 556, 222, 222, 500, 222, 833, 556, 556,
        556, 556, 333, 500, 278, 556, 500, 722, 500, 500, 500, 334, 260, 334, 584,
    ];
    private const HELVETICA_BOLD = [
        32 => 278, 333, 474, 556, 556, 889, 722, 238, 333, 333, 389, 584, 278, 333, 278, 278,
        556, 556, 556, 556, 556, 556, 556, 556, 556, 556, 333, 333, 584, 584, 584, 611,
        975, 722, 722, 722, 722, 667, 611, 778, 722, 278, 556, 722, 611, 833, 722, 778,
        667, 778, 722, 667, 611, 722, 667, 944, 667, 667, 611, 333, 278, 333, 584, 556,
        333, 556, 611, 556, 611, 556, 333, 611, 611, 278, 278, 556, 278, 889, 611, 611,
        611, 611, 389, 556, 333, 611, 556, 778, 556, 556, 500, 389, 280, 389, 584,
    ];
    private const SPECIAL = [149 => 350, 150 => 556, 151 => 1000, 160 => 278, 183 => 278];

    private array $pages = [];
    private int $current = -1;
    private float $w;
    private float $h;
    private bool $bold = false;
    private float $size = 10.0;
    private string $title;

    public function __construct(string $title = 'Document', bool $landscape = false)
    {
        $this->title = $title;
        $this->w = $landscape ? 841.89 : 595.28;
        $this->h = $landscape ? 595.28 : 841.89;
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
        $this->current = count($this->pages) - 1;
    }

    public function pageCount(): int
    {
        return count($this->pages);
    }

    public function font(bool $bold, float $size): void
    {
        $this->bold = $bold;
        $this->size = $size;
    }

    private function out(string $s): void
    {
        if ($this->current < 0) {
            $this->addPage();
        }
        $this->pages[$this->current] .= $s . "\n";
    }

    private static function enc(string $text): string
    {
        $text = str_replace(['₱', "\t", "\r", "\n"], ['PHP ', ' ', ' ', ' '], $text);
        $converted = @iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $text);
        if ($converted === false) {
            $converted = mb_convert_encoding($text, 'Windows-1252', 'UTF-8');
        }
        return $converted;
    }

    private static function esc(string $raw): string
    {
        return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $raw);
    }

    private static function num(float $v): string
    {
        return rtrim(rtrim(number_format($v, 3, '.', ''), '0'), '.') ?: '0';
    }

    /** Width of a text in points with the current font. */
    public function textWidth(string $text, ?bool $bold = null, ?float $size = null): float
    {
        $table = ($bold ?? $this->bold) ? self::HELVETICA_BOLD : self::HELVETICA;
        $raw = self::enc($text);
        $units = 0;
        $len = strlen($raw);
        for ($i = 0; $i < $len; $i++) {
            $code = ord($raw[$i]);
            $units += $table[$code] ?? (self::SPECIAL[$code] ?? 556);
        }
        return $units * ($size ?? $this->size) / 1000;
    }

    /** Shortens a text with "..." to fit a width. */
    public function fit(string $text, float $width): string
    {
        if ($this->textWidth($text) <= $width) {
            return $text;
        }
        while ($text !== '' && $this->textWidth($text . '...') > $width) {
            $text = mb_substr($text, 0, -1);
        }
        return $text . '...';
    }

    /** Splits a text into lines that fit a width. */
    public function wrap(string $text, float $width): array
    {
        $lines = [];
        foreach (preg_split('/\R/', $text) ?: [''] as $paragraph) {
            $line = '';
            foreach (preg_split('/\s+/', trim($paragraph)) ?: [] as $word) {
                $try = $line === '' ? $word : $line . ' ' . $word;
                if ($line !== '' && $this->textWidth($try) > $width) {
                    $lines[] = $line;
                    $line = $word;
                } else {
                    $line = $try;
                }
            }
            $lines[] = $line;
        }
        return $lines;
    }

    /**
     * Writes text. $y is the baseline measured from the top.
     * $align L, R or C inside a box of $boxWidth starting at $x.
     */
    public function text(float $x, float $y, string $text, string $align = 'L', float $boxWidth = 0, array $rgb = [15, 23, 42]): void
    {
        if ($text === '') {
            return;
        }
        if ($align === 'R') {
            $x = $x + $boxWidth - $this->textWidth($text);
        } elseif ($align === 'C') {
            $x = $x + ($boxWidth - $this->textWidth($text)) / 2;
        }
        $font = $this->bold ? 'F2' : 'F1';
        $this->out(sprintf(
            'BT /%s %s Tf %s %s %s rg %s %s Td (%s) Tj ET',
            $font,
            self::num($this->size),
            self::num($rgb[0] / 255),
            self::num($rgb[1] / 255),
            self::num($rgb[2] / 255),
            self::num($x),
            self::num($this->h - $y),
            self::esc(self::enc($text))
        ));
    }

    public function line(float $x1, float $y1, float $x2, float $y2, float $width = 0.5, array $rgb = [203, 213, 225]): void
    {
        $this->out(sprintf(
            'q %s %s %s RG %s w %s %s m %s %s l S Q',
            self::num($rgb[0] / 255),
            self::num($rgb[1] / 255),
            self::num($rgb[2] / 255),
            self::num($width),
            self::num($x1),
            self::num($this->h - $y1),
            self::num($x2),
            self::num($this->h - $y2)
        ));
    }

    /** Filled (and optionally outlined) box; $y is the top edge. */
    public function rect(float $x, float $y, float $w, float $h, ?array $fill, ?array $stroke = null, float $lineWidth = 0.5): void
    {
        $ops = 'q ';
        if ($fill !== null) {
            $ops .= sprintf('%s %s %s rg ', self::num($fill[0] / 255), self::num($fill[1] / 255), self::num($fill[2] / 255));
        }
        if ($stroke !== null) {
            $ops .= sprintf('%s %s %s RG %s w ', self::num($stroke[0] / 255), self::num($stroke[1] / 255), self::num($stroke[2] / 255), self::num($lineWidth));
        }
        $ops .= sprintf('%s %s %s %s re ', self::num($x), self::num($this->h - $y - $h), self::num($w), self::num($h));
        $ops .= ($fill !== null && $stroke !== null) ? 'B Q' : ($fill !== null ? 'f Q' : 'S Q');
        $this->out($ops);
    }

    /** The PDF file as a string. */
    public function output(): string
    {
        if (!$this->pages) {
            $this->addPage();
        }
        $objects = [];
        $objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $objects[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
        $objects[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';
        $next = 5;
        $kids = [];
        $streams = [];
        foreach ($this->pages as $content) {
            $pageId = $next++;
            $contentId = $next++;
            $kids[] = $pageId . ' 0 R';
            $objects[$pageId] = sprintf(
                '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %s %s] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents %d 0 R >>',
                self::num($this->w),
                self::num($this->h),
                $contentId
            );
            $data = gzcompress($content, 6);
            $streams[$contentId] = $data;
            $objects[$contentId] = '<< /Length ' . strlen($data) . ' /Filter /FlateDecode >>';
        }
        $objects[2] = '<< /Type /Pages /Kids [' . implode(' ', $kids) . '] /Count ' . count($kids) . ' >>';
        $infoId = $next;
        $objects[$infoId] = '<< /Title (' . self::esc(self::enc($this->title)) . ') /Producer (Mutya Rice Mill portal) /CreationDate (D:' . date('YmdHis') . ') >>';
        ksort($objects);

        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [];
        foreach ($objects as $id => $dict) {
            $offsets[$id] = strlen($pdf);
            $pdf .= $id . " 0 obj\n" . $dict . "\n";
            if (isset($streams[$id])) {
                $pdf .= "stream\n" . $streams[$id] . "\nendstream\n";
            }
            $pdf .= "endobj\n";
        }
        $xref = strlen($pdf);
        $size = max(array_keys($objects)) + 1;
        $pdf .= "xref\n0 " . $size . "\n0000000000 65535 f \n";
        for ($i = 1; $i < $size; $i++) {
            $pdf .= isset($offsets[$i]) ? sprintf("%010d 00000 n \n", $offsets[$i]) : "0000000000 65535 f \n";
        }
        $pdf .= "trailer\n<< /Size " . $size . ' /Root 1 0 R /Info ' . $infoId . " 0 R >>\nstartxref\n" . $xref . "\n%%EOF\n";
        return $pdf;
    }

    /** Sends the PDF to the browser. */
    public function send(string $filename, bool $inline = true): void
    {
        $data = $this->output();
        $safe = preg_replace('/[^A-Za-z0-9._-]+/', '-', $filename) ?: 'document.pdf';
        header('Content-Type: application/pdf');
        header('Content-Length: ' . strlen($data));
        header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . $safe . '"');
        header('Cache-Control: private, no-store');
        echo $data;
        exit;
    }

    // -----------------------------------------------------------------
    // Simple table report (used by report exports)
    // -----------------------------------------------------------------

    /**
     * Writes a titled table over as many pages as needed.
     * $columns: [['label' => ..., 'width' => points, 'align' => L|R]]
     */
    public static function table(string $title, string $subtitle, array $columns, array $rows, array $totals = [], bool $landscape = true): self
    {
        $pdf = new self($title, $landscape);
        $margin = 36.0;
        $usable = $pdf->width() - 2 * $margin;
        $sum = array_sum(array_map(static fn ($c) => (float) ($c['width'] ?? 1), $columns)) ?: 1;
        foreach ($columns as $i => $c) {
            $columns[$i]['w'] = $usable * (float) ($c['width'] ?? 1) / $sum;
        }
        $company = Settings::get('company_name', 'Mutya Rice Mill');
        $y = 0.0;
        $page = 0;
        $header = static function () use ($pdf, $margin, $columns, $title, $subtitle, $company, &$y, &$page): void {
            $pdf->addPage();
            $page++;
            $pdf->rect(0, 0, $pdf->width(), 6, [6, 95, 70]);
            $pdf->font(true, 15);
            $pdf->text($margin, 40, $title);
            $pdf->font(false, 9);
            $pdf->text($margin, 56, $company . ($subtitle !== '' ? '  ·  ' . $subtitle : ''), 'L', 0, [100, 116, 139]);
            $pdf->text($margin, 56, t('pdf.page', ['n' => $page]), 'R', $pdf->width() - 2 * $margin, [100, 116, 139]);
            $y = 72;
            $pdf->rect($margin, $y, $pdf->width() - 2 * $margin, 20, [241, 245, 249]);
            $pdf->font(true, 8);
            $x = $margin;
            foreach ($columns as $c) {
                $pdf->text($x + 4, $y + 13.5, $pdf->fit(strtoupper((string) $c['label']), $c['w'] - 8), $c['align'] ?? 'L', $c['w'] - 8, [71, 85, 105]);
                $x += $c['w'];
            }
            $y += 20;
            $pdf->font(false, 8.5);
        };
        $header();
        $limit = $pdf->height() - 50;
        foreach ($rows as $index => $row) {
            if ($y + 16 > $limit) {
                $header();
            }
            if ($index % 2 === 1) {
                $pdf->rect($margin, $y, $pdf->width() - 2 * $margin, 16, [248, 250, 252]);
            }
            $x = $margin;
            foreach ($columns as $i => $c) {
                $value = (string) ($row[$i] ?? '');
                $pdf->text($x + 4, $y + 11, $pdf->fit($value, $c['w'] - 8), $c['align'] ?? 'L', $c['w'] - 8);
                $x += $c['w'];
            }
            $y += 16;
        }
        if (!$rows) {
            $pdf->font(false, 9);
            $pdf->text($margin + 4, $y + 16, '—', 'L', 0, [100, 116, 139]);
            $y += 20;
        }
        if ($totals) {
            if ($y + 20 > $limit) {
                $header();
            }
            $pdf->line($margin, $y + 1, $pdf->width() - $margin, $y + 1, 1, [15, 23, 42]);
            $pdf->font(true, 8.5);
            $x = $margin;
            foreach ($columns as $i => $c) {
                $pdf->text($x + 4, $y + 13, $pdf->fit((string) ($totals[$i] ?? ''), $c['w'] - 8), $c['align'] ?? 'L', $c['w'] - 8);
                $x += $c['w'];
            }
            $y += 18;
        }
        $pdf->font(false, 7.5);
        $pdf->text($margin, $pdf->height() - 24, t('pdf.generated', ['date' => date('M j, Y g:i A')]), 'L', 0, [148, 163, 184]);
        return $pdf;
    }
}
