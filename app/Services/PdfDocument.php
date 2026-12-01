<?php
declare(strict_types=1);

namespace App\Services;

/**
 * Small dependency-free PDF writer for statements and reports (A4 portrait).
 * Enough for tabular financial statements without a Composer package.
 */
final class PdfDocument
{
    private const PAGE_WIDTH = 595;
    private const PAGE_HEIGHT = 842;
    private const MARGIN = 46;

    /**
     * @param array<int,array{text:string,bold?:bool,size?:int,color?:string,gap?:int}> $rows
     */
    public function render(string $title, array $rows, string $footer = ''): string
    {
        $pages = [];
        $lines = [];
        $y = self::PAGE_HEIGHT - self::MARGIN;

        $lines[] = ['text' => $title, 'bold' => true, 'size' => 17, 'y' => $y];
        $y -= 26;

        foreach ($rows as $row) {
            $text = (string) ($row['text'] ?? '');
            $size = (int) ($row['size'] ?? 10);
            $bold = (bool) ($row['bold'] ?? false);
            $gap = (int) ($row['gap'] ?? 4);
            $wrapped = $this->wrap($text, $size, $bold);

            foreach ($wrapped as $index => $line) {
                if ($y < self::MARGIN + 40) {
                    $pages[] = $lines;
                    $lines = [];
                    $y = self::PAGE_HEIGHT - self::MARGIN;
                }
                $lines[] = [
                    'text' => $line,
                    'bold' => $bold,
                    'size' => $size,
                    'y' => $y,
                    'color' => $row['color'] ?? '0.1 0.1 0.15',
                ];
                $y -= (int) round($size * 1.45);
                if ($index < count($wrapped) - 1) {
                    $y -= 1;
                }
            }
            $y -= $gap;
        }
        $pages[] = $lines;

        return $this->build($pages, $footer);
    }

    /** @return array<int,string> */
    private function wrap(string $text, int $size, bool $bold): array
    {
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $maxChars = (int) floor((self::PAGE_WIDTH - self::MARGIN * 2) / ($size * 0.5));
        $maxChars = max(40, min(120, $maxChars));
        $output = [];
        foreach (explode("\n", $text) as $paragraph) {
            if ($paragraph === '') {
                $output[] = '';
                continue;
            }
            $current = '';
            foreach (explode(' ', $paragraph) as $word) {
                if ($current === '') {
                    $current = $word;
                } elseif (strlen($current . ' ' . $word) <= $maxChars) {
                    $current .= ' ' . $word;
                } else {
                    $output[] = $current;
                    $current = $word;
                }
            }
            if ($current !== '') {
                $output[] = $current;
            }
        }
        return $output === [] ? [''] : $output;
    }

    /** @param array<int,array<int,array<string,mixed>>> $pages */
    private function build(array $pages, string $footer): string
    {
        $objects = [];
        $pageCount = count($pages);
        $fontRegular = 3;
        $fontBold = 4;

        // 1: catalog, 2: pages, 3: regular font, 4: bold font, then page/content pairs.
        $pageObjectIds = [];
        $contentObjectIds = [];
        $nextId = 5;
        foreach ($pages as $index => $lines) {
            $pageObjectIds[$index] = $nextId++;
            $contentObjectIds[$index] = $nextId++;
        }

        $objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $kids = implode(' ', array_map(static fn (int $id): string => $id . ' 0 R', $pageObjectIds));
        $objects[2] = '<< /Type /Pages /Kids [' . $kids . '] /Count ' . $pageCount . ' >>';
        $objects[$fontRegular] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
        $objects[$fontBold] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';

        foreach ($pages as $index => $lines) {
            $stream = "BT\n";
            foreach ($lines as $line) {
                $text = $this->escape((string) $line['text']);
                $font = !empty($line['bold']) ? '/F2' : '/F1';
                $size = (int) ($line['size'] ?? 10);
                $y = (float) ($line['y'] ?? 0);
                $color = (string) ($line['color'] ?? '0.1 0.1 0.15');
                $stream .= sprintf(
                    "%s %s Tf\n%s rg\n1 0 0 1 %d %.2f Tm\n(%s) Tj\n",
                    $font,
                    $size,
                    $color,
                    self::MARGIN,
                    $y,
                    $text
                );
            }
            if ($footer !== '') {
                $stream .= sprintf(
                    "/F1 8 Tf\n0.6 0.62 0.7 rg\n1 0 0 1 %d 24 Tm\n(%s) Tj\n",
                    self::MARGIN,
                    $this->escape($footer . '  •  Page ' . ($index + 1) . ' of ' . $pageCount)
                );
            }
            $stream .= "ET\n";

            $pageId = $pageObjectIds[$index];
            $contentId = $contentObjectIds[$index];
            $objects[$pageId] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 ' . self::PAGE_WIDTH . ' ' . self::PAGE_HEIGHT . '] '
                . '/Resources << /Font << /F1 ' . $fontRegular . ' 0 R /F2 ' . $fontBold . ' 0 R >> >> '
                . '/Contents ' . $contentId . ' 0 R >>';
            $objects[$contentId] = '<< /Length ' . strlen($stream) . " >>\nstream\n" . $stream . 'endstream';
        }

        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [];
        foreach ($objects as $id => $body) {
            $offsets[$id] = strlen($pdf);
            $pdf .= $id . " 0 obj\n" . $body . "\nendobj\n";
        }
        $xrefOffset = strlen($pdf);
        $maxId = max(array_keys($objects));
        $pdf .= "xref\n0 " . ($maxId + 1) . "\n0000000000 65535 f \n";
        for ($id = 1; $id <= $maxId; $id++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$id] ?? 0);
        }
        $pdf .= "trailer\n<< /Size " . ($maxId + 1) . " /Root 1 0 R >>\nstartxref\n" . $xrefOffset . "\n%%EOF";
        return $pdf;
    }

    private function escape(string $text): string
    {
        $converted = @iconv('UTF-8', 'Windows-1252//TRANSLIT', $text);
        $text = $converted === false ? $text : $converted;
        return str_replace(['\\', '(', ')', "\r", "\n"], ['\\\\', '\\(', '\\)', '', ' '], $text);
    }
}
