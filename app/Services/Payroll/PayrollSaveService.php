<?php

namespace App\Services\Payroll;

use App\Models\EmployeePayroll;
use App\Models\PayrollPeriod;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PayrollSaveService
{
    public function __construct(
        private PayrollComputationService $payrollComputationService
    ) {}

    /**
     * Save payroll computation as "done".
     *
     * - Recomputes on server (never trusts client)
     * - Upserts employee_payroll
     * - Sets payroll_status = 'done'
     */
    public function save(array $data): EmployeePayroll
    {
        return DB::transaction(function () use ($data) {
            // 1. Recompute sa server
            $computed = $this->payrollComputationService->compute($data);

            // 2. Validate period
            $period = PayrollPeriod::query()
                ->where('period_id', $data['period_id'])
                ->where('client_id', $data['client_id'])
                ->firstOrFail();

            // 3. Upsert employee_payroll
            $payroll = EmployeePayroll::updateOrCreate(
                [
                    'client_id' => $data['client_id'],
                    'period_id' => $data['period_id'],
                    'emp_id'    => $data['emp_id'],
                ],
                $this->buildPayload($computed, $data)
            );

            return $payroll->fresh();
        });
    }

    /**
     * Reopen payroll (back to pending).
     */
    public function reopen(EmployeePayroll $payroll): EmployeePayroll
    {
        $payroll->update(['payroll_status' => 'pending']);
        return $payroll->fresh();
    }

    /**
     * Build employee_payroll payload from computation result.
     */
    private function buildPayload(array $computed, array $data): array
    {
        $earnings      = $computed['earnings'] ?? [];
        $deductions    = $computed['deductions'] ?? [];
        $contributions = $computed['contributions'] ?? [];
        $summary       = $computed['summary'] ?? [];
        $inputs        = $computed['inputs'] ?? [];
        $switches      = $computed['switches'] ?? [];

        return [
            // Identity
            'period_id' => $data['period_id'],
            'client_id' => $data['client_id'],
            'emp_id'    => $data['emp_id'],

            // Attendance
            'days_present' => $inputs['days_present'] ?? 0,
            'days_absent'  => $inputs['days_absent'] ?? 0,
            'tardy_hrs'    => $inputs['tardy_hrs'] ?? 0,

            // Earnings
            'basic_pay'        => $earnings['basic_pay'] ?? 0,
            'ot_hrs'           => $inputs['ot_hrs'] ?? 0,
            'ot_pay'           => $earnings['regular_ot_pay'] ?? 0,
            'excess_ot_hrs'    => $inputs['excess_ot_hrs'] ?? 0,
            'excess_ot_pay'    => $earnings['excess_ot_pay'] ?? 0,
            'night_diff_ot'    => $inputs['night_diff_ot'] ?? 0,
            'night_diff_pay'   => $earnings['night_diff_pay'] ?? 0,
            'rest_day_ot_hrs'  => $inputs['rest_day_ot_hrs'] ?? 0,
            'rest_day_ot_pay'  => $earnings['rest_day_ot_pay'] ?? 0,
            'sunday_ot'        => $inputs['sunday_ot'] ?? 0,
            'sunday_ot_pay'    => $earnings['sunday_ot_pay'] ?? 0,
            'sp_hol_days'      => $inputs['sp_hol_hrs'] ?? 0,
            'sp_hol_pay'       => $earnings['special_holiday_pay'] ?? 0,
            'sp_hol_ot_hrs'    => $inputs['sp_hol_ot_hrs'] ?? 0,
            'sp_hol_ot_pay'    => $earnings['special_holiday_ot_pay'] ?? 0,
            'leg_hol_days'     => $inputs['leg_hol_hrs'] ?? 0,
            'leg_hol_pay'      => $earnings['regular_holiday_pay'] ?? 0,
            'leg_hol_ot_hrs'   => $inputs['leg_hol_ot_hrs'] ?? 0,
            'leg_hol_ot_pay'   => $earnings['regular_holiday_ot_pay'] ?? 0,
            'ot_no_prem_hrs'   => $inputs['ot_no_prem_hrs'] ?? 0,
            'ot_no_prem_pay'   => $earnings['ot_without_premium_pay'] ?? 0,
            'salary_adj'       => $earnings['salary_adjustment'] ?? 0,
            'incentive_pay'    => $earnings['incentive_pay'] ?? 0,
            'm13_pay'          => $earnings['thirteenth_month_pay'] ?? 0,
            'ecola_pay'        => $earnings['ecola_pay'] ?? 0,
            'allowance'        => $earnings['allowance'] ?? 0,
            'load_allow'       => $earnings['load_allow'] ?? 0,
            'meal_allow'       => $earnings['meal_allow'] ?? 0,
            'transpo_allow'    => $earnings['transpo_allow'] ?? 0,

            // Gross
            'gross_pay' => $summary['gross_pay'] ?? 0,

            // Attendance deductions
            'absent_ded' => $deductions['absent_ded'] ?? 0,
            'tardy_ded'  => $deductions['tardy_ded'] ?? 0,

            // Contributions
            'sss_ee'        => $contributions['sss_ee'] ?? 0,
            'sss_er'        => $contributions['sss_er'] ?? 0,
            'ecc_er'        => $contributions['ecc_er'] ?? 0,
            'philhealth_ee' => $contributions['philhealth_ee'] ?? 0,
            'philhealth_er' => $contributions['philhealth_er'] ?? 0,
            'pagibig_ee'    => $contributions['pagibig_ee'] ?? 0,
            'pagibig_er'    => $contributions['pagibig_er'] ?? 0,

            // Tax and totals
            'wtax'             => $deductions['wtax'] ?? 0,
            'over_under_pay'   => $deductions['over_under_pay'] ?? 0,
            'total_ded'        => $summary['total_deductions'] ?? 0,
            'net_pay'          => $summary['net_pay'] ?? 0,

            // Switches
            'deduct_sss'        => (bool) ($switches['deduct_sss'] ?? true),
            'deduct_pagibig'    => (bool) ($switches['deduct_pagibig'] ?? true),
            'deduct_philhealth' => (bool) ($switches['deduct_philhealth'] ?? true),
            'deduct_tax'        => true,

            // Status
            'payroll_status' => 'done',
            'entry_by'       => Auth::id() ?? 1,
            'entry_date'     => now(),
        ];
    }
}