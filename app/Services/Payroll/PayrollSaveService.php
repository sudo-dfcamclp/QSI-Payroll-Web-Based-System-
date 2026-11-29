<?php

namespace App\Services\Payroll;

use App\Models\EmployeePayroll;
use App\Models\PayrollPeriod;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class PayrollSaveService
{
    public function __construct(
        private PayrollComputationService $payrollComputationService,
        private OtherDeductionService $otherDeductionService
    ) {}

    /**
     * Save payroll computation as "done".
     *
     * Process:
     * 1. Validate payroll period.
     * 2. Find and lock existing payroll.
     * 3. Restore previous Other Deduction snapshots if re-saving.
     * 4. Recompute payroll using restored balances.
     * 5. Create or update employee_payroll.
     * 6. Apply newly computed Other Deductions.
     * 7. Save new deduction snapshots.
     *
     * All operations run inside one database transaction.
     */
    public function save(array $data): EmployeePayroll
    {
        return DB::transaction(function () use ($data) {

            // 1. Validate payroll period.
            $period = PayrollPeriod::query()
                ->where('period_id', $data['period_id'])
                ->where('client_id', $data['client_id'])
                ->firstOrFail();

            // 2. Find and lock existing payroll.
            // This identifies whether the payroll is a new save
            // or a re-save of an existing payroll.
            $payroll = EmployeePayroll::query()
                ->where('client_id', $data['client_id'])
                ->where('period_id', $data['period_id'])
                ->where('emp_id', $data['emp_id'])
                ->lockForUpdate()
                ->first();

            // 3. Restore previous Other Deduction snapshots
            // BEFORE recomputing payroll.
            if ($payroll) {
                $this->otherDeductionService
                    ->restorePreviousPayrollDeductions(
                        (int) $payroll->payroll_id,
                        (int) $data['emp_id'],
                        (int) $data['client_id']
                    );
            }

            // 4. Recompute payroll on the server.
            // The computation now sees the restored employee
            // deduction balances.
            $computed = $this->payrollComputationService->compute($data);

            // 5. Build the updated payroll payload.
            $payload = $this->buildPayload($computed, $data);

            // Update existing payroll or create a new one.
            if ($payroll) {
                $payroll->fill($payload);
                $payroll->save();
            } else {
                $payroll = EmployeePayroll::create($payload);
            }

            // 6. Apply newly computed Other Deductions
            // and save new snapshots.
            $this->applyOtherDeductionSnapshots(
                $payroll,
                $computed,
                $data
            );

            return $payroll->fresh();
        });
    }

    /**
     * Apply newly computed Other Deduction amounts
     * and save their snapshots.
     *
     * Previous snapshots must already have been restored
     * before this method is called.
     */
    private function applyOtherDeductionSnapshots(
        EmployeePayroll $payroll,
        array $computed,
        array $data
    ): void {
        $databaseDetails = $computed['other_deduction_details'] ?? [];

        // Call even when empty.
        // The service will simply return an empty result
        // if there are no new deductions to apply.
        $this->otherDeductionService->applyBalancesAfterPayrollSaved(
            (int) $data['emp_id'],
            (int) $data['client_id'],
            $databaseDetails,
            (int) $payroll->payroll_id
        );
    }

    /**
     * Reopen payroll (back to pending).
     */
    public function reopen(EmployeePayroll $payroll): EmployeePayroll
    {
        $payroll->update([
            'payroll_status' => 'pending',
        ]);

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
            'wtax'           => $deductions['wtax'] ?? 0,
            'over_under_pay' => $deductions['over_under_pay'] ?? 0,
            'total_ded'      => $summary['total_deductions'] ?? 0,
            'net_pay'        => $summary['net_pay'] ?? 0,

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
