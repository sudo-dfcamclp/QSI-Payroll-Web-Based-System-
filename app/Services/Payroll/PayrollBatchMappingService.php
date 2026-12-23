<?php

namespace App\Services\Payroll;

use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Throwable;

class PayrollBatchMappingService
{
    public function __construct(private PayrollBatchImportService $batch) {}

    public function load(string $path): Spreadsheet
    {
        try {
            $reader = IOFactory::createReaderForFile($path);
            $reader->setReadDataOnly(true);

            return $reader->load($path);
        } catch (Throwable $e) {
            $this->fail('Hindi mabasa ang file.');
        }
    }

    /** Headers at sample values para sa mapping dialog. */
    public function inspect(Spreadsheet $book, ?string $sheetName, ?int $headerRow): array
    {
        $sheet = ($sheetName ? $book->getSheetByName($sheetName) : null) ?? $book->getSheet(0);
        $last = $sheet->getHighestDataColumn();
        $read = fn (int $r) => $sheet->rangeToArray("A{$r}:{$last}{$r}", null, true, false)[0];

        if (!$headerRow) {
            // Hula: ang row (sa unang 15) na may pinakamaraming text.
            $best = 0;
            $headerRow = 1;
            for ($r = 1; $r <= min(15, $sheet->getHighestDataRow()); $r++) {
                $count = count(array_filter($read($r), fn ($v) => is_string($v) && trim($v) !== '' && !is_numeric($v)));
                if ($count > $best) {
                    [$best, $headerRow] = [$count, $r];
                }
            }
        }

        $samples = [];
        for ($r = $headerRow + 1; $r <= min($headerRow + 3, $sheet->getHighestDataRow()); $r++) {
            $samples[] = $read($r);
        }

        $columns = [];
        foreach ($read($headerRow) as $i => $header) {
            $label = trim((string) $header);
            $columns[] = [
                'index' => $i,
                'label' => $label !== '' ? $label : 'Column ' . Coordinate::stringFromColumnIndex($i + 1),
                'sample' => implode(', ', array_filter(array_map(fn ($s) => (string) ($s[$i] ?? ''), $samples), 'strlen')),
            ];
        }

        return [
            'sheets' => $book->getSheetNames(),
            'sheet' => $sheet->getTitle(),
            'header_row' => $headerRow,
            'columns' => $columns,
            'fields' => $this->batch->columns(),
        ];
    }

    /** @param array $map [['index' => 0, 'field' => 'tardy_hrs', 'unit' => 'minutes'], ...] */
    public function parse(Spreadsheet $book, string $sheetName, int $headerRow, array $map, int $clientId, int $periodId): array
    {
        $sheet = $book->getSheetByName($sheetName) ?? $this->fail('Walang ganoong sheet.');
        $fields = array_column($map, 'field');

        if (!in_array('employee_num', $fields, true)) {
            $this->fail('I-map ang Employee Number.');
        }
        if (count($fields) !== count(array_unique($fields))) {
            $this->fail('May field na na-map nang dalawang beses.');
        }

        $employees = collect($this->batch->employees($clientId, $periodId))
            ->filter(fn ($e) => $e['employee_num'] !== '')
            ->groupBy(fn ($e) => strtoupper($e['employee_num']));

        $last = $sheet->getHighestDataColumn();
        $rows = [];
        $seen = [];

        for ($r = $headerRow + 1; $r <= $sheet->getHighestDataRow(); $r++) {
            $cells = $sheet->rangeToArray("A{$r}:{$last}{$r}", null, true, false)[0];
            $number = '';
            $inputs = [];
            $errors = [];
            $expected = null;

            foreach ($map as $m) {
                $field = (string) ($m['field'] ?? '');
                $raw = trim((string) ($cells[(int) ($m['index'] ?? -1)] ?? ''));

                if ($field === 'employee_num') {
                    $number = $raw;
                    continue;
                }
                if ($raw === '' || $raw === '-') {
                    continue;
                }

                $value = str_replace([',', '₱', ' '], '', $raw);

                if ($field === 'expected_gross') {
                    $expected = is_numeric($value) ? (float) $value : null;
                    continue;
                }
                if (!isset(PayrollBatchImportService::COLUMNS[$field])) {
                    continue;
                }

                [$label, $type] = PayrollBatchImportService::COLUMNS[$field];

                if ($type === 'switch') {
                    $flag = strtoupper($value);
                    if (in_array($flag, ['Y', 'N'], true)) {
                        $inputs[$field] = $flag === 'Y';
                    } else {
                        $errors[] = "{$label}: Y o N lang.";
                    }
                } elseif (!is_numeric($value) || ($type === 'number' && $value < 0)) {
                    $errors[] = "{$label}: maling value \"{$raw}\".";
                } else {
                    $inputs[$field] = match ($m['unit'] ?? '') {
                        'minutes' => round($value / 60, 4),
                        'days' => $value * 8,
                        default => (float) $value,
                    };
                }
            }

            if ($number === '') {
                continue; // blank o total row
            }

            $key = strtoupper($number);
            $matches = $employees->get($key);
            $employee = $matches && $matches->count() === 1 ? $matches->first() : null;

            if (!$employee) {
                $errors[] = "Row {$r}: " . ($matches ? 'doble ang Employee No. sa system.' : 'walang kapareho na Employee No.');
            }
            if (isset($seen[$key])) {
                $rows[$seen[$key]]['errors'][] = "Row {$r}: doble ang employee sa file.";
                continue;
            }
            $seen[$key] = count($rows);

            $rows[] = [
                'emp_id' => $employee['emp_id'] ?? 0,
                'employee_num' => $number,
                'name' => $employee['name'] ?? '(hindi nakita)',
                'done' => $employee['done'] ?? false,
                'inputs' => $inputs,
                'expected' => $expected,
                'errors' => $errors,
            ];
        }

        return $rows ?: $this->fail('Walang nabasang employee. I-check ang header row.');
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['file' => $message]);
    }
}