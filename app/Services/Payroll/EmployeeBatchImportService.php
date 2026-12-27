<?php

namespace App\Services\Payroll;

use App\Models\AuditLog;
use App\Models\ClientMaster;
use App\Services\Dashboard\PayrollDashboardService;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class EmployeeBatchImportService
{
    /**
     * Importable columns — order nito ang magiging column order sa template.
     * Ang `required` = true ay may asterisk sa header.
     */
    private array $columnConfig = [
        'client_id'          => ['label' => 'Client ID',           'type' => 'text',   'width' => 15, 'required' => true],
        'client_name'        => ['label' => 'Client Name',         'type' => 'text',   'width' => 30, 'required' => true],
        'employee_num'       => ['label' => 'Employee Number',     'type' => 'text',   'width' => 20, 'required' => false],
        'last_name'          => ['label' => 'Last Name',           'type' => 'text',   'width' => 20, 'required' => true],
        'first_name'         => ['label' => 'First Name',          'type' => 'text',   'width' => 20, 'required' => true],
        'middle_name'        => ['label' => 'Middle Name',         'type' => 'text',   'width' => 20, 'required' => false],
        'suffix_name'        => ['label' => 'Suffix',              'type' => 'text',   'width' => 12, 'required' => false],
        'nickname'           => ['label' => 'Nickname',            'type' => 'text',   'width' => 18, 'required' => false],
        'birth_date'         => ['label' => 'Birth Date',          'type' => 'date',   'width' => 15, 'required' => false],
        'birth_place'        => ['label' => 'Birth Place',         'type' => 'text',   'width' => 25, 'required' => false],
        'citizenship'        => ['label' => 'Citizenship',         'type' => 'text',   'width' => 18, 'required' => false],
        'gender'             => ['label' => 'Gender',              'type' => 'text',   'width' => 12, 'required' => false],
        'civil_status'       => ['label' => 'Civil Status',        'type' => 'text',   'width' => 15, 'required' => false],
        'religion'           => ['label' => 'Religion',            'type' => 'text',   'width' => 20, 'required' => false],
        'house_no'           => ['label' => 'House Number',        'type' => 'text',   'width' => 15, 'required' => false],
        'street'             => ['label' => 'Street',              'type' => 'text',   'width' => 25, 'required' => false],
        'barangay'           => ['label' => 'Barangay',            'type' => 'text',   'width' => 20, 'required' => false],
        'district'           => ['label' => 'District',            'type' => 'text',   'width' => 20, 'required' => false],
        'city'               => ['label' => 'City',                'type' => 'text',   'width' => 20, 'required' => false],
        'town'               => ['label' => 'Town',                'type' => 'text',   'width' => 20, 'required' => false],
        'contact'            => ['label' => 'Contact',             'type' => 'text',   'width' => 18, 'required' => false],
        'phone'              => ['label' => 'Phone',               'type' => 'text',   'width' => 18, 'required' => false],
        'sss_no'             => ['label' => 'SSS Number',          'type' => 'text',   'width' => 20, 'required' => false],
        'philhealth_no'      => ['label' => 'PhilHealth Number',   'type' => 'text',   'width' => 22, 'required' => false],
        'pagibig_no'         => ['label' => 'Pag-IBIG Number',     'type' => 'text',   'width' => 22, 'required' => false],
        'tin_no'             => ['label' => 'TIN Number',          'type' => 'text',   'width' => 20, 'required' => false],
        'employment_status'  => ['label' => 'Employment Status',   'type' => 'text',   'width' => 22, 'required' => false],
        'position'           => ['label' => 'Position',            'type' => 'text',   'width' => 25, 'required' => false],
        'branch'             => ['label' => 'Branch',              'type' => 'text',   'width' => 22, 'required' => false],
        'department'         => ['label' => 'Department',          'type' => 'text',   'width' => 22, 'required' => false],
        'start_contract'     => ['label' => 'Start Contract',      'type' => 'date',   'width' => 17, 'required' => false],
        'end_contract'       => ['label' => 'End Contract',        'type' => 'date',   'width' => 17, 'required' => false],
        'date_hired'         => ['label' => 'Date Hired',          'type' => 'date',   'width' => 15, 'required' => false],
        'rate_basis'         => ['label' => 'Rate Basis',          'type' => 'text',   'width' => 15, 'required' => false],
        'daily_rate'         => ['label' => 'Daily Rate',          'type' => 'number', 'width' => 15, 'required' => false],
        'monthly_rate'       => ['label' => 'Monthly Rate',        'type' => 'number', 'width' => 15, 'required' => false],
        'hourly_rate'        => ['label' => 'Hourly Rate',         'type' => 'number', 'width' => 15, 'required' => false],
        'account_no'         => ['label' => 'Account Number',      'type' => 'text',   'width' => 22, 'required' => false],
        'agency_fee'         => ['label' => 'Agency Fee',          'type' => 'number', 'width' => 15, 'required' => false],
        'remarks'            => ['label' => 'Remarks',             'type' => 'text',   'width' => 35, 'required' => false],
    ];

    public function generateTemplate(array $clientIds = []): Spreadsheet
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Employee Import Template');

        $sheet->setShowGridlines(true);

        // Title block
        $sheet->setCellValue('A1', 'EMPLOYEE IMPORT TEMPLATE');
        $sheet->getStyle('A1')->getFont()
            ->setName('Arial')->setSize(16)->setBold(true);

        $sheet->setCellValue('A2', 'Generated: ' . now()->format('m/d/Y h:i A'));
        $sheet->getStyle('A2')->getFont()->setName('Arial')->setSize(9);

        // Instructions
        $sheet->setCellValue('A3', 'Instructions:');
        $sheet->getStyle('A3')->getFont()->setName('Arial')->setSize(10)->setBold(true);

        $instructions = [
            '1. Do not change the Client ID column — it is pre-filled based on the client(s) you selected.',
            '2. You may type the Client Name — but the system uses Client ID to match the correct client.',
            '3. Columns marked with * are required.',
            '4. Dates must be in MM/DD/YYYY format (e.g., 01/15/2026).',
            '5. Leave optional columns blank if not applicable.',
            '6. Rows with missing required fields will be skipped.',
            '7. Duplicate employee_num will be skipped.',
            '',
            'DROPDOWN FIELDS — select from the dropdown or type the exact value:',
            '• Employment Status: A, B, C, P, R, T, W, X, Y, Z (or full label like "R - Regular")',
            '• Gender: Male, Female',
            '• Civil Status: Single, Married, Widowed, Divorced',
            '• Rate Basis: Daily, Monthly, Hourly',
        ];

        $row = 4;
        foreach ($instructions as $line) {
            $sheet->setCellValue("A{$row}", $line);
            $sheet->getStyle("A{$row}")->getFont()->setName('Arial')->setSize(9);

            // ✅ Highlight "DROPDOWN FIELDS" header
            if (str_starts_with($line, 'DROPDOWN FIELDS')) {
                $sheet->getStyle("A{$row}")->getFont()
                    ->setName('Arial')->setSize(10)->setBold(true)
                    ->getColor()->setARGB('FF1E40AF');
                $sheet->getStyle("A{$row}")->getFill()
                    ->setFillType(Fill::FILL_SOLID)
                    ->getStartColor()->setARGB('FFFFF3CD');
            }

            // ✅ Bullet points — indent + gray
            if (str_starts_with($line, '•')) {
                $sheet->getStyle("A{$row}")->getFont()
                    ->setName('Arial')->setSize(9)
                    ->getColor()->setARGB('FF6B7280');
                $sheet->getStyle("A{$row}")->getAlignment()->setIndent(1);
            }

            $row++;
        }

        // Header row
        $headerRow = $row + 1;
        $dataStartRow = $headerRow + 1;

        $columnIndex = 0;
        $dateColumns = [];

        foreach ($this->columnConfig as $key => $config) {
            $columnLetter = Coordinate::stringFromColumnIndex($columnIndex + 1);

            $label = $config['label'];
            if ($config['required']) {
                $label .= ' *';
            }

            $sheet->setCellValue("{$columnLetter}{$headerRow}", $label);
            $sheet->getColumnDimension($columnLetter)->setWidth($config['width']);

            if ($config['type'] === 'date') {
                $dateColumns[] = $columnLetter;
            }

            $columnIndex++;
        }

        $lastColumn = Coordinate::stringFromColumnIndex(count($this->columnConfig));
        $headerRange = "A{$headerRow}:{$lastColumn}{$headerRow}";

        // Style header
        $sheet->getStyle($headerRange)->getFont()
            ->setName('Arial')->setSize(10)->setBold(true);

        $sheet->getStyle($headerRange)->getFill()
            ->setFillType(Fill::FILL_SOLID)
            ->getStartColor()->setARGB('FFD3D3D3');

        $sheet->getStyle($headerRange)->getAlignment()
            ->setHorizontal(Alignment::HORIZONTAL_CENTER)
            ->setVertical(Alignment::VERTICAL_CENTER)
            ->setWrapText(true);

        $sheet->getStyle($headerRange)->getBorders()
            ->getAllBorders()
            ->setBorderStyle(Border::BORDER_THIN);

        $sheet->getRowDimension($headerRow)->setRowHeight(30);

        // Active clients only
        $clientsQuery = ClientMaster::query()
            ->where('status', 'active')
            ->orderBy('client_name');

        if (!empty($clientIds)) {
            $clientsQuery->whereIn('client_id', $clientIds);
        }

        $clients = $clientsQuery->get();

        // Resolve client_id / client_name column letters once
        $columnKeys = array_keys($this->columnConfig);
        $clientIdIndex = array_search('client_id', $columnKeys, true);
        $clientNameIndex = array_search('client_name', $columnKeys, true);

        $clientIdCol = Coordinate::stringFromColumnIndex($clientIdIndex + 1);
        $clientNameCol = Coordinate::stringFromColumnIndex($clientNameIndex + 1);

        $currentRow = $dataStartRow;

        // ✅ ONE ROW PER CLIENT — dynamic, walang blank padding
        foreach ($clients as $client) {
            $sheet->setCellValueExplicit(
                "{$clientIdCol}{$currentRow}",
                (string) $client->client_id,
                DataType::TYPE_STRING
            );
            $sheet->setCellValueExplicit(
                "{$clientNameCol}{$currentRow}",
                (string) $client->client_name,
                DataType::TYPE_STRING
            );
            $currentRow++;
        }

        // ✅ Huling row na may laman — walang blank padding
        $lastDataRow = $currentRow - 1;

        // Kung walang clients, walang data rows na i-border
        if ($lastDataRow < $dataStartRow) {
            $sheet->freezePane("A{$dataStartRow}");
            $this->applyPageSetup($sheet);
            return $spreadsheet;
        }

        // Font + borders para sa data block (pre-filled rows lang)
        $dataRange = "A{$dataStartRow}:{$lastColumn}{$lastDataRow}";
        $sheet->getStyle($dataRange)->getFont()->setName('Arial')->setSize(10);
        $sheet->getStyle($dataRange)->getBorders()
            ->getAllBorders()->setBorderStyle(Border::BORDER_THIN);

        // ✅ MM/DD/YYYY format sa lahat ng date columns
        foreach ($dateColumns as $col) {
            $sheet->getStyle("{$col}{$dataStartRow}:{$col}{$lastDataRow}")
                ->getNumberFormat()
                ->setFormatCode('mm/dd/yyyy');
        }

        // Pre-filled rows: light blue fill + italic blue text (reference only)
        $prefillRange = "{$clientIdCol}{$dataStartRow}:{$clientNameCol}{$lastDataRow}";
        $sheet->getStyle($prefillRange)->getFill()
            ->setFillType(Fill::FILL_SOLID)
            ->getStartColor()->setARGB('FFE8F4FD');

        $sheet->getStyle($prefillRange)->getFont()
            ->setItalic(true)
            ->getColor()->setARGB('FF1E40AF');

        // =========================================================
        // ✅ Reference sheet (hidden) + Data Validation dropdowns
        // =========================================================

        $referenceSheet = $spreadsheet->createSheet();
        $referenceSheet->setTitle('Reference');

        // Column A: Employment Status
        $referenceSheet->setCellValue('A1', 'Employment Status');
        $statusLabels = [
            'A - Absorb by Client', 'B - Project Based', 'C - Contractual',
            'P - Probationary', 'R - Regular', 'T - Terminated',
            'W - AWOL', 'X - Resigned', 'Y - Early EOC', 'Z - End of Contract',
        ];
        foreach ($statusLabels as $i => $label) {
            $referenceSheet->setCellValue('A' . ($i + 2), $label);
        }

        // Column B: Gender
        $referenceSheet->setCellValue('B1', 'Gender');
        $referenceSheet->setCellValue('B2', 'Male');
        $referenceSheet->setCellValue('B3', 'Female');

        // Column C: Civil Status
        $referenceSheet->setCellValue('C1', 'Civil Status');
        foreach (['Single', 'Married', 'Widowed', 'Divorced'] as $i => $label) {
            $referenceSheet->setCellValue('C' . ($i + 2), $label);
        }

        // Column D: Rate Basis
        $referenceSheet->setCellValue('D1', 'Rate Basis');
        foreach (['Daily', 'Monthly', 'Hourly'] as $i => $label) {
            $referenceSheet->setCellValue('D' . ($i + 2), $label);
        }

        // Hide the reference sheet
        $referenceSheet->setSheetState(Worksheet::SHEETSTATE_HIDDEN);

        // Back to main sheet
        $spreadsheet->setActiveSheetIndex(0);

        // ✅ Data validation helper
        $makeValidation = function (string $formula, string $errorTitle, string $errorMsg) {
            return (new DataValidation())
                ->setType(DataValidation::TYPE_LIST)
                ->setAllowBlank(true)
                ->setFormula1($formula)
                ->setShowDropDown(true)
                ->setErrorStyle(DataValidation::STYLE_STOP)
                ->setShowErrorMessage(true)
                ->setErrorTitle($errorTitle)
                ->setError($errorMsg);
        };

        // Column letters para sa dropdown fields
        $colLetter = fn(string $key) => Coordinate::stringFromColumnIndex(
            array_search($key, $columnKeys, true) + 1
        );

        $employmentStatusCol = $colLetter('employment_status');
        $genderCol           = $colLetter('gender');
        $civilStatusCol      = $colLetter('civil_status');
        $rateBasisCol        = $colLetter('rate_basis');

        // I-apply ang validation sa data range
        $sheet->setDataValidation(
            "{$employmentStatusCol}{$dataStartRow}:{$employmentStatusCol}{$lastDataRow}",
            $makeValidation('Reference!$A$2:$A$11', 'Invalid Employment Status',
                'Please select a valid employment status from the dropdown.')
        );

        $sheet->setDataValidation(
            "{$genderCol}{$dataStartRow}:{$genderCol}{$lastDataRow}",
            $makeValidation('Reference!$B$2:$B$3', 'Invalid Gender',
                'Please select "Male" or "Female".')
        );

        $sheet->setDataValidation(
            "{$civilStatusCol}{$dataStartRow}:{$civilStatusCol}{$lastDataRow}",
            $makeValidation('Reference!$C$2:$C$5', 'Invalid Civil Status',
                'Please select "Single", "Married", "Widowed", or "Divorced".')
        );

        $sheet->setDataValidation(
            "{$rateBasisCol}{$dataStartRow}:{$rateBasisCol}{$lastDataRow}",
            $makeValidation('Reference!$D$2:$D$4', 'Invalid Rate Basis',
                'Please select "Daily", "Monthly", or "Hourly".')
        );

        $sheet->freezePane("A{$dataStartRow}");

        $this->applyPageSetup($sheet);

        return $spreadsheet;
    }

    private function applyPageSetup($sheet): void
    {
        $sheet->getPageSetup()
            ->setOrientation(\PhpOffice\PhpSpreadsheet\Worksheet\PageSetup::ORIENTATION_LANDSCAPE);
        $sheet->getPageSetup()->setFitToWidth(1);
        $sheet->getPageSetup()->setFitToHeight(0);

        $sheet->getPageMargins()
            ->setLeft(0.25)->setRight(0.25)
            ->setTop(0.50)->setBottom(0.50);
    }

    public function getAvailableColumns(): array
    {
        return $this->columnConfig;
    }

    /**
     * Optimized 2-stage batch import inside a single transaction:
     *   Stage 1: Insert employees into employee_master (collect generated emp_ids)
     *   Stage 2: Chunked bulk INSERT into employee_basic_rate & employment_history
     *
     * Avoids N+1 Eloquent/Auditable queries during large imports.
     */
    public function importEmployees(array $validatedRows, ?int $entryBy = null): int
    {
        if (empty($validatedRows)) {
            return 0;
        }

        $now = now();
        $today = $now->format('Y-m-d');
        $inactiveStatuses = ['T', 'W', 'X', 'Y', 'Z'];

        $basicRateRows = [];
        $historyRows = [];
        $imported = 0;

        DB::transaction(function () use (
            $validatedRows,
            $entryBy,
            $now,
            $today,
            $inactiveStatuses,
            &$basicRateRows,
            &$historyRows,
            &$imported
        ) {
            // Stage 1: Insert employees first
            foreach ($validatedRows as $item) {
                $payload = $item['payload'];
                $record = $item['record'];
                $clientName = (string) ($item['client_name'] ?? '');

                $employeeRow = $payload;
                if (array_key_exists('agency_fee', $employeeRow)) {
                    $employeeRow['agency_fee'] = $this->toNullableNumber($employeeRow['agency_fee']);
                }
                $employeeRow['created_at'] = $now;
                $employeeRow['updated_at'] = $now;

                $empId = (int) DB::table('employee_master')->insertGetId($employeeRow);

                // Queue basic rate for Stage 2 bulk insert
                if (
                    !empty($record['rate_basis']) ||
                    !empty($record['daily_rate']) ||
                    !empty($record['monthly_rate']) ||
                    !empty($record['hourly_rate'])
                ) {
                    $empStatusCode = strtoupper(trim((string) ($payload['employment_status'] ?? '')));
                    $isInactive = in_array($empStatusCode, $inactiveStatuses, true);

                    $basicRateRows[] = [
                        'emp_id'          => $empId,
                        'rate_basis'      => $record['rate_basis'] ?? 'Daily',
                        'daily_rate'      => $this->toNullableNumber($record['daily_rate'] ?? null),
                        'monthly_rate'    => $this->toNullableNumber($record['monthly_rate'] ?? null),
                        'hourly_rate'     => $this->toNullableNumber($record['hourly_rate'] ?? null),
                        'effective_date'  => $today,
                        'employee_status' => $isInactive ? 0 : 1,
                    ];
                }

                // Queue employment history for Stage 2 bulk insert
                if (!empty($payload['client_id'])) {
                    $historyRows[] = [
                        'emp_id'         => $empId,
                        'client_id'      => (int) $payload['client_id'],
                        'client_name'    => $clientName,
                        'position'       => $payload['position'] ?? null,
                        'start_contract' => $payload['start_contract'] ?? null,
                        'end_contract'   => $payload['end_contract'] ?? null,
                        'entry_by'       => $entryBy,
                        'created_at'     => $now,
                        'updated_at'     => $now,
                    ];
                }

                $imported++;
            }

            // Stage 2: Bulk insert basic rates and employment history in chunks
            foreach (array_chunk($basicRateRows, 500) as $chunk) {
                DB::table('employee_basic_rate')->insert($chunk);
            }

            foreach (array_chunk($historyRows, 500) as $chunk) {
                DB::table('employment_history')->insert($chunk);
            }

            // Single summary audit log for the batch instead of N per-row audit writes
            AuditLog::record(
                action: 'created',
                model: 'EmployeeMaster',
                modelId: null,
                description: "Batch imported {$imported} employee(s) with employment history",
                newValues: [
                    'imported_count'           => $imported,
                    'basic_rates_count'        => count($basicRateRows),
                    'employment_history_count' => count($historyRows),
                ],
            );
        });

        PayrollDashboardService::invalidatePendingEmployeesCache();

        return $imported;
    }

    private function toNullableNumber(mixed $value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }

        $clean = str_replace([',', '₱', ' '], '', (string) $value);
        return is_numeric($clean) ? round((float) $clean, 2) : null;
    }
}