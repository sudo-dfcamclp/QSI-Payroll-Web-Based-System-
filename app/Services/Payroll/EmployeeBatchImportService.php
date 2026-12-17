<?php

namespace App\Services\Payroll;

use App\Models\EmployeeMaster;
use App\Models\ClientMaster;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;

class EmployeeBatchImportService
{
    /** How many extra blank bordered rows to show below the pre-filled rows. */
    private const BLANK_ROWS_PADDING = 50;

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
        'agency'             => ['label' => 'Agency',              'type' => 'text',   'width' => 25, 'required' => false],
        'agency_fee'         => ['label' => 'Agency Fee',          'type' => 'number', 'width' => 15, 'required' => false],
        'remarks'            => ['label' => 'Remarks',             'type' => 'text',   'width' => 35, 'required' => false],
    ];

    /**
     * Generate import template with pre-filled client_id + client_name.
     *
     * @param array $clientIds Selected client IDs. Empty = All Active Clients.
     */
    public function generateTemplate(array $clientIds = []): Spreadsheet
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Employee Import Template');

        // ✅ Show real gridlines so every row/column box is visible,
        //    even beyond the bordered data block.
        $sheet->setShowGridlines(true);

        // Title block
        $sheet->setCellValue('A1', 'EMPLOYEE IMPORT TEMPLATE');
        $sheet->getStyle('A1')->getFont()
            ->setName('Arial')->setSize(16)->setBold(true);

        $sheet->setCellValue('A2', 'Generated: ' . now()->format('M d, Y h:i A'));
        $sheet->getStyle('A2')->getFont()->setName('Arial')->setSize(9);

        // Instructions
        $sheet->setCellValue('A3', 'Instructions:');
        $sheet->getStyle('A3')->getFont()->setName('Arial')->setSize(10)->setBold(true);

        $instructions = [
            '1. Do not change the Client ID column — it is pre-filled based on the client(s) you selected.',
            '2. You may type the Client Name — but the system uses Client ID to match the correct client.',
            '3. Columns marked with * are required.',
            '4. Dates must be in YYYY-MM-DD format (e.g., 2026-01-15).',
            '5. Leave optional columns blank if not applicable.',
            '6. Rows with missing required fields will be skipped.',
            '7. Duplicate employee_num will be skipped.',
        ];

        $row = 4;
        foreach ($instructions as $line) {
            $sheet->setCellValue("A{$row}", $line);
            $sheet->getStyle("A{$row}")->getFont()->setName('Arial')->setSize(9);
            $row++;
        }

        // Header row
        $headerRow = $row + 1;
        $dataStartRow = $headerRow + 1;

        // ✅ FIX: iterate with numeric index — $index was previously a string key
        $columnIndex = 0;
        foreach ($this->columnConfig as $key => $config) {
            $columnLetter = Coordinate::stringFromColumnIndex($columnIndex + 1);

            $label = $config['label'];
            if ($config['required']) {
                $label .= ' *';
            }

            $sheet->setCellValue("{$columnLetter}{$headerRow}", $label);
            $sheet->getColumnDimension($columnLetter)->setWidth($config['width']);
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

        // ✅ Resolve client_id / client_name column letters once
        $columnKeys = array_keys($this->columnConfig);
        $clientIdIndex = array_search('client_id', $columnKeys, true);
        $clientNameIndex = array_search('client_name', $columnKeys, true);

        $clientIdCol = Coordinate::stringFromColumnIndex($clientIdIndex + 1);
        $clientNameCol = Coordinate::stringFromColumnIndex($clientNameIndex + 1);

        $currentRow = $dataStartRow;

        foreach ($clients as $client) {
            for ($i = 0; $i < 3; $i++) {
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
        }

        // Last row that has pre-filled data
        $lastPrefilledRow = $currentRow - 1;

        // ✅ Extend the bordered block with blank rows so the user sees
        //    a full table (column/row boxes) instead of an empty canvas.
        $lastDataRow = max($lastPrefilledRow, $dataStartRow) + self::BLANK_ROWS_PADDING;

        // Font + borders for the entire data block (pre-filled + blank)
        $dataRange = "A{$dataStartRow}:{$lastColumn}{$lastDataRow}";
        $sheet->getStyle($dataRange)->getFont()->setName('Arial')->setSize(10);
        $sheet->getStyle($dataRange)->getBorders()
            ->getAllBorders()->setBorderStyle(Border::BORDER_THIN);

        // Pre-filled rows: light blue fill + italic blue text (reference only)
        if ($lastPrefilledRow >= $dataStartRow) {
            $prefillRange = "{$clientIdCol}{$dataStartRow}:{$clientNameCol}{$lastPrefilledRow}";
            $sheet->getStyle($prefillRange)->getFill()
                ->setFillType(Fill::FILL_SOLID)
                ->getStartColor()->setARGB('FFE8F4FD');

            $sheet->getStyle($prefillRange)->getFont()
                ->setItalic(true)
                ->getColor()->setARGB('FF1E40AF');
        }

        // Blank rows below pre-filled: white fill so boxes look clean
        if ($lastDataRow > $lastPrefilledRow) {
            $blankRange = "A" . ($lastPrefilledRow + 1) . ":{$lastColumn}{$lastDataRow}";
            $sheet->getStyle($blankRange)->getFill()
                ->setFillType(Fill::FILL_SOLID)
                ->getStartColor()->setARGB('FFFFFFFF');
        }

        $sheet->freezePane("A{$dataStartRow}");

        $sheet->getPageSetup()
            ->setOrientation(\PhpOffice\PhpSpreadsheet\Worksheet\PageSetup::ORIENTATION_LANDSCAPE);
        $sheet->getPageSetup()->setFitToWidth(1);
        $sheet->getPageSetup()->setFitToHeight(0);

        $sheet->getPageMargins()
            ->setLeft(0.25)->setRight(0.25)
            ->setTop(0.50)->setBottom(0.50);

        return $spreadsheet;
    }

    public function getAvailableColumns(): array
    {
        return $this->columnConfig;
    }
}