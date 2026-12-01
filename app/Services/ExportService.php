<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Services\PdfDocument;

final class ExportService
{
    /** @param array<int,array<string,mixed>> $rows */
    public function csv(array $headers, array $rows, string $filename): array
    {
        $handle = fopen('php://temp', 'r+');
        if ($handle === false) {
            return ['filename' => $filename, 'content' => ''];
        }
        fwrite($handle, "\xEF\xBB\xBF"); // Excel-friendly UTF-8 BOM
        fputcsv($handle, $headers);
        foreach ($rows as $row) {
            $line = [];
            foreach ($headers as $header) {
                $value = $row[$header] ?? '';
                $line[] = is_scalar($value) ? (string) $value : json_encode($value);
            }
            fputcsv($handle, $line);
        }
        rewind($handle);
        $content = (string) stream_get_contents($handle);
        fclose($handle);
        return ['filename' => $filename, 'content' => $content];
    }

    /**
     * @param array<int,array<string,mixed>> $transactions
     * @param array<string,mixed> $user
     */
    public function statement(array $user, array $transactions, array $totals, string $from, string $to): array
    {
        $currency = (string) Config::get('app.currency', 'USD');
        $rows = [
            ['text' => 'Account holder: ' . ($user['name'] ?? ''), 'size' => 10],
            ['text' => 'Email: ' . ($user['email'] ?? ''), 'size' => 10],
            ['text' => 'Period: ' . $from . ' to ' . $to, 'size' => 10, 'gap' => 10],
            ['text' => str_repeat('-', 96), 'size' => 9, 'color' => '0.7 0.7 0.75', 'gap' => 2],
        ];

        foreach ($transactions as $transaction) {
            $amount = ((int) $transaction['amount_minor']) / 100;
            $rows[] = [
                'text' => sprintf(
                    '%-16s  %-34s  %14s %s',
                    substr((string) $transaction['created_at'], 0, 16),
                    substr((string) $transaction['description'], 0, 34),
                    number_format($amount, 2),
                    $currency
                ),
                'size' => 9,
                'gap' => 1,
            ];
            $rows[] = [
                'text' => '    Ref: ' . $transaction['reference'] . '  •  ' . strtoupper((string) $transaction['type']),
                'size' => 8,
                'color' => '0.55 0.58 0.65',
                'gap' => 2,
            ];
        }

        $rows[] = ['text' => str_repeat('-', 96), 'size' => 9, 'color' => '0.7 0.7 0.75', 'gap' => 8];
        $rows[] = ['text' => 'Opening balance: ' . number_format(((int) $totals['opening_minor']) / 100, 2) . ' ' . $currency, 'size' => 10];
        $rows[] = ['text' => 'Total credits: ' . number_format(((int) $totals['credits_minor']) / 100, 2) . ' ' . $currency, 'size' => 10];
        $rows[] = ['text' => 'Total debits: ' . number_format(((int) $totals['debits_minor']) / 100, 2) . ' ' . $currency, 'size' => 10];
        $rows[] = ['text' => 'Closing balance: ' . number_format(((int) $totals['closing_minor']) / 100, 2) . ' ' . $currency, 'size' => 11, 'bold' => true, 'gap' => 10];
        $rows[] = ['text' => (string) (settings('statement_footer', 'Veltron Digital — internal wallet statement.') ?? ''), 'size' => 8, 'color' => '0.55 0.58 0.65'];

        $pdf = new PdfDocument();
        return [
            'filename' => 'veltron-statement-' . preg_replace('/[^0-9]/', '', $from) . '-' . preg_replace('/[^0-9]/', '', $to) . '.pdf',
            'content' => $pdf->render('Wallet statement', $rows, 'Veltron Digital — ' . $user['email']),
        ];
    }

    /**
     * @param array<int,array<string,mixed>> $rows
     */
    public function report(string $title, array $rows, array $summary): array
    {
        $lines = [];
        foreach ($summary as $label => $value) {
            $lines[] = ['text' => $label . ': ' . $value, 'size' => 10];
        }
        $lines[] = ['text' => str_repeat('-', 96), 'size' => 9, 'color' => '0.7 0.7 0.75', 'gap' => 8];
        foreach ($rows as $row) {
            $lines[] = ['text' => (string) ($row['text'] ?? ''), 'size' => 9, 'gap' => 2];
        }
        $pdf = new PdfDocument();
        return [
            'filename' => 'veltron-' . strtolower(preg_replace('/[^a-zA-Z0-9]+/', '-', $title) ?? 'report') . '.pdf',
            'content' => $pdf->render($title, $lines, 'Veltron Digital'),
        ];
    }
}
