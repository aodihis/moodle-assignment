<?php

declare(strict_types=1);

namespace App\Modules\Import;

/** Writes classified rows for the command line or `rejects.csv`, one at a time. */
final readonly class Report
{
    /**
     * Nothing is written before the first row arrives, so a failed import leaves no partial report.
     *
     * @param iterable<array{line: int, action: string, reason: string}> $rows
     * @param resource                                                  $out
     */
    public function json(iterable $rows, mixed $out): void
    {
        $separator = '{"rows":[';

        foreach ($rows as $row) {
            fwrite($out, $separator . json_encode($row, JSON_THROW_ON_ERROR));
            $separator = ',';
        }

        fwrite($out, ($separator === ',' ? '' : $separator) . "]}\n");
    }

    /**
     * Lists the rows that are not imported, then counts every action and reason.
     *
     * @param iterable<array{line: int, action: string, reason: string}> $rows
     * @param resource                                                  $out
     * @param string                                                    $closing what became of the rows
     */
    public function text(iterable $rows, mixed $out, string $closing): void
    {
        $counts = [];

        foreach ($rows as ['line' => $line, 'action' => $action, 'reason' => $reason]) {
            if ($action === 'skip' || $action === 'conflict') {
                fwrite($out, "Line {$line}: {$action} {$reason}\n");
            }

            $outcome = "{$action} {$reason}";
            $counts[$outcome] = ($counts[$outcome] ?? 0) + 1;
        }

        ksort($counts);

        foreach ($counts as $outcome => $count) {
            fwrite($out, "{$outcome}: {$count}\n");
        }

        $total = array_sum($counts);
        fwrite($out, "Rows: {$total}. {$closing}\n");
    }

    /**
     * Writes the line and reason first, so that they line up on a row with too many or too few cells.
     *
     * @param list<string>                                                    $header
     * @param iterable<array{line: int, reason: string, cells: list<string>}> $rows
     * @param resource                                                        $out
     */
    public function rejects(array $header, iterable $rows, mixed $out): void
    {
        fputcsv($out, ['line', 'reason', ...array_map($this->inert(...), $header)], escape: '');

        foreach ($rows as ['line' => $line, 'reason' => $reason, 'cells' => $cells]) {
            fputcsv($out, [$line, $reason, ...array_map($this->inert(...), $cells)], escape: '');
        }
    }

    /** Stops a spreadsheet from running a value as a formula. */
    private function inert(string $value): string
    {
        return preg_match('/^[=+\-@\t\r]/', $value) === 1 ? "'{$value}" : $value;
    }
}
