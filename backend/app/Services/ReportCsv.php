<?php

namespace App\Services;

final class ReportCsv
{
    public const LIMIT = 5000;

    public function write($output, array $columns, iterable $rows): void
    {
        // UTF-8 BOM for Excel on Windows. Use RFC-style doubled quotes.
        fwrite($output, "\xEF\xBB\xBF");
        fputcsv($output, $columns, ',', '"', '', "\r\n");
        foreach ($rows as $row) {
            $cells = [];
            foreach ($columns as $column) {
                $value = (string) ($row->{$column} ?? '');
                // Keep every record on one line and neutralize spreadsheet formulas.
                $value = preg_replace('/[\x00-\x1f\x7f]+/', ' ', $value);
                if (preg_match('/^[\p{Z}\p{C}]*[=+@\-＝＋＠－]/u', $value)) {
                    $value = "'".$value;
                }
                $cells[] = $value;
            }
            fputcsv($output, $cells, ',', '"', '', "\r\n");
        }
    }
}
