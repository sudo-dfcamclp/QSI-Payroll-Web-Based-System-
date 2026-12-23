<?php

namespace App\Services\Payroll;

use App\Models\ClientMaster;
use App\Models\EmployeePayroll;
use App\Models\PayrollPeriod;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Protection;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Throwable;

class PayrollBatchImportService
{
    private const HEADER_ROW = 5;

    /** key => [label, type]. Isang lugar lang ang babaguhin kapag may bagong field. */
    public const COLUMNS = [
        'days_present' => ['Days Present', 'number'], 'hours_worked' => ['Hours Worked', 'number'],
        'days_absent' => ['Days Absent', 'number'], 'tardy_hrs' => ['Late Hours', 'number'],
        'ot_hrs' => ['Regular OT', 'number'], 'excess_ot_hrs' => ['Excess OT', 'number'],
        'ot_no_prem_hrs' => ['OT No Premium', 'number'], 'rest_day_ot_hrs' => ['Rest Day OT', 'number'],
        'sunday_ot' => ['Sunday OT', 'number'], 'sp_hol_hrs' => ['Special Hol', 'number'],
        'sp_hol_ot_hrs' => ['Special Hol OT', 'number'], 'excess_sun_sp_ot_hrs' => ['Excess Sun Special OT', 'number'],
        'leg_hol_hrs' => ['Legal Hol', 'number'], 'leg_hol_ot_hrs' => ['Legal Hol OT', 'number'],
        'excess_leg_hol_ot_hrs' => ['Excess Legal Hol OT', 'number'], 'excess_sun_leg_ot_hrs' => ['Excess Sun Legal OT', 'number'],
        'night_diff_ot' => ['Night Diff', 'number'], 'nd_ot_hrs' => ['ND OT', 'number'],
        'rest_day_nd_hrs' => ['Rest Day ND', 'number'], 'rest_day_nd_ot_hrs' => ['Rest Day ND OT', 'number'],
        'sp_hol_nd_hrs' => ['Special Hol ND', 'number'], 'sp_hol_nd_ot_hrs' => ['Special Hol ND OT', 'number'],
        'sp_hol_rest_day_nd_hrs' => ['Special Hol Rest Day ND', 'number'], 'leg_hol_nd_hrs' => ['Legal Hol ND', 'number'],
        'leg_hol_rest_day_nd_hrs' => ['Legal Hol Rest Day ND', 'number'],
        'allowance' => ['Allowance', 'number'], 'load_allow' => ['Load Allowance', 'number'],
        'meal_allow' => ['Meal Allowance', 'number'], 'transpo_allow' => ['Transpo Allowance', 'number'],
        'salary_adj' => ['Salary Adjustment', 'signed'], 'incentive_pay' => ['Incentive Pay', 'signed'],
        'sil_pay' => ['SIL Pay', 'number'], 'commission_pay' => ['Commission', 'number'],
        'thirteenth_month_pay' => ['13th Month', 'number'], 'deduct_cover_up' => ['Cover Up (Y/N)', 'switch'],
        'deduct_sss' => ['SSS Auto (Y/N)', 'switch'], 'sss_ee' => ['SSS EE', 'number'], 'sss_er' => ['SSS ER', 'number'],
        'deduct_pagibig' => ['Pag-IBIG Auto (Y/N)', 'switch'], 'pagibig_ee' => ['Pag-IBIG EE', 'number'], 'pagibig_er' => ['Pag-IBIG ER', 'number'],
        'deduct_philhealth' => ['PhilHealth Auto (Y/N)', 'switch'], 'philhealth_ee' => ['PhilHealth EE', 'number'], 'philhealth_er' => ['PhilHealth ER', 'number'],
        'deduct_tax' => ['Tax Auto (Y/N)', 'switch'], 'wtax' => ['Withholding Tax', 'number'],
        'over_under_pay' => ['Over/Under Pay', 'signed'],
    ];

    public function __construct(
        private CutoffEmployeeService $cutoffEmployees,
        private PayrollComputationService $computation,
        private PayrollSaveService $saver
    ) {}

    public function columns(): array
    {
        return collect(self::COLUMNS)->map(fn ($c, $key) => ['key' => $key, 'label' => $c[0]])->values()->all();
    }

    /** @return array{0: ClientMaster, 1: PayrollPeriod} */
    private function context(int $clientId, int $periodId): array
    {
        $client = ClientMaster::where('client_id', $clientId)->firstOrFail();
        // Strict sa client_id dahil ganito rin ang hanap ng PayrollComputationService.
        $period = PayrollPeriod::where('period_id', $periodId)->where('client_id', $clientId)->first();

        if (!$period) {
            $this->fail('Hindi puwede ang cutoff na ito sa batch (legacy o ibang client).');
        }

        return [$client, $period];
    }

    public function employees(int $clientId, int $periodId): array
    {
        [$client, $period] = $this->context($clientId, $periodId);
        $rows = collect();
        $page = 1;

        do {
            $result = $this->cutoffEmployees->classify($client, $period, ['page' => $page, 'per_page' => 100]);
            $rows = $rows->concat($result['pending'])->concat($result['done']);
        } while ($page++ < $result['pagination']['last_page']);

        return $rows
            ->filter(fn ($e) => $e->client_id !== null) // hindi kaya ng compute() ang legacy rows
            ->sortBy(fn ($e) => mb_strtolower("{$e->last_name}, {$e->first_name}"))
            ->map(fn ($e) => [
                'emp_id' => (int) $e->emp_id,
                'employee_num' => trim((string) $e->employee_num),
                'name' => trim("{$e->last_name}, {$e->first_name} {$e->middle_name}"),
                'done' => $e->payroll_status === 'done',
            ])->values()->all();
    }

    public function template(int $clientId, int $periodId, bool $includeDone): Spreadsheet
    {
        [$client, $period] = $this->context($clientId, $periodId);
        $employees = array_values(array_filter(
            $this->employees($clientId, $periodId),
            fn ($e) => $includeDone || !$e['done']
        ));

        if (!$employees) {
            $this->fail('Walang pending na employee sa cutoff na ito.');
        }

        $book = new Spreadsheet();
        $sheet = $book->getActiveSheet()->setTitle('Payroll');
        $sheet->setCellValue('A1', 'BATCH PAYROLL TEMPLATE');
        $sheet->setCellValueExplicit('A2', "Client: {$client->client_name} (ID {$client->client_id})", DataType::TYPE_STRING);
        $sheet->setCellValue('A3', 'Cutoff Period: ' . $period->start_date->format('M d, Y') . ' - ' . $period->end_date->format('M d, Y'));

        $headers = $this->headers();
        $sheet->fromArray($headers, null, 'A' . self::HEADER_ROW);

        $row = self::HEADER_ROW;
        foreach ($employees as $e) {
            $row++;
            $sheet->setCellValue("A{$row}", $e['emp_id']);
            $sheet->setCellValueExplicit("B{$row}", $e['employee_num'], DataType::TYPE_STRING);
            $sheet->setCellValueExplicit("C{$row}", $e['name'], DataType::TYPE_STRING);
        }

        $last = Coordinate::stringFromColumnIndex(count($headers));
        $sheet->getStyle('A1:A3')->getFont()->setBold(true);
        $sheet->getStyle('A' . self::HEADER_ROW . ":{$last}" . self::HEADER_ROW)->getFont()->setBold(true);
        for ($i = 1; $i <= count($headers); $i++) {
            $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($i))->setWidth($i === 3 ? 34 : 18);
        }
        $sheet->freezePane('D' . (self::HEADER_ROW + 1));
        $sheet->getStyle('D' . (self::HEADER_ROW + 1) . ":{$last}{$row}")
            ->getProtection()->setLocked(Protection::PROTECTION_UNPROTECTED);
        $sheet->getProtection()->setSheet(true);

        $other = $book->createSheet()->setTitle('Other Deductions');
        $other->fromArray(['Employee ID', 'Type', 'Amount']);
        foreach (['A' => 15, 'B' => 30, 'C' => 15] as $col => $width) {
            $other->getColumnDimension($col)->setWidth($width);
        }

        $meta = $book->createSheet()->setTitle('_meta');
        $meta->fromArray([$clientId, $periodId]);
        $meta->setSheetState(Worksheet::SHEETSTATE_VERYHIDDEN);
        $book->setActiveSheetIndex(0);

        return $book;
    }

    public function parse(string $path, int $clientId, int $periodId): array
    {
        try {
            $reader = IOFactory::createReaderForFile($path);
            $reader->setReadDataOnly(true);
            $book = $reader->load($path);
        } catch (Throwable $e) {
            $this->fail('Hindi mabasa ang file.');
        }

        $sheet = $book->getSheetByName('Payroll');
        $meta = $book->getSheetByName('_meta');

        if (!$sheet || !$meta) {
            $this->fail('Gamitin ang template na galing sa Download Template.');
        }
        if ((int) $meta->getCell('A1')->getValue() !== $clientId || (int) $meta->getCell('B1')->getValue() !== $periodId) {
            $this->fail('Para sa ibang client o cutoff ang file na ito.');
        }

        $headers = $this->headers();
        $last = Coordinate::stringFromColumnIndex(count($headers));
        $found = $sheet->rangeToArray('A' . self::HEADER_ROW . ":{$last}" . self::HEADER_ROW, null, false, false)[0];
        if ($found !== $headers) {
            $this->fail('Binago ang columns ng template. Mag-download ulit.');
        }

        $employees = collect($this->employees($clientId, $periodId))->keyBy('emp_id');
        $rows = [];
        $keys = array_keys(self::COLUMNS);

        for ($r = self::HEADER_ROW + 1; $r <= $sheet->getHighestDataRow(); $r++) {
            $cells = $sheet->rangeToArray("A{$r}:{$last}{$r}", null, true, false)[0];
            $id = (int) $cells[0];
            $values = array_combine($keys, array_slice($cells, 3));
            $blank = fn ($v) => in_array(trim((string) $v), ['', '-'], true);

            if (!$id && $blank($cells[1]) && collect($values)->every($blank)) {
                continue;
            }

            $employee = $employees->get($id);
            $errors = [];
            $inputs = [];

            if (!$employee) {
                $errors[] = "Row {$r}: walang eligible employee na may ID {$cells[0]}.";
            } elseif ($employee['employee_num'] !== trim((string) $cells[1])) {
                $errors[] = "Row {$r}: hindi tugma ang Employee ID at Employee No.";
            }
            if (isset($rows[$id])) {
                $rows[$id]['errors'][] = "Row {$r}: doble ang employee sa file.";
                continue;
            }

            foreach ($values as $key => $value) {
                if ($blank($value)) {
                    continue; // blank = default; huwag isama ang key
                }
                [$label, $type] = self::COLUMNS[$key];
                $text = strtoupper(trim((string) $value));

                if ($type === 'switch') {
                    if (in_array($text, ['Y', 'N'], true)) {
                        $inputs[$key] = $text === 'Y';
                    } else {
                        $errors[] = "{$label}: Y o N lang.";
                    }
                    continue;
                }

                $number = str_replace([',', '₱', ' '], '', $text);
                if (!is_numeric($number) || ($type === 'number' && $number < 0)) {
                    $errors[] = "{$label}: maling value \"{$value}\".";
                } else {
                    $inputs[$key] = (float) $number;
                }
            }

            $rows[$id] = [
                'emp_id' => $id,
                'employee_num' => $employee['employee_num'] ?? trim((string) $cells[1]),
                'name' => $employee['name'] ?? (string) $cells[2],
                'done' => $employee['done'] ?? false,
                'inputs' => $inputs,
                'errors' => $errors,
            ];
        }

        if ($other = $book->getSheetByName('Other Deductions')) {
            foreach (array_slice($other->toArray(null, true, false), 1) as $i => $line) {
                [$id, $type, $amount] = array_pad($line, 3, null);
                if ($id === null && $type === null && $amount === null) {
                    continue;
                }
                $id = (int) $id;
                $amount = str_replace([',', '₱', ' '], '', (string) $amount);
                $message = 'Other Deductions row ' . ($i + 2);

                if (!isset($rows[$id])) {
                    $this->fail("{$message}: ang Employee ID ay wala sa Payroll sheet.");
                }
                if (trim((string) $type) === '' || !is_numeric($amount) || $amount < 0) {
                    $rows[$id]['errors'][] = "{$message}: kulang o mali ang Type/Amount.";
                    continue;
                }
                $rows[$id]['inputs']['other_deductions'][] = ['type' => trim($type), 'amount' => (float) $amount];
            }
        }

        if (!$rows) {
            $this->fail('Walang laman ang file.');
        }

        return array_values($rows);
    }

    public function compute(int $clientId, int $periodId, array $rows): array
    {
        $this->context($clientId, $periodId);

        return array_map(function ($row) use ($clientId, $periodId) {
            try {
                $r = $this->computation->compute($this->payload($clientId, $periodId, $row));
                $s = $r['summary'];

                return [
                    'emp_id' => (int) $row['emp_id'],
                    'gross' => $s['gross_pay'],
                    'deductions' => $s['total_deductions'],
                    'net' => $s['net_pay'],
                    'errors' => $s['net_pay'] < 0 ? ['Negative ang Net Pay.'] : [],
                    'warnings' => array_merge($r['contributions']['debug']['warnings'] ?? [], $r['tax_debug']['warnings'] ?? []),
                ];
            } catch (Throwable $e) {
                return ['emp_id' => (int) $row['emp_id'], 'errors' => [$this->message($e)]];
            }
        }, $rows);
    }

    public function save(int $clientId, int $periodId, array $rows): array
    {
        [, $period] = $this->context($clientId, $periodId);

        if ($period->isClosed()) {
            $this->fail('Closed na ang cutoff na ito.');
        }

        return array_map(function ($row) use ($clientId, $periodId) {
            $id = (int) $row['emp_id'];

            try {
                $done = EmployeePayroll::where('client_id', $clientId)->where('period_id', $periodId)
                    ->where('emp_id', $id)
                    ->where(fn ($q) => $q->whereNull('payroll_status')->orWhere('payroll_status', 'done'))
                    ->exists();

                if ($done) {
                    return ['emp_id' => $id, 'saved' => false, 'message' => 'Done na, nilaktawan.'];
                }

                // Ire-recompute para hindi umasa sa numero galing sa browser.
                $payload = $this->payload($clientId, $periodId, $row);
                if ($this->computation->compute($payload)['summary']['net_pay'] < 0) {
                    return ['emp_id' => $id, 'saved' => false, 'message' => 'Negative ang Net Pay.'];
                }
                $this->saver->save($payload);

                return ['emp_id' => $id, 'saved' => true];
            } catch (Throwable $e) {
                return ['emp_id' => $id, 'saved' => false, 'message' => $this->message($e)];
            }
        }, $rows);
    }

    private function payload(int $clientId, int $periodId, array $row): array
    {
        $inputs = array_intersect_key($row['inputs'] ?? [], self::COLUMNS + ['other_deductions' => true]);

        foreach ($inputs as $key => $value) {
            $type = self::COLUMNS[$key][1] ?? null;
            if ($type === 'number' && (!is_numeric($value) || $value < 0)) {
                $this->fail("Maling value sa {$key}.");
            }
        }

        return ['client_id' => $clientId, 'period_id' => $periodId, 'emp_id' => (int) $row['emp_id'], 'inputs' => $inputs];
    }

    private function headers(): array
    {
        return array_merge(['Employee ID', 'Employee No.', 'Employee Name'], array_column(array_values(self::COLUMNS), 0));
    }

    private function message(Throwable $e): string
    {
        if ($e instanceof ValidationException) {
            return collect($e->errors())->flatten()->implode(' ');
        }
        report($e);

        return 'Hindi na-process. Tingnan ang log.';
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['file' => $message]);
    }
}