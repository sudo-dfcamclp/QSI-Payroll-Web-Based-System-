<?php

namespace App\Services\Payroll;

use App\Models\EmployeePayroll;
use App\Models\ClientMaster;
use App\Models\PayrollPeriod;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Cell\DataType;

class PayrollReportService
{
    private array $columnConfig = [
        ['key' => 'cellphone',          'h1' => 'Cellphone',        'h2' => 'Number',       'type' => 'text',   'width' => 13, 'total' => false],
        ['key' => 'employee_name',      'h1' => 'Employee',         'h2' => 'Name',         'type' => 'text',   'width' => 17, 'total' => false],
        ['key' => 'tax_status',         'h1' => 'Tax',              'h2' => 'Status',       'type' => 'text',   'width' => 5,  'total' => false],
        ['key' => 'daily_rate',         'h1' => 'Daily',            'h2' => 'Rate',         'type' => 'money',  'width' => 8,  'total' => true],
        ['key' => 'reg_days',           'h1' => 'Reg.',             'h2' => 'Days',         'type' => 'money',  'width' => 5,  'total' => true],
        ['key' => 'basic_pay',          'h1' => 'This Pay',         'h2' => 'Period',       'type' => 'money',  'width' => 8,  'total' => true],
        ['key' => 'absent_deduction',   'h1' => 'Absent',           'h2' => 'Deduction',    'type' => 'money',  'width' => 8,  'total' => true],
        ['key' => 'tardiness_hours',    'h1' => 'Tardiness',        'h2' => 'Hours',        'type' => 'number', 'width' => 8,  'total' => true],
        ['key' => 'tardiness_deduction','h1' => 'Tardiness',        'h2' => 'Deduction',    'type' => 'money',  'width' => 8,  'total' => true],
        ['key' => 'reg_ot_hours',       'h1' => 'Reg OT',           'h2' => 'Hours',        'type' => 'number', 'width' => 6,  'total' => true],
        ['key' => 'reg_ot_amount',      'h1' => 'Reg OT',           'h2' => 'Amount',       'type' => 'money',  'width' => 6,  'total' => true],
        ['key' => 'night_diff_hours',   'h1' => 'Night Diff',       'h2' => 'Hours',        'type' => 'number', 'width' => 8,  'total' => true],
        ['key' => 'night_diff_amount',  'h1' => 'Night Diff',       'h2' => 'Amount',       'type' => 'money',  'width' => 8,  'total' => true],
        ['key' => 'rest_day_hours',     'h1' => 'Rest Day',         'h2' => 'Hours',        'type' => 'number', 'width' => 8,  'total' => true],
        ['key' => 'rest_day_amount',    'h1' => 'Rest Day',         'h2' => 'Amount',       'type' => 'money',  'width' => 8,  'total' => true],
        ['key' => 'rest_day_ot_hours',  'h1' => 'Rest Day OT',      'h2' => 'Hours',        'type' => 'number', 'width' => 8,  'total' => true],
        ['key' => 'rest_day_ot_amount', 'h1' => 'Rest Day OT',      'h2' => 'Amount',       'type' => 'money',  'width' => 8,  'total' => true],
        ['key' => 'spl_hol_hours',      'h1' => 'Spl Hol.',         'h2' => 'Hours',        'type' => 'number', 'width' => 8,  'total' => true],
        ['key' => 'spl_hol_amount',     'h1' => 'Spl Hol.',         'h2' => 'Amount',       'type' => 'money',  'width' => 8,  'total' => true],
        ['key' => 'spl_hol_ot_hours',   'h1' => 'Spl Hol. OT',      'h2' => 'Hours',        'type' => 'number', 'width' => 8,  'total' => true],
        ['key' => 'spl_hol_ot_amount',  'h1' => 'Spl Hol. OT',      'h2' => 'Amount',       'type' => 'money',  'width' => 8,  'total' => true],
        ['key' => 'spl_hol_rd_hours',   'h1' => 'Spl Hol. RD',      'h2' => 'Hours',        'type' => 'number', 'width' => 8,  'total' => true],
        ['key' => 'spl_hol_rd_amount',  'h1' => 'Spl Hol. RD',      'h2' => 'Amount',       'type' => 'money',  'width' => 8,  'total' => true],
        ['key' => 'spl_hol_rd_ot_hours','h1' => 'Spl Hol. RD OT',   'h2' => 'Hours',        'type' => 'number', 'width' => 8,  'total' => true],
        ['key' => 'spl_hol_rd_ot_amt',  'h1' => 'Spl Hol. RD OT',   'h2' => 'Amount',       'type' => 'money',  'width' => 8,  'total' => true],
        ['key' => 'lgl_hol_hours',      'h1' => 'Lgl Hol.',         'h2' => 'Hours',        'type' => 'number', 'width' => 8,  'total' => true],
        ['key' => 'lgl_hol_amount',     'h1' => 'Lgl Hol.',         'h2' => 'Amount',       'type' => 'money',  'width' => 8,  'total' => true],
        ['key' => 'lgl_hol_ot_hours',   'h1' => 'Lgl Hol. OT',      'h2' => 'Hours',        'type' => 'number', 'width' => 8,  'total' => true],
        ['key' => 'lgl_hol_ot_amount',  'h1' => 'Lgl Hol. OT',      'h2' => 'Amount',       'type' => 'money',  'width' => 8,  'total' => true],
        ['key' => 'lgl_hol_rd_hours',   'h1' => 'Lgl Hol. RD',      'h2' => 'Hours',        'type' => 'number', 'width' => 8,  'total' => true],
        ['key' => 'lgl_hol_rd_amount',  'h1' => 'Lgl Hol. RD',      'h2' => 'Amount',       'type' => 'money',  'width' => 8,  'total' => true],
        ['key' => 'lgl_hol_rd_ot_hrs',  'h1' => 'Lgl Hol. RD OT',   'h2' => 'Hours',        'type' => 'number', 'width' => 8,  'total' => true],
        ['key' => 'lgl_hol_rd_ot_amt',  'h1' => 'Lgl Hol. RD OT',   'h2' => 'Amount',       'type' => 'money',  'width' => 8,  'total' => true],

        // ============================================================
        // NEW: Night differential / premium combinations (PAY / AMOUNT ONLY)
        // ============================================================
        ['key' => 'lgl_hol_nd_amount',        'h1' => 'Lgl Hol. ND',       'h2' => 'Amount', 'type' => 'money', 'width' => 8, 'total' => true], // LH ND
        ['key' => 'spl_hol_nd_amount',        'h1' => 'Spl Hol. ND',       'h2' => 'Amount', 'type' => 'money', 'width' => 8, 'total' => true], // SH ND
        ['key' => 'rest_day_nd_ot_amount',    'h1' => 'Rest Day ND OT',    'h2' => 'Amount', 'type' => 'money', 'width' => 8, 'total' => true], // WDO ND OT
        ['key' => 'rest_day_nd_amount',       'h1' => 'Rest Day ND',       'h2' => 'Amount', 'type' => 'money', 'width' => 8, 'total' => true], // WDO ND
        ['key' => 'nd_ot_amount',             'h1' => 'ND OT',             'h2' => 'Amount', 'type' => 'money', 'width' => 8, 'total' => true], // ND OT
        ['key' => 'spl_hol_rd_nd_amount',     'h1' => 'Spl Hol. RD ND',    'h2' => 'Amount', 'type' => 'money', 'width' => 8, 'total' => true], // SH WDO ND
        ['key' => 'lgl_hol_rd_nd_amount',     'h1' => 'Lgl Hol. RD ND',    'h2' => 'Amount', 'type' => 'money', 'width' => 8, 'total' => true], // LH WDO ND
        ['key' => 'spl_hol_nd_ot_amount',     'h1' => 'Spl Hol. ND OT',    'h2' => 'Amount', 'type' => 'money', 'width' => 8, 'total' => true], // SH NDOT

        ['key' => 'allowance',          'h1' => 'Allowance',        'h2' => '',             'type' => 'money',  'width' => 8,  'total' => true],
        ['key' => 'load_allowance',     'h1' => 'Load',             'h2' => 'Allowance',    'type' => 'money',  'width' => 8,  'total' => true],
        ['key' => 'meal_allowance',     'h1' => 'Meal',             'h2' => 'Allowance',    'type' => 'money',  'width' => 8,  'total' => true],
        ['key' => 'transpo_allowance',  'h1' => 'Transpo',          'h2' => 'Allowance',    'type' => 'money',  'width' => 8,  'total' => true],
        ['key' => 'salary_adjustment',  'h1' => 'Salary',           'h2' => 'Adjustment',   'type' => 'money',  'width' => 8,  'total' => true],
        ['key' => 'incentive_amount',   'h1' => 'Incentive',        'h2' => 'Amount',       'type' => 'money',  'width' => 8,  'total' => true],

        // ✅ SIL and Commission (encode only)
        ['key' => 'sil_pay',            'h1' => 'SIL',              'h2' => 'Pay',          'type' => 'money',  'width' => 8,  'total' => true],
        ['key' => 'commission_pay',     'h1' => 'Commission',       'h2' => 'Pay',          'type' => 'money',  'width' => 10, 'total' => true],
        ['key' => 'cover_up_pay',       'h1' => 'Cover Up',         'h2' => 'Pay',          'type' => 'money',  'width' => 10, 'total' => true],

        ['key' => 'ecola_payment',      'h1' => 'E-cola/Allow.',    'h2' => 'Payment',      'type' => 'money',  'width' => 10, 'total' => true],
        ['key' => 'gross_pay',          'h1' => 'GROSS PAY',        'h2' => '',             'type' => 'money',  'width' => 9,  'total' => true],

        // ✅ TAX: Taxable Income (Gross - SSS - PhilHealth - Pag-ibig EE) at Withholding Tax
        ['key' => 'taxable_income_calc','h1' => 'Taxable',          'h2' => 'Income',       'type' => 'formula','width' => 10, 'total' => true],
        ['key' => 'wtax_amount',        'h1' => 'Withholding',      'h2' => 'Tax',          'type' => 'money',  'width' => 10, 'total' => true],

        ['key' => 'sss_ee',             'h1' => '',                 'h2' => 'SSS',          'type' => 'money',  'width' => 6,  'total' => true, 'group' => 'mandatory'],
        ['key' => 'philhealth_ee',      'h1' => '',                 'h2' => 'PhilHealth',   'type' => 'money',  'width' => 7,  'total' => true, 'group' => 'mandatory'],
        ['key' => 'pagibig_ee',         'h1' => '',                 'h2' => 'Pag-ibig',     'type' => 'money',  'width' => 6,  'total' => true, 'group' => 'mandatory'],
        ['key' => 'auto_savings',       'h1' => 'Auto',             'h2' => 'Savings',      'type' => 'money',  'width' => 7,  'total' => true],
        ['key' => 'placement_fee',      'h1' => 'Placement',        'h2' => 'Fee',          'type' => 'money',  'width' => 7,  'total' => true],
        ['key' => 'misc_fee',           'h1' => 'Misc.',            'h2' => 'Fee',          'type' => 'money',  'width' => 7,  'total' => true],
        ['key' => 'atm_card',           'h1' => 'ATM',              'h2' => 'Card',         'type' => 'money',  'width' => 7,  'total' => true],
        ['key' => 'insurance',          'h1' => 'Insurance',        'h2' => '',             'type' => 'money',  'width' => 7,  'total' => true],
        ['key' => 'courier_bill',       'h1' => 'Courier',          'h2' => 'Bill',         'type' => 'money',  'width' => 8,  'total' => true],
        ['key' => 'electrical_bill',    'h1' => 'Electrical',       'h2' => 'Bill',         'type' => 'money',  'width' => 8,  'total' => true],
        ['key' => 'water_bill',         'h1' => 'Water',            'h2' => 'Bill',         'type' => 'money',  'width' => 8,  'total' => true],
        ['key' => 'uniform_charges',    'h1' => 'Uniform',          'h2' => 'Charges',      'type' => 'money',  'width' => 7,  'total' => true],
        ['key' => 'medical',            'h1' => 'Medical',          'h2' => '',             'type' => 'money',  'width' => 7,  'total' => true],
        ['key' => 'staff_house',        'h1' => 'Staff',            'h2' => 'House',        'type' => 'money',  'width' => 8,  'total' => true],
        ['key' => 'canteen',            'h1' => 'Canteen',          'h2' => '',             'type' => 'money',  'width' => 8,  'total' => true],
        ['key' => 'meal',               'h1' => 'Meal',             'h2' => '',             'type' => 'money',  'width' => 8,  'total' => true],
        ['key' => 'rice_loan',          'h1' => 'Rice',             'h2' => 'Loan',         'type' => 'money',  'width' => 8,  'total' => true],
        ['key' => 'salary_loan',        'h1' => 'Salary',           'h2' => 'Loan',         'type' => 'money',  'width' => 7,  'total' => true],
        ['key' => 'sss_loan',           'h1' => 'SSS',              'h2' => 'Loan',         'type' => 'money',  'width' => 7,  'total' => true],
        ['key' => 'pbig_loan',          'h1' => 'PBIG',             'h2' => 'Loan',         'type' => 'money',  'width' => 7,  'total' => true],
        ['key' => 'vale_loan',          'h1' => 'Vale',             'h2' => 'Loan',         'type' => 'money',  'width' => 7,  'total' => true],
        ['key' => 'over_under_pay',     'h1' => 'Over/Under',       'h2' => 'Pay',          'type' => 'money',  'width' => 8,  'total' => true],
        ['key' => 'adjustment_audit',   'h1' => 'Adjustment',       'h2' => 'Audit',        'type' => 'money',  'width' => 8,  'total' => true],
        ['key' => 'variances',          'h1' => 'Variances',        'h2' => '',             'type' => 'money',  'width' => 8,  'total' => true],
        ['key' => 'other_ded',          'h1' => 'Other',            'h2' => 'Ded.',         'type' => 'money',  'width' => 8,  'total' => true],
        ['key' => 'sss_calamity',       'h1' => 'SSS',              'h2' => 'Calamity',     'type' => 'money',  'width' => 9,  'total' => true],
        ['key' => 'pbig_calamity',      'h1' => 'PBIG',             'h2' => 'Calamity',     'type' => 'money',  'width' => 9,  'total' => true],
        ['key' => 'total_deduction',    'h1' => 'TOTAL',            'h2' => 'Deduction',    'type' => 'money',  'width' => 16, 'total' => true],
        ['key' => 'net_pay',            'h1' => 'NET PAY',          'h2' => '',             'type' => 'money',  'width' => 9,  'total' => true],
        ['key' => 'account_no',         'h1' => 'Account',          'h2' => 'Number',       'type' => 'text',   'width' => 18, 'total' => false],
        ['key' => 'month13_payment',    'h1' => '13thMonth',        'h2' => 'Payment',      'type' => 'money',  'width' => 7,  'total' => true],
        ['key' => 'sss_er',             'h1' => '',                 'h2' => 'SSS',          'type' => 'money',  'width' => 7,  'total' => true, 'group' => 'employer'],
        ['key' => 'ec_er',              'h1' => '',                 'h2' => 'EC',           'type' => 'money',  'width' => 7,  'total' => true, 'group' => 'employer'],
        ['key' => 'philhealth_er',      'h1' => '',                 'h2' => 'PhilHealth',   'type' => 'money',  'width' => 8,  'total' => true, 'group' => 'employer'],
        ['key' => 'pagibig_er',         'h1' => '',                 'h2' => 'Pag-ibig',     'type' => 'money',  'width' => 8,  'total' => true, 'group' => 'employer'],
        ['key' => 'agency_charge',      'h1' => 'TOTAL',            'h2' => 'Charges',      'type' => 'money',  'width' => 13, 'total' => true],
        ['key' => 'total_charges_calc', 'h1' => 'TOTAL',            'h2' => 'Charges',      'type' => 'formula','width' => 13, 'total' => false],
        ['key' => 'gross_billing_calc', 'h1' => 'GROSS',            'h2' => 'BILLING',      'type' => 'formula','width' => 13, 'total' => false],
        ['key' => 'control_no',         'h1' => 'Control',          'h2' => 'No.',          'type' => 'text',   'width' => 13, 'total' => false],
        ['key' => 'sss_no',             'h1' => 'SSS',              'h2' => 'No.',          'type' => 'text',   'width' => 13, 'total' => false],
        ['key' => 'philhealth_no',      'h1' => 'Philhealth',       'h2' => 'No.',          'type' => 'text',   'width' => 13, 'total' => false],
        ['key' => 'pagibig_no',         'h1' => 'Pagibig',          'h2' => 'No.',          'type' => 'text',   'width' => 13, 'total' => false],
        ['key' => 'tax_id_no',          'h1' => 'Tax ID',           'h2' => 'No.',          'type' => 'text',   'width' => 13, 'total' => false],
    ];

    private array $groupLabels = [
        'mandatory' => 'Mandatory',
        'employer'  => 'Employer',
    ];

    public function generateSpreadsheet(int $clientId, int $periodId): Spreadsheet
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Payroll Report');

        $period = PayrollPeriod::findOrFail($periodId);
        $client = ClientMaster::findOrFail($clientId);

        $payrolls = EmployeePayroll::with([
            'employee.basicRates' => function ($query) {
                $query->orderBy('effective_date', 'desc')->limit(1);
            },
            'deductionSnapshots.deductionType',
        ])
            ->where('client_id', $clientId)
            ->where('period_id', $periodId)
            ->get();

        if ($payrolls->isEmpty()) {
            throw new \Exception('No payroll records found for this client and period.');
        }

        // ✅ Alphabetical order ng employees: Last Name, First Name, Middle Name (A-Z)
        $payrolls = $payrolls
            ->sortBy(function ($payroll) {
                $emp = $payroll->employee;

                return mb_strtolower(
                    trim($emp->last_name ?? '') . '|' .
                    trim($emp->first_name ?? '') . '|' .
                    trim($emp->middle_name ?? '')
                );
            }, SORT_NATURAL | SORT_FLAG_CASE)
            ->values();

        // Dynamic letters para hindi na hardcoded kapag may nadagdag na column
        $totalDedCol = $this->letterOf('total_deduction');

        $sheet->setCellValue('A2', strtoupper($client->client_name ?? 'CLIENT NAME'));
        $sheet->getStyle('A2')->getFont()->setName('Arial')->setSize(14)->setBold(true);

        $startDate = \Carbon\Carbon::parse($period->start_date)->format('M d');
        $endDate = \Carbon\Carbon::parse($period->end_date)->format('M d, Y');
        $sheet->setCellValue('A3', "Payroll Summary Report for Cut-Off {$startDate} - {$endDate}");
        $sheet->getStyle('A3')->getFont()->setName('Arial')->setSize(10);

        $sheet->setCellValue("{$totalDedCol}1", '');
        $sheet->getStyle("{$totalDedCol}1")->getFont()->setName('Arial')->setSize(14)->setBold(true);

        $sheet->setCellValue("{$totalDedCol}3", '');
        $sheet->getStyle("{$totalDedCol}3")->getFont()->setName('Arial')->setSize(8);

        $sheet->setCellValue("{$totalDedCol}4", now()->format('m/d/Y'));
        $sheet->getStyle("{$totalDedCol}4")->getFont()->setName('Arial')->setSize(8);

        // ============================================================
        // TWO-ROW HEADER
        // ============================================================
        $colIndex = 1;
        $groupStarts = [];
        $groupEnds = [];

        foreach ($this->columnConfig as $config) {
            $colLetter = $this->getColumnLetter($colIndex);
            $group = $config['group'] ?? null;

            if ($group) {
                if (!isset($groupStarts[$group])) {
                    $groupStarts[$group] = $colLetter;
                }
                $groupEnds[$group] = $colLetter;
            } else {
                $sheet->setCellValue("{$colLetter}5", $config['h1']);
                if ($config['h2'] !== '') {
                    $sheet->setCellValue("{$colLetter}6", $config['h2']);
                }
            }

            $sheet->getColumnDimension($colLetter)->setWidth($config['width']);
            $colIndex++;
        }

        $lastColLetter = $this->getColumnLetter(count($this->columnConfig));

        // Merge at isulat ang group headers sa row 5
        foreach ($groupStarts as $group => $startCol) {
            $endCol = $groupEnds[$group];
            if ($startCol !== $endCol) {
                $sheet->mergeCells("{$startCol}5:{$endCol}5");
            }
            $sheet->setCellValue("{$startCol}5", $this->groupLabels[$group] ?? ucfirst($group));
        }

        // Sub-headers sa row 6 para sa grouped columns
        $colIndex = 1;
        foreach ($this->columnConfig as $config) {
            $colLetter = $this->getColumnLetter($colIndex);
            if (!empty($config['group']) && $config['h2'] !== '') {
                $sheet->setCellValue("{$colLetter}6", $config['h2']);
            }
            $colIndex++;
        }

        // "TOTAL Charges" special merge
        $totalChargesStart = $this->letterOf('agency_charge');
        $totalChargesEnd   = $this->letterOf('total_charges_calc');
        $sheet->mergeCells("{$totalChargesStart}5:{$totalChargesEnd}6");
        $sheet->setCellValue("{$totalChargesStart}5", "TOTAL\nCharges");

        // Style ng header
        $headerRange = "A5:{$lastColLetter}6";
        $sheet->getStyle($headerRange)->getFont()->setName('Arial')->setSize(8)->setBold(true);
        $sheet->getStyle($headerRange)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FFD3D3D3');
        $sheet->getStyle($headerRange)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER)->setWrapText(true);
        $sheet->getStyle($headerRange)->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);

        // Data Rows
        $dataStartRow = 7;
        $rowNum = $dataStartRow;

        foreach ($payrolls as $payroll) {
            $emp = $payroll->employee;
            $colIndex = 1;

            foreach ($this->columnConfig as $config) {
                $colLetter = $this->getColumnLetter($colIndex);
                $value = $this->extractValue($payroll, $emp, $config['key'], $rowNum, $lastColLetter);

                if ($config['type'] === 'text') {
                    $sheet->setCellValueExplicit("{$colLetter}{$rowNum}", (string)$value, DataType::TYPE_STRING);
                } elseif ($config['type'] === 'formula') {
                    $sheet->setCellValue("{$colLetter}{$rowNum}", $value);
                } else {
                    $sheet->setCellValue("{$colLetter}{$rowNum}", (float)$value);
                }
                $colIndex++;
            }
            $rowNum++;
        }

        $lastDataRow = $rowNum - 1;
        $totalRow = $lastDataRow + 2;

        foreach ($this->columnConfig as $index => $config) {
            $colLetter = $this->getColumnLetter($index + 1);
            $range = "{$colLetter}{$dataStartRow}:{$colLetter}{$lastDataRow}";

            if (in_array($config['type'], ['money', 'formula'], true)) {
                $sheet->getStyle($range)->getNumberFormat()->setFormatCode('#,##0.00_);(#,##0.00)');
            } elseif ($config['type'] === 'text') {
                $sheet->getStyle($range)->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_TEXT);
            }
            $sheet->getStyle($range)->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
        }

        $sheet->setCellValue("A{$totalRow}", $payrolls->count());
        $sheet->setCellValue("B{$totalRow}", 'TOTAL');
        $sheet->getStyle("A{$totalRow}:B{$totalRow}")->getFont()->setBold(true);

        foreach ($this->columnConfig as $index => $config) {
            if ($config['total']) {
                $colLetter = $this->getColumnLetter($index + 1);
                $sheet->setCellValue("{$colLetter}{$totalRow}", "=SUM({$colLetter}{$dataStartRow}:{$colLetter}{$lastDataRow})");
                if ($config['type'] === 'formula') {
                    $sheet->getStyle("{$colLetter}{$totalRow}")->getNumberFormat()->setFormatCode('#,##0.00_);(#,##0.00)');
                }
            }
        }

        $sheet->getStyle("A{$totalRow}:{$lastColLetter}{$totalRow}")->getFont()->setBold(true);
        $sheet->getStyle("A{$totalRow}:{$lastColLetter}{$totalRow}")->getBorders()->getTop()->setBorderStyle(Border::BORDER_DOUBLE);

        $this->autoFitColumnWidths($sheet, $dataStartRow, $lastDataRow, $totalRow);

        // ✅ Itago (hide) ang mga column na puro 0 / walang laman.
        // Kasama pa rin sila sa file at sa mga formula; naka-hide lang sa Excel.
        $this->hideEmptyColumns($sheet, $dataStartRow, $lastDataRow);

        // Signatories — place all 5 on visible columns starting from B and F,
        // with 3 visible blank columns between Checked by, Verified by, Noted by, and Approved by.
        $sigRow = $totalRow + 4;
        $visibleAfterF = $this->getVisibleColumnsAfter($sheet, 'F');

        // Ensure at least 12 visible columns after F (indices 3, 7, 11 => 3-cell gap each).
        $extraColIndex = count($this->columnConfig);
        while (count($visibleAfterF) < 12) {
            $extraColIndex++;
            $visibleAfterF[] = $this->getColumnLetter($extraColIndex);
        }

        $signatories = [
            'B'                => 'Prepared by:',
            'F'                => 'Checked by:',
            $visibleAfterF[3]  => 'Verified by:',
            $visibleAfterF[7]  => 'Noted by:',
            $visibleAfterF[11] => 'Approved by:',
        ];

        foreach ($signatories as $col => $text) {
            $sheet->setCellValue("{$col}{$sigRow}", $text);
            $sheet->getStyle("{$col}{$sigRow}")->getFont()->setName('Arial')->setSize(8)->setBold(true);
            $sheet->getStyle("{$col}{$sigRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
        }

        $printLastCol = $this->getColumnLetter(max(count($this->columnConfig), $extraColIndex));
        $sheet->getPageSetup()->setOrientation(\PhpOffice\PhpSpreadsheet\Worksheet\PageSetup::ORIENTATION_LANDSCAPE);
        $sheet->getPageSetup()->setFitToWidth(1);
        $sheet->getPageSetup()->setFitToHeight(0);
        $sheet->getPageSetup()->setPrintArea("A1:{$printLastCol}" . ($sigRow + 2));
        // ✅ Ipakita ang gridlines (cell lines) sa buong sheet, kasama ang walang laman na area
        $sheet->setShowGridlines(true);

        return $spreadsheet;
    }

    private function autoFitColumnWidths($sheet, int $dataStartRow, int $lastDataRow, int $totalRow): void
    {
        foreach ($this->columnConfig as $index => $config) {
            $colLetter = $this->getColumnLetter($index + 1);

            $maxLength = max(
                strlen((string) $config['h1']),
                strlen((string) $config['h2'])
            );

            $isNumeric = in_array($config['type'], ['money', 'formula'], true);

            for ($row = $dataStartRow; $row <= $lastDataRow; $row++) {
                $cell = $sheet->getCell("{$colLetter}{$row}");
                $value = $cell->getValue();

                if (is_string($value) && str_starts_with($value, '=')) {
                    $value = $cell->getCalculatedValue();
                }

                if ($isNumeric) {
                    $formatted = number_format((float) $value, 2);
                } else {
                    $formatted = (string) $value;
                }

                $maxLength = max($maxLength, strlen($formatted));
            }

            if (!empty($config['total'])) {
                $totalCell = $sheet->getCell("{$colLetter}{$totalRow}");
                $totalValue = $totalCell->getCalculatedValue();
                if ($isNumeric) {
                    $maxLength = max($maxLength, strlen(number_format((float) $totalValue, 2)));
                }
            }

            $isText = ($config['type'] === 'text');
            $cap = $isText ? 55 : 30;

            $finalWidth = min(max($maxLength + 2, $config['width']), $cap);
            $sheet->getColumnDimension($colLetter)->setWidth($finalWidth);

            if ($isText && ($maxLength + 2) > $cap) {
                $range = "{$colLetter}{$dataStartRow}:{$colLetter}{$lastDataRow}";
                $sheet->getStyle($range)->getAlignment()
                    ->setWrapText(true)
                    ->setVertical(Alignment::VERTICAL_CENTER);
            }
        }

        foreach ($sheet->getRowDimensions() as $rowDimension) {
            $rowDimension->setRowHeight(-1);
        }
    }

    /**
     * Mga column na laging nakikita kahit puro 0 / walang laman.
     */
    private array $alwaysVisibleColumns = [
        'employee_name',
        'daily_rate',
        'basic_pay',
        'gross_pay',
        'total_deduction',
        'net_pay',
    ];

    /**
     * Mga column na magkakadikit ang merged header. Itatago lang sila
     * kapag LAHAT ng column sa grupo ay walang laman.
     */
    private array $linkedColumns = [
        ['agency_charge', 'total_charges_calc'],
    ];

    /**
     * Itago ang mga column na puro 0 (numeric) o puro blank (text) sa lahat ng data row.
     * Hindi ito nagtatanggal ng column, kaya buo pa rin ang data at mga formula.
     */
    private function hideEmptyColumns($sheet, int $dataStartRow, int $lastDataRow): void
    {
        // 1. Alamin kung alin ang walang laman, kada column.
        $emptyByKey = [];

        foreach ($this->columnConfig as $index => $config) {
            $colLetter = $this->getColumnLetter($index + 1);
            $isText = ($config['type'] === 'text');
            $isEmpty = true;

            for ($row = $dataStartRow; $row <= $lastDataRow; $row++) {
                $cell = $sheet->getCell("{$colLetter}{$row}");
                $value = $cell->getValue();

                if (is_string($value) && str_starts_with($value, '=')) {
                    $value = $cell->getCalculatedValue();
                }

                if ($isText) {
                    if (trim((string) $value) !== '') {
                        $isEmpty = false;
                        break;
                    }
                } elseif (abs((float) $value) > 0.00001) {
                    $isEmpty = false;
                    break;
                }
            }

            $emptyByKey[$config['key']] = $isEmpty;
        }

        // 2. Ang grupo (Mandatory / Employer) ay itatago lang kapag walang laman ang LAHAT.
        $groups = [];
        foreach ($this->columnConfig as $config) {
            if (!empty($config['group'])) {
                $groups[$config['group']][] = $config['key'];
            }
        }
        foreach ($groups as $keys) {
            $allEmpty = !in_array(false, array_map(fn ($k) => $emptyByKey[$k], $keys), true);
            foreach ($keys as $k) {
                $emptyByKey[$k] = $allEmpty;
            }
        }

        // 3. Magkakadikit na merged header: itatago lang kapag walang laman ang lahat.
        foreach ($this->linkedColumns as $keys) {
            $allEmpty = !in_array(false, array_map(fn ($k) => $emptyByKey[$k] ?? true, $keys), true);
            foreach ($keys as $k) {
                $emptyByKey[$k] = $allEmpty;
            }
        }

        // 4. I-hide.
        foreach ($this->columnConfig as $index => $config) {
            if (in_array($config['key'], $this->alwaysVisibleColumns, true)) {
                continue;
            }

            if ($emptyByKey[$config['key']] ?? false) {
                $colLetter = $this->getColumnLetter($index + 1);
                $sheet->getColumnDimension($colLetter)->setVisible(false);
            }
        }
    }

    /**
     * Collect all visible column letters strictly after $afterColLetter (in report order).
     *
     * @return array<int, string>
     */
    private function getVisibleColumnsAfter($sheet, string $afterColLetter): array
    {
        $visible = [];
        $passed = false;

        foreach ($this->columnConfig as $index => $config) {
            $colLetter = $this->getColumnLetter($index + 1);

            if (!$passed) {
                if ($colLetter === $afterColLetter) {
                    $passed = true;
                }
                continue;
            }

            if ($sheet->getColumnDimension($colLetter)->getVisible()) {
                $visible[] = $colLetter;
            }
        }

        return $visible;
    }

    private function extractValue($payroll, $emp, string $key, int $rowNum, string $lastCol): mixed
    {
        // Formulas — dynamic na ang column letters
        if ($key === 'taxable_income_calc') {
            // Taxable Income = Gross Pay - SSS (EE) - PhilHealth (EE) - Pag-ibig (EE)
            return '=' . $this->letterOf('gross_pay') . $rowNum
                 . '-' . $this->letterOf('sss_ee') . $rowNum
                 . '-' . $this->letterOf('philhealth_ee') . $rowNum
                 . '-' . $this->letterOf('pagibig_ee') . $rowNum;
        }
        if ($key === 'total_charges_calc') {
            return '=' . implode('+', [
                $this->letterOf('sss_er') . $rowNum,
                $this->letterOf('ec_er') . $rowNum,
                $this->letterOf('philhealth_er') . $rowNum,
                $this->letterOf('pagibig_er') . $rowNum,
                $this->letterOf('agency_charge') . $rowNum,
            ]);
        }
        if ($key === 'gross_billing_calc') {
            return '=' . $this->letterOf('agency_charge') . $rowNum
                 . '+' . $this->letterOf('total_charges_calc') . $rowNum;
        }

        $dailyRate = 0.00;
        if ($emp && $emp->basicRates && $emp->basicRates->count() > 0) {
            $dailyRate = (float) ($emp->basicRates->first()->daily_rate ?? 0);
        }

        $formattedDailyRate = ($dailyRate == floor($dailyRate)) ? (int)$dailyRate : $dailyRate;

        $ded = $this->pivotDeductions($payroll);

        $map = [
            'cellphone'          => $emp->contact_no ?? '',
            'employee_name'      => trim(($emp->last_name ?? '') . ', ' . ($emp->first_name ?? '') . ' ' . ($emp->middle_name ?? '')),
            'tax_status'         => strtoupper($emp->civil_status ?? ''),
            'daily_rate'         => $formattedDailyRate,
            'reg_days'           => (float) ($payroll->days_present ?? 0),
            'basic_pay'          => (float) ($payroll->basic_pay ?? 0),
            'absent_deduction'   => (float) ($payroll->absent_ded ?? 0),
            'tardiness_hours'    => (float) ($payroll->tardy_hrs ?? 0),
            'tardiness_deduction'=> (float) ($payroll->tardy_ded ?? 0),
            'reg_ot_hours'       => (float) ($payroll->ot_hrs ?? 0),
            'reg_ot_amount'      => (float) ($payroll->ot_pay ?? 0),
            'night_diff_hours'   => (float) ($payroll->night_diff_ot ?? 0),
            'night_diff_amount'  => (float) ($payroll->night_diff_pay ?? 0),
            'rest_day_hours'     => (float) ($payroll->rest_day_ot_hrs ?? 0),
            'rest_day_amount'    => (float) ($payroll->rest_day_ot_pay ?? 0),
            'rest_day_ot_hours'  => (float) ($payroll->sunday_ot ?? 0),
            'rest_day_ot_amount' => (float) ($payroll->sunday_ot_pay ?? 0),
            'spl_hol_hours'      => (float) ($payroll->sp_hol_days ?? 0),
            'spl_hol_amount'     => (float) ($payroll->sp_hol_pay ?? 0),
            'spl_hol_ot_hours'   => (float) ($payroll->sp_hol_ot_hrs ?? 0),
            'spl_hol_ot_amount'  => (float) ($payroll->sp_hol_ot_pay ?? 0),
            'spl_hol_rd_hours'   => (float) ($payroll->excess_ot_hrs ?? 0),
            'spl_hol_rd_amount'  => (float) ($payroll->excess_ot_pay ?? 0),
            'spl_hol_rd_ot_hours'=> (float) ($payroll->excess_sun_sp_hrs ?? 0),
            'spl_hol_rd_ot_amt'  => (float) ($payroll->excess_sun_sp_pay ?? 0),
            'lgl_hol_hours'      => (float) ($payroll->leg_hol_days ?? 0),
            'lgl_hol_amount'     => (float) ($payroll->leg_hol_pay ?? 0),
            'lgl_hol_ot_hours'   => (float) ($payroll->leg_hol_ot_hrs ?? 0),
            'lgl_hol_ot_amount'  => (float) ($payroll->leg_hol_ot_pay ?? 0),
            'lgl_hol_rd_hours'   => (float) ($payroll->excess_leg_hol_ot_hrs ?? 0),
            'lgl_hol_rd_amount'  => (float) ($payroll->excess_leg_hol_ot_pay ?? 0),
            'lgl_hol_rd_ot_hrs'  => (float) ($payroll->excess_sun_leg_ot_hrs ?? 0),
            'lgl_hol_rd_ot_amt'  => (float) ($payroll->excess_sun_leg_ot_pay ?? 0),

            // Night differential / premium combinations (pay only)
            'lgl_hol_nd_amount'     => (float) ($payroll->leg_hol_nd_pay ?? 0),
            'spl_hol_nd_amount'     => (float) ($payroll->sp_hol_nd_pay ?? 0),
            'rest_day_nd_ot_amount' => (float) ($payroll->rest_day_nd_ot_pay ?? 0),
            'rest_day_nd_amount'    => (float) ($payroll->rest_day_nd_pay ?? 0),
            'nd_ot_amount'          => (float) ($payroll->nd_ot_pay ?? 0),
            'spl_hol_rd_nd_amount'  => (float) ($payroll->sp_hol_rest_day_nd_pay ?? 0),
            'lgl_hol_rd_nd_amount'  => (float) ($payroll->leg_hol_rest_day_nd_pay ?? 0),
            'spl_hol_nd_ot_amount'  => (float) ($payroll->sp_hol_nd_ot_pay ?? 0),

            'allowance'          => (float) ($payroll->allowance ?? 0),
            'load_allowance'     => (float) ($payroll->load_allow ?? 0),
            'meal_allowance'     => (float) ($payroll->meal_allow ?? 0),
            'transpo_allowance'  => (float) ($payroll->transpo_allow ?? 0),
            'salary_adjustment'  => (float) ($payroll->salary_adj ?? 0),
            'incentive_amount'   => (float) ($payroll->incentive_pay ?? 0),

            // ✅ SIL and Commission
            'sil_pay'            => (float) ($payroll->sil_pay ?? 0),
            'commission_pay'     => (float) ($payroll->commission_pay ?? 0),
            'cover_up_pay'       => (float) ($payroll->cover_up_pay ?? 0),

            'ecola_payment'      => (float) ($payroll->ecola_pay ?? 0),
            'gross_pay'          => (float) ($payroll->gross_pay ?? 0),
            'wtax_amount'        => (float) ($payroll->wtax ?? 0),
            'sss_ee'             => (float) ($payroll->sss_ee ?? 0),
            'philhealth_ee'      => (float) ($payroll->philhealth_ee ?? 0),
            'pagibig_ee'         => (float) ($payroll->pagibig_ee ?? 0),
            'auto_savings'       => (float) ($payroll->vale_iou ?? 0),
            'placement_fee'      => $ded['placement fee'] ?? 0,
            'misc_fee'           => $ded['misc. fee'] ?? 0,
            'atm_card'           => $ded['atm card'] ?? 0,
            'insurance'          => $ded['insurance'] ?? 0,
            'courier_bill'       => $ded['courier bill'] ?? 0,
            'electrical_bill'    => $ded['electric bill'] ?? 0,
            'water_bill'         => $ded['water bill'] ?? 0,
            'uniform_charges'    => $ded['uniform'] ?? 0,
            'medical'            => $ded['medical'] ?? 0,
            'staff_house'        => $ded['staff house'] ?? 0,
            'canteen'            => $ded['canteen'] ?? 0,
            'meal'               => $ded['meal'] ?? 0,
            'rice_loan'          => $ded['rice loan'] ?? 0,
            'salary_loan'        => $ded['salary loan'] ?? 0,
            'sss_loan'           => $ded['sss loan'] ?? 0,
            'pbig_loan'          => $ded['pagibig loan'] ?? 0,
            'vale_loan'          => $ded['vale w/ client'] ?? 0,
            'over_under_pay'     => $ded['over/under pay'] ?? (float) ($payroll->over_under_pay ?? 0),
            'adjustment_audit'   => $ded['payroll adj.'] ?? 0,
            'variances'          => $ded['variances'] ?? 0,
            'other_ded'          => $ded['others'] ?? $ded['other ded'] ?? 0,
            'sss_calamity'       => $ded['sss calamity'] ?? 0,
            'pbig_calamity'      => $ded['pagibig calamity'] ?? 0,
            'total_deduction'    => (float) ($payroll->total_ded ?? 0),
            'net_pay'            => (float) ($payroll->net_pay ?? 0),
            'account_no'         => trim($emp->account_no ?? '') !== '' ? $emp->account_no : 'n/a',
            'month13_payment'    => (float) ($payroll->m13_pay ?? 0),
            'sss_er'             => (float) ($payroll->sss_er ?? 0),
            'ec_er'              => (float) ($payroll->ecc_er ?? 0),
            'philhealth_er'      => (float) ($payroll->philhealth_er ?? 0),
            'pagibig_er'         => (float) ($payroll->pagibig_er ?? 0),
            'agency_charge'      => (float) ($payroll->agency_charge ?? 0),
            'control_no'         => $payroll->control_no ?? '',
            'sss_no'             => $emp->sss_no ?? '',
            'philhealth_no'      => $emp->philhealth_no ?? '',
            'pagibig_no'         => $emp->pagibig_no ?? '',
            'tax_id_no'          => $emp->tin_no ?? '',
        ];

        return $map[$key] ?? 0;
    }

    private function pivotDeductions($payroll): array
    {
        $result = [];

        if (!$payroll->relationLoaded('deductionSnapshots')) {
            return $result;
        }

        foreach ($payroll->deductionSnapshots as $snap) {
            $title = strtolower(trim($snap->deductionType->title ?? ''));
            if ($title === '') {
                continue;
            }

            $amount = (float) ($snap->amount ?? 0);
            if ($amount <= 0) {
                continue;
            }

            $result[$title] = ($result[$title] ?? 0) + $amount;
        }

        return $result;
    }

    /**
     * Hanapin ang column letter base sa 'key' ng columnConfig.
     */
    private function letterOf(string $key): string
    {
        foreach ($this->columnConfig as $index => $config) {
            if ($config['key'] === $key) {
                return $this->getColumnLetter($index + 1);
            }
        }

        throw new \InvalidArgumentException("Unknown report column key: {$key}");
    }

    private function getColumnLetter(int $columnIndex): string
    {
        $columnLetter = '';
        while ($columnIndex > 0) {
            $modulo = ($columnIndex - 1) % 26;
            $columnLetter = chr(65 + $modulo) . $columnLetter;
            $columnIndex = (int)(($columnIndex - $modulo) / 26);
        }
        return $columnLetter;
    }
}