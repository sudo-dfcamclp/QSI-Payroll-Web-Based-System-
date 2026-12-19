<?php

namespace App\Services\Payroll;

use App\Models\EmployeePayroll;

class PayslipService
{
    /**
     * Build payslip data from a saved payroll record.
     * Uses snapshot columns with fallback to live data.
     */
    public function build(EmployeePayroll $payroll): array
    {
        return [
            'reference_no' => $this->referenceNo($payroll),
            'employee' => $this->employeeInfo($payroll),
            'rates' => $this->rates($payroll),
            'period' => $this->periodInfo($payroll),
            'earnings' => $this->earningsLines($payroll),
            'deductions' => $this->deductionLines($payroll),
            'summary' => $this->summary($payroll),
        ];
    }

    private function referenceNo(EmployeePayroll $payroll): string
    {
        return 'PS-' . str_pad($payroll->payroll_id, 6, '0', STR_PAD_LEFT);
    }

    private function employeeInfo(EmployeePayroll $payroll): array
    {
        $emp = $payroll->employee;

        return [
            'emp_id' => $emp?->emp_id,
            'name' => $payroll->employee_name_snapshot ?? $this->fullName($emp),
            'tax_status' => $payroll->tax_status_snapshot ?? strtoupper($emp?->civil_status ?? ''),
            'sss_no' => $payroll->sss_no_snapshot ?? $emp?->sss_no ?? '',
            'philhealth_no' => $payroll->philhealth_no_snapshot ?? $emp?->philhealth_no ?? '',
            'pagibig_no' => $payroll->pagibig_no_snapshot ?? $emp?->pagibig_no ?? '',
            'tin_no' => $payroll->tin_no_snapshot ?? $emp?->tin_no ?? '',
            'account_no' => $payroll->account_no_snapshot ?? $emp?->account_no ?? '',
        ];
    }

    private function rates(EmployeePayroll $payroll): array
    {
        return [
            'daily' => (float) ($payroll->daily_rate_snapshot ?? 0),
        ];
    }

    private function periodInfo(EmployeePayroll $payroll): array
    {
        return [
            'start_date' => $payroll->period?->start_date,
            'end_date' => $payroll->period?->end_date,
        ];
    }

    private function earningsLines(EmployeePayroll $payroll): array
    {
        $lines = [];

        $map = [
            ['seq' => 1,  'label' => 'Reg Day',       'qty' => $payroll->days_present,        'amt' => $payroll->basic_pay],
            ['seq' => 2,  'label' => 'Reg OT Hrs',    'qty' => $payroll->ot_hrs,              'amt' => $payroll->ot_pay],
            ['seq' => 4,  'label' => 'NightDiff',     'qty' => $payroll->night_diff_ot,       'amt' => $payroll->night_diff_pay],
            ['seq' => 5,  'label' => 'RstdayOT',      'qty' => $payroll->rest_day_ot_hrs,     'amt' => $payroll->rest_day_ot_pay],
            ['seq' => 6,  'label' => 'SundayOT',      'qty' => $payroll->sunday_ot,           'amt' => $payroll->sunday_ot_pay],
            ['seq' => 7,  'label' => 'SH',            'qty' => $payroll->sp_hol_days,         'amt' => $payroll->sp_hol_pay],
            ['seq' => 8,  'label' => 'SH/OT',         'qty' => $payroll->sp_hol_ot_hrs,       'amt' => $payroll->sp_hol_ot_pay],
            ['seq' => 9,  'label' => 'SH/RD',         'qty' => $payroll->excess_ot_hrs,       'amt' => $payroll->excess_ot_pay],
            ['seq' => 10, 'label' => 'SH/RD/OT',      'qty' => $payroll->excess_sun_sp_hrs,   'amt' => $payroll->excess_sun_sp_pay],
            ['seq' => 11, 'label' => 'LH',            'qty' => $payroll->leg_hol_days,        'amt' => $payroll->leg_hol_pay],
            ['seq' => 12, 'label' => 'LH/OT',         'qty' => $payroll->leg_hol_ot_hrs,      'amt' => $payroll->leg_hol_ot_pay],
            ['seq' => 13, 'label' => 'LH/RD',         'qty' => $payroll->excess_leg_hol_ot_hrs,'amt' => $payroll->excess_leg_hol_ot_pay],
            ['seq' => 14, 'label' => 'LH/RD/OT',      'qty' => $payroll->excess_sun_leg_ot_hrs,'amt' => $payroll->excess_sun_leg_ot_pay],
            ['seq' => 16, 'label' => 'Sal Adjmt',     'qty' => null,                         'amt' => $payroll->salary_adj],
            ['seq' => 17, 'label' => 'ECOLA',         'qty' => null,                         'amt' => $payroll->ecola_pay],
            ['seq' => 18, 'label' => 'Allowance',     'qty' => null,                         'amt' => $payroll->allowance],
            ['seq' => 19, 'label' => 'Load Allw',     'qty' => null,                         'amt' => $payroll->load_allow],
            ['seq' => 21, 'label' => 'Meal Allw',     'qty' => null,                         'amt' => $payroll->meal_allow],
            ['seq' => 22, 'label' => 'Transpo Allw',  'qty' => null,                         'amt' => $payroll->transpo_allow],
            ['seq' => 23, 'label' => 'Incentive',     'qty' => null,                         'amt' => $payroll->incentive_pay],

            // Night differential / premium combinations (8)
            ['seq' => 25, 'label' => 'LH/ND',       'qty' => $payroll->leg_hol_nd_hrs,           'amt' => $payroll->leg_hol_nd_pay],
            ['seq' => 26, 'label' => 'SH/ND',       'qty' => $payroll->sp_hol_nd_hrs,            'amt' => $payroll->sp_hol_nd_pay],
            ['seq' => 27, 'label' => 'RD/ND/OT',    'qty' => $payroll->rest_day_nd_ot_hrs,       'amt' => $payroll->rest_day_nd_ot_pay],
            ['seq' => 28, 'label' => 'RD/ND',       'qty' => $payroll->rest_day_nd_hrs,          'amt' => $payroll->rest_day_nd_pay],
            ['seq' => 29, 'label' => 'ND/OT',       'qty' => $payroll->nd_ot_hrs,                'amt' => $payroll->nd_ot_pay],
            ['seq' => 30, 'label' => 'SH/RD/ND',    'qty' => $payroll->sp_hol_rest_day_nd_hrs,   'amt' => $payroll->sp_hol_rest_day_nd_pay],
            ['seq' => 31, 'label' => 'LH/RD/ND',    'qty' => $payroll->leg_hol_rest_day_nd_hrs,  'amt' => $payroll->leg_hol_rest_day_nd_pay],
            ['seq' => 32, 'label' => 'SH/ND/OT',    'qty' => $payroll->sp_hol_nd_ot_hrs,         'amt' => $payroll->sp_hol_nd_ot_pay],

            // SIL, Commission, Cover Up (encode/auto, walang qty)
            ['seq' => 33, 'label' => 'SIL',          'qty' => null,                              'amt' => $payroll->sil_pay],
            ['seq' => 34, 'label' => 'Commission',   'qty' => null,                              'amt' => $payroll->commission_pay],
            ['seq' => 35, 'label' => 'Cover Up (CU)', 'qty' => null,                             'amt' => $payroll->cover_up_pay],

            ['seq' => 36, 'label' => 'Abs/Late',      'qty' => null,                         'amt' => -((float)$payroll->absent_ded + (float)$payroll->tardy_ded)],
        ];

        foreach ($map as $row) {
            $amt = (float) ($row['amt'] ?? 0);
            if (abs($amt) < 0.005) continue;

            $lines[] = [
                'seq' => $row['seq'],
                'label' => $row['label'],
                'qty' => $row['qty'] !== null ? (float) $row['qty'] : null,
                'amount' => round($amt, 2),
            ];
        }

        return $lines;
    }

    private function deductionLines(EmployeePayroll $payroll): array
    {
        $lines = [];

        if ((float) $payroll->sss_ee > 0)        $lines[] = ['category' => 'statutory', 'label' => 'SSS Contri',      'amount' => round((float)$payroll->sss_ee, 2)];
        if ((float) $payroll->philhealth_ee > 0) $lines[] = ['category' => 'statutory', 'label' => 'PhilHealth',     'amount' => round((float)$payroll->philhealth_ee, 2)];
        if ((float) $payroll->pagibig_ee > 0)    $lines[] = ['category' => 'statutory', 'label' => 'Pag-IBIG',       'amount' => round((float)$payroll->pagibig_ee, 2)];
        if ((float) $payroll->wtax > 0)          $lines[] = ['category' => 'statutory', 'label' => 'WH Tax',         'amount' => round((float)$payroll->wtax, 2)];

        if ((float) $payroll->sss_loan > 0)      $lines[] = ['category' => 'loan',      'label' => 'SSS Loan',       'amount' => round((float)$payroll->sss_loan, 2)];
        if ((float) $payroll->pagibig_loan > 0)  $lines[] = ['category' => 'loan',      'label' => 'Pag-IBIG Loan',  'amount' => round((float)$payroll->pagibig_loan, 2)];

        $snapshots = $payroll->deductionSnapshots ?? collect();
        $grouped = [];

        foreach ($snapshots as $snap) {
            $title = $snap->deductionType->title ?? 'Other';
            $amount = (float) ($snap->amount ?? 0);
            if ($amount <= 0) continue;
            $grouped[$title] = ($grouped[$title] ?? 0) + $amount;
        }

        foreach ($grouped as $label => $amount) {
            $lines[] = ['category' => 'other', 'label' => $label, 'amount' => round($amount, 2)];
        }

        return $lines;
    }

    private function summary(EmployeePayroll $payroll): array
    {
        return [
            'gross_pay' => (float) ($payroll->gross_pay ?? 0),
            'total_deductions' => (float) ($payroll->total_ded ?? 0),
            'net_pay' => (float) ($payroll->net_pay ?? 0),
        ];
    }

    private function fullName($emp): string
    {
        if (!$emp) return 'Unknown Employee';
        return trim(($emp->last_name ?? '') . ', ' . ($emp->first_name ?? '') . ' ' . ($emp->middle_name ?? ''));
    }
}