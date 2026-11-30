<?php

namespace App\Services\Payroll;

use App\Models\EmployeeMaster;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;

class EmployeeBatchExportService
{
    /**
     * Whitelisted export columns.
     * Ang key ang ginagamit ng Step 2 column selection.
     */
    private array $columnConfig = [
        'emp_id' => ['label' => 'Employee ID', 'type' => 'text', 'width' => 15],

        'client_name' => ['label' => 'Client', 'type' => 'text', 'width' => 25],

        'client_id' => ['label' => 'Client ID', 'type' => 'text', 'width' => 15],
        'legacy_client_id' => ['label' => 'Legacy Client ID', 'type' => 'text', 'width' => 18],
        'contact_no' => ['label' => 'Contact Number', 'type' => 'text', 'width' => 18],
        'badge_no' => ['label' => 'Badge Number', 'type' => 'text', 'width' => 16],
        'nickname' => ['label' => 'Nickname', 'type' => 'text', 'width' => 18],
        'last_name' => ['label' => 'Last Name', 'type' => 'text', 'width' => 20],
        'first_name' => ['label' => 'First Name', 'type' => 'text', 'width' => 20],
        'middle_name' => ['label' => 'Middle Name', 'type' => 'text', 'width' => 20],
        'suffix_name' => ['label' => 'Suffix', 'type' => 'text', 'width' => 12],

        'birth_date' => ['label' => 'Birth Date', 'type' => 'date', 'width' => 15],
        'birth_place' => ['label' => 'Birth Place', 'type' => 'text', 'width' => 25],
        'citizenship' => ['label' => 'Citizenship', 'type' => 'text', 'width' => 18],
        'gender' => ['label' => 'Gender', 'type' => 'text', 'width' => 12],
        'civil_status' => ['label' => 'Civil Status', 'type' => 'text', 'width' => 15],
        'weight' => ['label' => 'Weight', 'type' => 'number', 'width' => 12],
        'height' => ['label' => 'Height', 'type' => 'number', 'width' => 12],
        'religion' => ['label' => 'Religion', 'type' => 'text', 'width' => 20],

        'house_no' => ['label' => 'House Number', 'type' => 'text', 'width' => 15],
        'street' => ['label' => 'Street', 'type' => 'text', 'width' => 25],
        'barangay' => ['label' => 'Barangay', 'type' => 'text', 'width' => 20],
        'district' => ['label' => 'District', 'type' => 'text', 'width' => 20],
        'city' => ['label' => 'City', 'type' => 'text', 'width' => 20],
        'town' => ['label' => 'Town', 'type' => 'text', 'width' => 20],

        'contact' => ['label' => 'Contact', 'type' => 'text', 'width' => 18],
        'phone' => ['label' => 'Phone', 'type' => 'text', 'width' => 18],

        'primary_education' => ['label' => 'Primary Education', 'type' => 'text', 'width' => 25],
        'secondary_education' => ['label' => 'Secondary Education', 'type' => 'text', 'width' => 25],
        'college' => ['label' => 'College', 'type' => 'text', 'width' => 25],
        'degree' => ['label' => 'Degree', 'type' => 'text', 'width' => 25],
        'major' => ['label' => 'Major', 'type' => 'text', 'width' => 25],
        'post_grad' => ['label' => 'Post Graduate', 'type' => 'text', 'width' => 25],
        'course' => ['label' => 'Course', 'type' => 'text', 'width' => 25],

        'sss_no' => ['label' => 'SSS Number', 'type' => 'text', 'width' => 20],
        'philhealth_no' => ['label' => 'PhilHealth Number', 'type' => 'text', 'width' => 22],
        'pagibig_no' => ['label' => 'Pag-IBIG Number', 'type' => 'text', 'width' => 22],
        'tin_no' => ['label' => 'TIN Number', 'type' => 'text', 'width' => 20],

        'employment_status' => ['label' => 'Employment Status', 'type' => 'text', 'width' => 22],
        'remarks' => ['label' => 'Remarks', 'type' => 'text', 'width' => 35],
        'position' => ['label' => 'Position', 'type' => 'text', 'width' => 25],
        'branch' => ['label' => 'Branch', 'type' => 'text', 'width' => 22],
        'department' => ['label' => 'Department', 'type' => 'text', 'width' => 22],

        'date_hired' => ['label' => 'Date Hired', 'type' => 'date', 'width' => 15],
        'date_resigned' => ['label' => 'Date Resigned', 'type' => 'date', 'width' => 15],
        'start_contract' => ['label' => 'Start Contract', 'type' => 'date', 'width' => 17],
        'end_contract' => ['label' => 'End Contract', 'type' => 'date', 'width' => 17],
        'month_no' => ['label' => 'Month Number', 'type' => 'number', 'width' => 15],
        'date_reg' => ['label' => 'Regularization Date', 'type' => 'date', 'width' => 20],
        'date_prob' => ['label' => 'Probation Date', 'type' => 'date', 'width' => 17],

        'insurance_no' => ['label' => 'Insurance Number', 'type' => 'text', 'width' => 20],
        'agency_fee' => ['label' => 'Agency Fee', 'type' => 'number', 'width' => 15],
        'agency' => ['label' => 'Agency', 'type' => 'text', 'width' => 25],
        'account_no' => ['label' => 'Account Number', 'type' => 'text', 'width' => 22],

        'expanded_tax' => ['label' => 'Expanded Tax', 'type' => 'number', 'width' => 15],
        'allowance' => ['label' => 'Allowance', 'type' => 'number', 'width' => 15],
        'with_ecol' => ['label' => 'With ECOLA', 'type' => 'boolean', 'width' => 15],

        'profile_photo' => ['label' => 'Profile Photo', 'type' => 'text', 'width' => 30],
        'status' => ['label' => 'Status', 'type' => 'text', 'width' => 15],

        'active_basic_rate' => ['label' => 'Active Basic Rate', 'type' => 'text', 'width' => 40],
    ];

    /**
     * Generate Excel spreadsheet based on selected employees and columns.
     *
     * @param array $employeeIds Selected employee IDs
     * @param array $requestedColumns Selected column keys from Step 2
     */
    public function generateSpreadsheet(
        array $employeeIds,
        array $requestedColumns
    ): Spreadsheet {
        $employeeIds = array_values(array_unique(array_filter(
            array_map('intval', $employeeIds),
            fn ($id) => $id > 0
        )));

        if (empty($employeeIds)) {
            throw new \InvalidArgumentException(
                'Please select at least one employee to export.'
            );
        }

        // Only allow configured columns.
        $selectedColumns = array_values(array_unique(array_filter(
            $requestedColumns,
            fn ($column) =>
                is_string($column) &&
                array_key_exists($column, $this->columnConfig)
        )));

        if (empty($selectedColumns)) {
            throw new \InvalidArgumentException(
                'Please select at least one column to export.'
            );
        }

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();

        $sheet->setTitle('Employee Information');
        $sheet->setShowGridlines(false);

        // Report title
        $sheet->setCellValue('A1', 'EMPLOYEE INFORMATION');
        $sheet->getStyle('A1')->getFont()
            ->setName('Arial')
            ->setSize(16)
            ->setBold(true);

        $sheet->setCellValue('A2', 'Generated: ' . now()->format('M d, Y h:i A'));
        $sheet->getStyle('A2')->getFont()
            ->setName('Arial')
            ->setSize(9);

        $sheet->setCellValue(
            'A3',
            'Total Selected Employees: ' . count($employeeIds)
        );

        $sheet->getStyle('A3')->getFont()
            ->setName('Arial')
            ->setSize(10)
            ->setBold(true);

        // Dynamic column headers.
        $headerRow = 5;
        $dataStartRow = 6;

        foreach ($selectedColumns as $index => $key) {
            $columnLetter = Coordinate::stringFromColumnIndex($index + 1);
            $config = $this->columnConfig[$key];

            $sheet->setCellValue(
                "{$columnLetter}{$headerRow}",
                $config['label']
            );

            $sheet->getColumnDimension($columnLetter)
                ->setWidth($config['width']);
        }

        $lastColumn = Coordinate::stringFromColumnIndex(
            count($selectedColumns)
        );

        $headerRange = "A{$headerRow}:{$lastColumn}{$headerRow}";

        $sheet->getStyle($headerRange)->getFont()
            ->setName('Arial')
            ->setSize(10)
            ->setBold(true);

        $sheet->getStyle($headerRange)->getFill()
            ->setFillType(Fill::FILL_SOLID)
            ->getStartColor()
            ->setARGB('FFD3D3D3');

        $sheet->getStyle($headerRange)->getAlignment()
            ->setHorizontal(Alignment::HORIZONTAL_CENTER)
            ->setVertical(Alignment::VERTICAL_CENTER)
            ->setWrapText(true);

        $sheet->getStyle($headerRange)->getBorders()
            ->getAllBorders()
            ->setBorderStyle(Border::BORDER_THIN);

        $sheet->getRowDimension($headerRow)->setRowHeight(30);

        // Query only selected employees.
        $query = EmployeeMaster::query()
            ->with([
                'client',
                'basicRates' => function ($rateQuery) {
                    $rateQuery
                        ->where('employee_status', 1)
                        ->orderByDesc('effective_date');
                },
            ])
            ->whereIn('emp_id', $employeeIds)
            ->orderBy('emp_id');

        $rowNumber = $dataStartRow;

        // Process employees in chunks to reduce memory usage.
        $query->chunkById(500, function ($employees) use (
            $sheet,
            $selectedColumns,
            &$rowNumber
        ) {
            foreach ($employees as $employee) {
                foreach ($selectedColumns as $index => $key) {
                    $columnLetter = Coordinate::stringFromColumnIndex(
                        $index + 1
                    );

                    $config = $this->columnConfig[$key];

                    $value = $this->extractValue($employee, $key);

                    $cell = "{$columnLetter}{$rowNumber}";

                    if ($config['type'] === 'text' || $config['type'] === 'date') {
                        $sheet->setCellValueExplicit(
                            $cell,
                            (string) $value,
                            DataType::TYPE_STRING
                        );
                    } elseif ($config['type'] === 'boolean') {
                        $sheet->setCellValueExplicit(
                            $cell,
                            (string) $value,
                            DataType::TYPE_STRING
                        );
                    } else {
                        $sheet->setCellValue(
                            $cell,
                            is_numeric($value) ? (float) $value : 0
                        );
                    }
                }

                $rowNumber++;
            }
        }, 'emp_id');

        $lastDataRow = $rowNumber - 1;

        if ($lastDataRow >= $dataStartRow) {
            $dataRange = "A{$dataStartRow}:{$lastColumn}{$lastDataRow}";

            $sheet->getStyle($dataRange)->getFont()
                ->setName('Arial')
                ->setSize(10);

            $sheet->getStyle($dataRange)->getBorders()
                ->getAllBorders()
                ->setBorderStyle(Border::BORDER_THIN);

            // Number formatting.
            foreach ($selectedColumns as $index => $key) {
                $columnLetter = Coordinate::stringFromColumnIndex($index + 1);
                $type = $this->columnConfig[$key]['type'];

                if ($type === 'number') {
                    $sheet->getStyle(
                        "{$columnLetter}{$dataStartRow}:{$columnLetter}{$lastDataRow}"
                    )->getNumberFormat()
                        ->setFormatCode('#,##0.00;(#,##0.00)');
                }
            }

            // Enable filter and freeze header.
            $sheet->setAutoFilter(
                "A{$headerRow}:{$lastColumn}{$lastDataRow}"
            );

            $sheet->freezePane('A6');
        }

        // Landscape print setup.
        $sheet->getPageSetup()
            ->setOrientation(
                \PhpOffice\PhpSpreadsheet\Worksheet\PageSetup::ORIENTATION_LANDSCAPE
            );

        $sheet->getPageSetup()->setFitToWidth(1);
        $sheet->getPageSetup()->setFitToHeight(0);

        $sheet->getPageSetup()->setPrintArea(
            "A1:{$lastColumn}" . max($lastDataRow, $headerRow)
        );

        $sheet->getPageMargins()
            ->setLeft(0.25)
            ->setRight(0.25)
            ->setTop(0.50)
            ->setBottom(0.50);

        return $spreadsheet;
    }

    /**
     * Extract employee field value.
     */
    private function extractValue(
        EmployeeMaster $employee,
        string $key
    ): mixed {
        if ($key === 'emp_id') {
            return (string) $employee->emp_id;
        }

        if ($key === 'client_name') {
            return $employee->client->client_name ?? '';
        }

        if ($key === 'active_basic_rate') {
            return $this->formatBasicRate($employee);
        }

        $value = $employee->getAttribute($key);

        if ($value === null) {
            return '';
        }

        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d');
        }

        if (is_bool($value)) {
            return $value ? 'Yes' : 'No';
        }

        if (is_array($value) || is_object($value)) {
            return json_encode(
                $value,
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
            );
        }

        return $value;
    }

    /**
     * Format active basic rate details.
     *
     * Uses the latest active basic rate record.
     */
    private function formatBasicRate(EmployeeMaster $employee): string
    {
        $rate = $employee->basicRates->first();

        if (!$rate) {
            return '';
        }

        $details = [];

        if ($rate->rate_basis !== null) {
            $details[] = 'Basis: ' . $rate->rate_basis;
        }

        if ($rate->monthly_rate !== null) {
            $details[] = 'Monthly: ' . number_format(
                (float) $rate->monthly_rate,
                2
            );
        }

        if ($rate->daily_rate !== null) {
            $details[] = 'Daily: ' . number_format(
                (float) $rate->daily_rate,
                2
            );
        }

        if ($rate->hourly_rate !== null) {
            $details[] = 'Hourly: ' . number_format(
                (float) $rate->hourly_rate,
                2
            );
        }

        if ($rate->effective_date !== null) {
            $date = $rate->effective_date instanceof \DateTimeInterface
                ? $rate->effective_date->format('Y-m-d')
                : $rate->effective_date;

            $details[] = 'Effective: ' . $date;
        }

        return implode(' | ', $details);
    }

    /**
     * Return available export columns.
     * Useful if you want to generate the Step 2 column list from PHP.
     */
    public function getAvailableColumns(): array
    {
        return $this->columnConfig;
    }
}
