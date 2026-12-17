<?php

namespace App\Services\Payroll;

use App\Models\ClientMaster;
use App\Models\EmployeeMaster;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Shared\Date as XlDate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * End of Contract — kapalit ng legacy "End Of Contract" (frmEndOfContract + sp_GetEOC).
 * READ-ONLY: listahan lang ng empleyadong mag-e-end ang contract sa napiling date range.
 * Walang binabago sa employee_master.
 */
class EndContractService
{
    /** Legacy parity: sp_GetEOC ay naka-hardcode sa ('C','P'). Dagdagan dito kung gusto mo ng iba (hal. 'B'). */
    public const EOC_CODES = ['C', 'P'];

    public const STATUS_LABELS = [
        'A' => 'Absorb by Client',
        'B' => 'Project Based',
        'C' => 'Contractual',
        'P' => 'Probationary',
        'R' => 'Regular',
        'T' => 'Terminated',
        'W' => 'AWOL',
        'X' => 'Resigned',
        'Y' => 'Early EOC',
        'Z' => 'End of Contract',
    ];

    private const HEADER_ROW = 6;
    private const DATA_START = 7;
    private const DATE_FMT   = 'mm/dd/yyyy';

    /** Kulay ng End Contract: PULA = 10 araw o mas kaunti (kasama ang tapos na), ORANGE = 11–20 araw, BERDE = 21+ araw */
    public const RED_DAYS    = 10;
    public const ORANGE_DAYS = 20;

    // ============================================================
    // DATA
    // ============================================================

    /**
     * Mga empleyadong mag-e-end ang contract sa pagitan ng $from at $to (kasama ang dalawang petsa).
     *
     * @param  int|null  $clientId  null = lahat ng client (Select All)
     * @return Collection<int, EmployeeMaster>
     */
    public function rows(?int $clientId, Carbon $from, Carbon $to, bool $includeArchived = false): Collection
    {
        return EmployeeMaster::query()
            ->with('client:client_id,client_name')
            // TRIM/UPPER: ang legacy data ay galing sa nvarchar(50), posibleng may padding
            ->whereRaw(
                'UPPER(TRIM(employment_status)) IN (' . implode(',', array_fill(0, count(self::EOC_CODES), '?')) . ')',
                self::EOC_CODES
            )
            // Range (hindi month()/year()) para magamit ang index
            ->where('end_contract', '>=', $from->toDateString())
            ->where('end_contract', '<=', $to->toDateString())
            ->when($clientId, fn ($q) => $q->where('client_id', $clientId))
            // employee_master.status = 'active' | 'archive' (bago; wala sa legacy)
            ->when(! $includeArchived, fn ($q) => $q->where('status', 'active'))
            ->get()
            ->sort(fn (EmployeeMaster $a, EmployeeMaster $b) => [
                mb_strtolower((string) $a->client?->client_name),
                $a->end_contract?->toDateString(),
                mb_strtolower((string) $a->last_name),
                mb_strtolower((string) $a->first_name),
            ] <=> [
                mb_strtolower((string) $b->client?->client_name),
                $b->end_contract?->toDateString(),
                mb_strtolower((string) $b->last_name),
                mb_strtolower((string) $b->first_name),
            ])
            ->values();
    }

    /** Hugis ng isang row para sa JSON (screen/grid). */
    public function toRow(EmployeeMaster $e, ?Carbon $today = null): array
    {
        $today ??= Carbon::today();
        $code     = $this->statusCode($e);
        $end      = $e->end_contract;
        $daysLeft = $end ? (int) $today->diffInDays($end->copy()->startOfDay(), false) : null;

        return [
            'emp_id'            => $e->emp_id,
            'employee_id'       => $this->employeeId($e),
            'employee_name'     => $this->employeeName($e),
            'client_id'         => $e->client_id,
            'client_name'       => $e->client?->client_name,
            'start_contract'    => $e->start_contract?->format('Y-m-d'),
            'end_contract'      => $end?->format('Y-m-d'),
            'employment_status' => $code,
            'status_label'      => self::STATUS_LABELS[$code] ?? $code,
            'is_expired'        => $daysLeft !== null && $daysLeft <= 0,
            'days_left'         => $daysLeft,
            'urgency'           => $this->urgency($daysLeft), // red | orange | green | none
        ];
    }

    /** red = ≤ RED_DAYS (kasama ang tapos na), orange = ≤ ORANGE_DAYS, green = mas matagal pa. */
    public function urgency(?int $daysLeft): string
    {
        if ($daysLeft === null) {
            return 'none';
        }

        return match (true) {
            $daysLeft <= self::RED_DAYS    => 'red',
            $daysLeft <= self::ORANGE_DAYS => 'orange',
            default                        => 'green',
        };
    }

    // ============================================================
    // SPREADSHEET
    // ============================================================

    /**
     * @param  int|null  $clientId  null = ALL CLIENTS
     *
     * @throws \Exception kapag walang nahanap na empleyado
     */
    public function generateSpreadsheet(?int $clientId, Carbon $from, Carbon $to, bool $includeArchived = false): Spreadsheet
    {
        $client    = $clientId ? ClientMaster::findOrFail($clientId) : null;
        $employees = $this->rows($clientId, $from, $to, $includeArchived);

        if ($employees->isEmpty()) {
            throw new \Exception('No employees found whose contract ends within the selected dates and client.');
        }

        $today = Carbon::today();

        $columns = $this->columns();
        $lastCol = Coordinate::stringFromColumnIndex(count($columns));

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('End of Contract');

        $this->writeTitleBlock($sheet, $client, $from, $to);
        $this->writeHeader($sheet, $columns, $lastCol);

        // ---------- Data rows ----------
        $row = self::DATA_START;
        foreach ($employees as $i => $e) {
            $values = [
                'no'             => $i + 1,
                'client_name'    => (string) ($e->client?->client_name ?? ''),
                'employee_id'    => (string) $this->employeeId($e),
                'employee_name'  => $this->employeeName($e),
                'start_contract' => $e->start_contract,
                'end_contract'   => $e->end_contract,
                'status'         => $this->statusText($e),
            ];

            foreach ($columns as $idx => $col) {
                $colNo = $idx + 1;
                $addr  = Coordinate::stringFromColumnIndex($colNo) . $row;
                $value = $values[$col['key']];

                if ($col['type'] === 'text') {
                    $sheet->setCellValueExplicit($addr, (string) $value, DataType::TYPE_STRING);
                } elseif ($col['type'] === 'int') {
                    $sheet->setCellValue($addr, (int) $value);
                } elseif ($col['type'] === 'date' && $value) {
                    $sheet->setCellValue($addr, XlDate::PHPToExcel($value));
                    $sheet->getStyle($addr)->getNumberFormat()->setFormatCode(self::DATE_FMT);
                }
            }

            // Kulay ng End Contract: pula / orange / berde
            if ($e->end_contract) {
                $endCol   = $this->columnLetter($columns, 'end_contract');
                $daysLeft = (int) $today->diffInDays($e->end_contract->copy()->startOfDay(), false);
                $rgb = ['red' => 'C00000', 'orange' => 'ED7D31', 'green' => '00803C'][$this->urgency($daysLeft)] ?? '000000';
                $sheet->getStyle("{$endCol}{$row}")->getFont()->getColor()->setRGB($rgb);
                $sheet->getStyle("{$endCol}{$row}")->getFont()->setBold(true);
            }

            $row++;
        }

        $lastDataRow = $row - 1;

        // ---------- Total of Staff ----------
        $staffRow = $lastDataRow + 1;
        $sheet->setCellValue("B{$staffRow}", 'Total of Staff');
        $sheet->setCellValue("C{$staffRow}", $employees->count());
        $sheet->getStyle("A{$staffRow}:{$lastCol}{$staffRow}")->getFont()->setBold(true);

        // ---------- Borders ----------
        $sheet->getStyle('A' . self::HEADER_ROW . ":{$lastCol}{$staffRow}")
            ->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);

        // ---------- Font ----------
        $sheet->getStyle('A' . self::DATA_START . ":{$lastCol}{$staffRow}")
            ->getFont()->setName('Arial')->setSize(9);

        // ---------- Printed date ----------
        $printRow = $staffRow + 2;
        $sheet->setCellValue("B{$printRow}", 'Printed Date: ' . now()->format('m/d/Y') . '   Time: ' . now()->format('h:i:s A'));
        $sheet->getStyle("B{$printRow}")->getFont()->setName('Arial')->setSize(8);

        // ---------- Pirma ----------
        $sigRow = $printRow + 3;
        foreach ([['Prepared by:', 'B', 'C'], ['Noted by:', 'D', 'E'], ['Received by:', 'F', 'G']] as [$label, $colFrom, $colTo]) {
            $sheet->mergeCells("{$colFrom}{$sigRow}:{$colTo}{$sigRow}");
            $sheet->setCellValue("{$colFrom}{$sigRow}", $label);
            $sheet->getStyle("{$colFrom}{$sigRow}:{$colTo}{$sigRow}")
                ->getFont()->setName('Arial')->setSize(8)->setBold(true);
        }

        // ---------- Page setup ----------
        $sheet->getPageSetup()->setOrientation(PageSetup::ORIENTATION_LANDSCAPE);
        $sheet->getPageSetup()->setFitToWidth(1);
        $sheet->getPageSetup()->setFitToHeight(0);
        $sheet->getPageSetup()->setPrintArea("A1:{$lastCol}" . ($sigRow + 2));
        $sheet->freezePane('A' . self::DATA_START);

        return $spreadsheet;
    }

    /** Pangalan ng file para sa download. */
    public function fileName(Carbon $from, Carbon $to): string
    {
        return sprintf('end-of-contract-%s-%s.xlsx', $from->format('Ymd'), $to->format('Ymd'));
    }

    // ============================================================
    // COLUMNS / HEADER
    // ============================================================

    private function columns(): array
    {
        return [
            ['key' => 'no',             'h' => 'No.',               'type' => 'int',  'width' => 5],
            ['key' => 'client_name',    'h' => 'Client Name',       'type' => 'text', 'width' => 32],
            ['key' => 'employee_id',    'h' => 'Employee ID',       'type' => 'text', 'width' => 14],
            ['key' => 'employee_name',  'h' => 'Employee Name',     'type' => 'text', 'width' => 32],
            ['key' => 'start_contract', 'h' => 'Start Contract',    'type' => 'date', 'width' => 14],
            ['key' => 'end_contract',   'h' => 'End Contract',      'type' => 'date', 'width' => 14],
            ['key' => 'status',         'h' => 'Employment Status', 'type' => 'text', 'width' => 22],
        ];
    }

    private function columnLetter(array $columns, string $key): string
    {
        foreach ($columns as $idx => $col) {
            if ($col['key'] === $key) {
                return Coordinate::stringFromColumnIndex($idx + 1);
            }
        }

        throw new \InvalidArgumentException("Unknown column: {$key}");
    }

    private function writeTitleBlock(Worksheet $sheet, ?ClientMaster $client, Carbon $from, Carbon $to): void
    {
        $agency = config('payroll.agency_name', 'QSI ePayroll');

        $codes = collect(self::EOC_CODES)
            ->map(fn ($c) => (self::STATUS_LABELS[$c] ?? $c) . " ({$c})")
            ->implode(', ');

        $sheet->setCellValue('A1', strtoupper((string) $agency));
        $sheet->setCellValue('A2', 'END OF CONTRACT FROM: ' . $from->format('m/d/Y') . '  TO: ' . $to->format('m/d/Y'));
        $sheet->setCellValue('A3', 'COMPANY NAME: ' . ($client ? strtoupper((string) $client->client_name) : 'ALL CLIENTS'));
        $sheet->setCellValue('A4', 'EMPLOYMENT STATUS: ' . strtoupper($codes));

        $sheet->getStyle('A1')->getFont()->setName('Arial')->setSize(12)->setBold(true);
        $sheet->getStyle('A2:A4')->getFont()->setName('Arial')->setSize(10)->setBold(true);
    }

    private function writeHeader(Worksheet $sheet, array $columns, string $lastCol): void
    {
        $r = self::HEADER_ROW;

        foreach ($columns as $idx => $col) {
            $letter = Coordinate::stringFromColumnIndex($idx + 1);
            $sheet->getColumnDimension($letter)->setWidth($col['width']);
            $sheet->setCellValue("{$letter}{$r}", $col['h']);
        }

        $range = "A{$r}:{$lastCol}{$r}";
        $sheet->getStyle($range)->getFont()->setName('Arial')->setSize(9)->setBold(true);
        $sheet->getStyle($range)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('D9D9D9');
        $sheet->getStyle($range)->getAlignment()
            ->setHorizontal(Alignment::HORIZONTAL_CENTER)
            ->setVertical(Alignment::VERTICAL_CENTER)
            ->setWrapText(true);
    }

    // ============================================================
    // FORMATTERS
    // ============================================================

    private function statusCode(EmployeeMaster $e): string
    {
        return strtoupper(trim((string) $e->employment_status));
    }

    private function statusText(EmployeeMaster $e): string
    {
        $code = $this->statusCode($e);

        return isset(self::STATUS_LABELS[$code]) ? "{$code} - " . self::STATUS_LABELS[$code] : $code;
    }

    /** Legacy "employeenum" = employee_num; kung wala, emp_id. */
    private function employeeId(EmployeeMaster $e): string
    {
        return (string) ($e->employee_num ?? $e->emp_id);
    }

    /** "Surname, FirstName M." (tama ang NULL middle name). */
    private function employeeName(EmployeeMaster $e): string
    {
        $middle  = trim((string) $e->middle_name);
        $initial = $middle !== '' ? ' ' . mb_substr($middle, 0, 1) . '.' : '';

        return trim((string) $e->last_name) . ', ' . trim((string) $e->first_name) . $initial;
    }
}