<?php

namespace App\Services\Payroll;

use App\Models\ClientMaster;
use App\Models\DeductionTypes;
use App\Models\EmployeeDeductions;
use App\Models\EmployeeMaster;
use App\Models\PayrollPeriod;
use Illuminate\Support\Collection;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * DTR Summary (checklist) — kapalit ng legacy "Reports > HR > DTR Summary".
 * Hindi ito computation ng sahod: listahan ito ng empleyado ng client
 * na may blangkong kahon para sa Original DTR, kasama ang mga deduction.
 */
class DtrSummaryReportService
{
    /** Value ng EmployeeDeductions.status na ibig sabihin ay AKTIBO. Palitan kung iba sa DB mo. */
    private const DEDUCTION_ACTIVE_STATUS = 1;

    /** Value ng EmployeeBasicRate.employee_status na ibig sabihin ay kasali sa payroll. */
    private const RATE_PAYROLL_ENABLED = 1;

    private const HEADER_ROW = 6;   // 6-7 ang header
    private const DATA_START = 8;

    private const MONEY_FMT = '#,##0.00_);(#,##0.00)';

    public function generateSpreadsheet(int $clientId, int $periodId, array $statuses = []): Spreadsheet
    {
        $client = ClientMaster::with('payrollConfig')->findOrFail($clientId);
        $period = PayrollPeriod::where('period_id', $periodId)
            ->where('client_id', $clientId)
            ->firstOrFail();

        $periodStart = $period->start_date->toDateString();
        $periodEnd   = $period->end_date->toDateString();

        // ---------- Empleyado ----------
        $employees = EmployeeMaster::query()
            ->where('client_id', $clientId)
            ->when(!empty($statuses), fn ($q) => $q->whereIn('employment_status', $statuses))
            ->whereHas('basicRates', fn ($q) => $q->where('employee_status', self::RATE_PAYROLL_ENABLED))
            ->with('basicRates')
            ->get()
            ->sortBy(fn ($e) => mb_strtolower(
                trim($e->last_name ?? '') . '|' . trim($e->first_name ?? '') . '|' . trim($e->middle_name ?? '')
            ), SORT_NATURAL | SORT_FLAG_CASE)
            ->values();

        if ($employees->isEmpty()) {
            throw new \Exception('No employees found for the selected client and employment status.');
        }

        // ---------- Deductions (aktibo + tumatawid sa period) ----------
        $matrix  = [];          // [emp_id][deduction_type_id] => total payment
        $typeIds = [];

        $deductions = EmployeeDeductions::query()
            ->whereIn('emp_id', $employees->pluck('emp_id'))
            ->where('status', self::DEDUCTION_ACTIVE_STATUS)
            ->where('payment', '>', 0)
            ->where(fn ($q) => $q->whereNull('start_date')->orWhereDate('start_date', '<=', $periodEnd))
            ->where(fn ($q) => $q->whereNull('end_date')->orWhereDate('end_date', '>=', $periodStart))
            ->get(['emp_id', 'deduction_type_id', 'payment']);

        foreach ($deductions as $d) {
            $matrix[$d->emp_id][$d->deduction_type_id] =
                ($matrix[$d->emp_id][$d->deduction_type_id] ?? 0) + (float) $d->payment;
            $typeIds[$d->deduction_type_id] = true;
        }

        // Column lang para sa deduction types na may laman.
        $types = DeductionTypes::query()
            ->whereIn('id', array_keys($typeIds))
            ->orderBy('title')
            ->get();

        $columns = $this->buildColumns($types);
        $lastCol = Coordinate::stringFromColumnIndex(count($columns));

        // ---------- Sheet ----------
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('DTR Summary');

        $this->writeTitleBlock($sheet, $client, $period);
        $this->writeHeader($sheet, $columns, $lastCol);

        // ---------- Data rows ----------
        $row = self::DATA_START;
        foreach ($employees as $i => $emp) {
            $rate = $this->currentRate($emp, $periodEnd);

            foreach ($columns as $idx => $col) {
                $addr = Coordinate::stringFromColumnIndex($idx + 1) . $row;
                $value = $this->valueFor($col['key'], $i + 1, $emp, $rate, $matrix[$emp->emp_id] ?? []);

                if ($col['type'] === 'text') {
                    $sheet->setCellValueExplicit($addr, (string) $value, DataType::TYPE_STRING);
                } elseif ($col['type'] === 'blank') {
                    // blangko: para sa manu-manong tsek
                } elseif ($col['type'] === 'int') {
                    $sheet->setCellValue($addr, (int) $value);
                } else {
                    $sheet->setCellValue($addr, (float) $value);
                }
            }
            $row++;
        }

        $lastDataRow = $row - 1;

        foreach ($columns as $idx => $col) {
            $letter = Coordinate::stringFromColumnIndex($idx + 1);
            $range  = "{$letter}" . self::DATA_START . ":{$letter}{$lastDataRow}";
            if ($col['type'] === 'money') {
                $sheet->getStyle($range)->getNumberFormat()->setFormatCode(self::MONEY_FMT);
            } elseif ($col['type'] === 'text') {
                $sheet->getStyle($range)->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_TEXT);
            }
        }

        // ---------- Sub-total ----------
        $subRow = $lastDataRow + 1;
        $sheet->setCellValue("B{$subRow}", 'sub-total');
        foreach ($columns as $idx => $col) {
            if (!empty($col['total'])) {
                $letter = Coordinate::stringFromColumnIndex($idx + 1);
                $sheet->setCellValue(
                    "{$letter}{$subRow}",
                    "=SUM({$letter}" . self::DATA_START . ":{$letter}{$lastDataRow})"
                );
                $sheet->getStyle("{$letter}{$subRow}")->getNumberFormat()->setFormatCode(self::MONEY_FMT);
            }
        }
        $sheet->getStyle("A{$subRow}:{$lastCol}{$subRow}")->getFont()->setBold(true);

        // ---------- Total of Staff / No. of lacking ----------
        $staffRow   = $subRow + 1;
        $lackingRow = $subRow + 2;
        $sheet->setCellValue("B{$staffRow}", 'Total of Staff');
        $sheet->setCellValue("D{$staffRow}", $employees->count());
        $sheet->setCellValue("B{$lackingRow}", 'No. of lacking');
        $sheet->getStyle("B{$staffRow}:D{$lackingRow}")->getFont()->setBold(true);

        // ---------- BORDERS (All Borders) ----------
        $tableRange = 'A' . self::HEADER_ROW . ":{$lastCol}{$lackingRow}";

        // Ibinabalik ang getAllBorders() para may box at vertical dividers ang lahat ng cells
        $sheet->getStyle($tableRange)
            ->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);

        // ---------- Font Styling ----------
        $sheet->getStyle('A' . self::DATA_START . ":{$lastCol}{$lackingRow}")
            ->getFont()->setName('Arial')->setSize(8);

        // ---------- Printed date ----------
        $printRow = $lackingRow + 2;
        $sheet->setCellValue("B{$printRow}", 'Printed Date: ' . now()->format('m/d/Y') . '   Time: ' . now()->format('h:i:s A'));
        $sheet->getStyle("B{$printRow}")->getFont()->setName('Arial')->setSize(8);

        // ---------- Batch boxes ----------
        $boxTop = $printRow + 2;
        $batches = [
            ['1st Batch', 'B', 'D'],
            ['2nd Batch', 'E', 'H'],
            ['3rd Batch', 'I', 'K'],
        ];
        $lines = ['No. of DTR Submitted:', 'No. of DTR Lacking:', 'Count of Hold Salary:', 'Count of Cash Salary:'];

        foreach ($batches as [$title, $from, $to]) {
            $r = $boxTop;
            $sheet->mergeCells("{$from}{$r}:{$to}{$r}");
            $sheet->setCellValue("{$from}{$r}", $title);
            $sheet->getStyle("{$from}{$r}")->getFont()->setBold(true);
            $sheet->getStyle("{$from}{$r}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

            foreach ($lines as $n => $label) {
                $lr = $r + 1 + $n;
                $sheet->mergeCells("{$from}{$lr}:{$to}{$lr}");
                $sheet->setCellValue("{$from}{$lr}", $label);
            }
            // Box outline lang sa batches
            $sheet->getStyle("{$from}{$r}:{$to}" . ($r + count($lines)))
                ->getBorders()->getOutline()->setBorderStyle(Border::BORDER_THIN);
            $sheet->getStyle("{$from}{$r}:{$to}" . ($r + count($lines)))
                ->getFont()->setName('Arial')->setSize(8);
        }

        // ---------- Pirma ----------
        $sigRow = $boxTop + count($lines) + 3;
        foreach ([['Prepared by:', 'B', 'D'], ['Noted by:', 'E', 'H'], ['Received by:', 'I', 'K']] as [$label, $from, $to]) {
            $sheet->mergeCells("{$from}{$sigRow}:{$to}{$sigRow}");
            $sheet->setCellValue("{$from}{$sigRow}", $label);
            $sheet->getStyle("{$from}{$sigRow}:{$to}{$sigRow}")
                ->getFont()->setName('Arial')->setSize(8)->setBold(true);
        }

        // ---------- Page setup ----------
        $sheet->getPageSetup()->setOrientation(PageSetup::ORIENTATION_LANDSCAPE);
        $sheet->getPageSetup()->setFitToWidth(1);
        $sheet->getPageSetup()->setFitToHeight(0);
        $sheet->getPageSetup()->setPrintArea("A1:{$lastCol}" . ($sigRow + 2));

        return $spreadsheet;
    }

    // ============================================================
    // COLUMNS
    // ============================================================

    private function buildColumns(Collection $types): array
    {
        $cols = [
            ['key' => 'no',            'h' => 'No.',           'type' => 'int',   'width' => 5],
            ['key' => 'name',          'h' => 'Name',          'type' => 'text',  'width' => 30],
            ['key' => 'daily_rate',    'h' => 'Daily Rate',    'type' => 'money', 'width' => 10],
            ['key' => 'staff_status',  'h' => 'Staff Status',  'type' => 'text',  'width' => 13],

            ['key' => 'dtr_bundy',     'h' => 'Bundy Clock',   'type' => 'blank', 'width' => 9,  'group' => 'Original DTR'],
            ['key' => 'dtr_chrono',    'h' => 'Chrono Type',   'type' => 'blank', 'width' => 9,  'group' => 'Original DTR'],
            ['key' => 'dtr_hand',      'h' => 'Hand Written',  'type' => 'blank', 'width' => 9,  'group' => 'Original DTR'],
            ['key' => 'dtr_xerox',     'h' => 'Xerox',         'type' => 'blank', 'width' => 9,  'group' => 'Original DTR'],

            ['key' => 'sss_no',        'h' => 'SSS Number',    'type' => 'text',  'width' => 15],
            ['key' => 'philhealth_no', 'h' => 'PHealth #',     'type' => 'text',  'width' => 15],
            ['key' => 'pagibig_no',    'h' => 'HDMF Number',   'type' => 'text',  'width' => 15],
        ];

        // Dynamic: isang column bawat deduction type na may laman.
        foreach ($types as $t) {
            $cols[] = [
                'key'   => 'ded_' . $t->id,
                'h'     => (string) $t->title,
                'type'  => 'money',
                'width' => max(9, min(16, mb_strlen((string) $t->title) + 2)),
                'total' => true,
            ];
        }

        return array_merge($cols, [
            ['key' => 'start_contract', 'h' => 'Start Contract',  'type' => 'text', 'width' => 12],
            ['key' => 'end_contract',   'h' => 'End Contract',    'type' => 'text', 'width' => 12],
            ['key' => 'account_no',     'h' => 'Account Number',  'type' => 'text', 'width' => 18],
            ['key' => 'remarks',        'h' => 'Remarks',         'type' => 'text', 'width' => 25],
        ]);
    }

    private function valueFor(string $key, int $no, EmployeeMaster $emp, $rate, array $dedByType): mixed
    {
        if (str_starts_with($key, 'ded_')) {
            return $dedByType[(int) substr($key, 4)] ?? 0;
        }

        return match ($key) {
            'no'             => $no,
            'name'           => trim(($emp->last_name ?? '') . ', ' . ($emp->first_name ?? '') . ' ' . ($emp->middle_name ?? '')),
            'daily_rate'     => (float) ($rate->daily_rate ?? 0),
            'staff_status'   => $emp->employment_status ?? '',
            'sss_no'         => $emp->sss_no ?? '',
            'philhealth_no'  => $emp->philhealth_no ?? '',
            'pagibig_no'     => $emp->pagibig_no ?? '',
            'start_contract' => $emp->start_contract ? $emp->start_contract->format('m/d/Y') : '',
            'end_contract'   => $emp->end_contract ? $emp->end_contract->format('m/d/Y') : '',
            'account_no'     => $emp->account_no ?? '',
            'remarks'        => $emp->remarks ?? '',
            default          => '',
        };
    }

    /**
     * Kasalukuyang rate ng empleyado sa petsa ng period end.
     * Ginagawa sa PHP para hindi umasa sa limit(1) sa eager load.
     */
    private function currentRate(EmployeeMaster $emp, string $periodEnd)
    {
        $rates = $emp->basicRates->sortByDesc('effective_date');

        return $rates->first(fn ($r) => $r->effective_date === null || $r->effective_date->toDateString() <= $periodEnd)
            ?? $rates->first();
    }

    // ============================================================
    // HEADER
    // ============================================================

    private function writeTitleBlock(Worksheet $sheet, ClientMaster $client, PayrollPeriod $period): void
    {
        $agency = config('payroll.agency_name', 'QSI ePayroll');
        $monthYear = $period->end_date->format('F, Y');
        $cfg = $client->payrollConfig;

        $release = trim((string) ($cfg->salary_release ?? '')) !== ''
            ? $cfg->salary_release
            : $monthYear;
        $cutoffLabel = trim((string) ($cfg->cutoff_period ?? '')) !== ''
            ? $cfg->cutoff_period
            : 'NOT SPECIFIED';

        $sheet->setCellValue('A1', strtoupper((string) $agency));
        $sheet->setCellValue('A2', "FOR THE PAYROLL PERIOD OF: {$monthYear}  (Cutoff Date: "
            . $period->start_date->format('m/d/Y') . ' - ' . $period->end_date->format('m/d/Y') . ')');
        $sheet->setCellValue('A3', "PAYROLL RELEASE DATE: {$release}");
        $sheet->setCellValue('A4', 'COMPANY NAME: ' . strtoupper((string) $client->client_name) . "  ({$cutoffLabel} Employees)");

        $sheet->getStyle('A1')->getFont()->setName('Arial')->setSize(12)->setBold(true);
        $sheet->getStyle('A2:A4')->getFont()->setName('Arial')->setSize(10)->setBold(true);
    }

    private function writeHeader(Worksheet $sheet, array $columns, string $lastCol): void
    {
        $r1 = self::HEADER_ROW;
        $r2 = $r1 + 1;
        $groups = [];

        foreach ($columns as $idx => $col) {
            $letter = Coordinate::stringFromColumnIndex($idx + 1);
            $sheet->getColumnDimension($letter)->setWidth($col['width']);

            if (!empty($col['group'])) {
                $groups[$col['group']]['start'] ??= $letter;
                $groups[$col['group']]['end'] = $letter;
                $sheet->setCellValue("{$letter}{$r2}", $col['h']);
            } else {
                $sheet->mergeCells("{$letter}{$r1}:{$letter}{$r2}");
                $sheet->setCellValue("{$letter}{$r1}", $col['h']);
            }
        }

        foreach ($groups as $label => $g) {
            $sheet->mergeCells("{$g['start']}{$r1}:{$g['end']}{$r1}");
            $sheet->setCellValue("{$g['start']}{$r1}", $label);
        }

        $range = "A{$r1}:{$lastCol}{$r2}";
        $sheet->getStyle($range)->getFont()->setName('Arial')->setSize(8)->setBold(true);
        $sheet->getStyle($range)->getAlignment()
            ->setHorizontal(Alignment::HORIZONTAL_CENTER)
            ->setVertical(Alignment::VERTICAL_CENTER)
            ->setWrapText(true);
    }
}