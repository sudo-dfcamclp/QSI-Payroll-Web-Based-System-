<?php

namespace App\Services\Payroll;

use App\Models\ClientMaster;
use App\Models\EmployeeMaster;
use App\Models\EmployeePayroll;
use App\Models\PayrollPeriod;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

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
     * 1. Validate + lock payroll period, reject if cutoff is closed.
     * 2. Find and lock existing payroll.
     * 3. Restore previous Other Deduction snapshots if re-saving.
     * 4. Recompute payroll using restored balances.
     * 5. Load employee + active rate for snapshot.
     * 6. Build payload (including snapshot columns).
     * 7. Create or update employee_payroll.
     * 8. Apply newly computed Other Deductions.
     * 9. Save new deduction snapshots.
     *
     * All operations run inside one database transaction.
     */
    public function save(array $data): EmployeePayroll
    {
        return DB::transaction(function () use ($data) {

            // 1. Validate + lock payroll period (kasama ang legacy periods).
            // Lock = hindi makakapag-save habang may nagc-close ng cutoff.
            $period = $this->lockPeriodForClient(
                (int) $data['period_id'],
                (int) $data['client_id']
            );

            $this->assertPeriodOpen($period);

            // 2. Find and lock existing payroll.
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
            $computed = $this->payrollComputationService->compute($data);

            // 5. Load employee + active rate for snapshot.
            $employee = EmployeeMaster::with('basicRates')
                ->where('emp_id', $data['emp_id'])
                ->firstOrFail();

            $rate = $this->getActiveRate($employee, $period);

            // 6. Build the updated payroll payload (with snapshots).
            $payload = $this->buildPayload($computed, $data, $employee, $rate);

            // 7. Update existing payroll or create a new one.
            if ($payroll) {
                $payroll->fill($payload);
                $payroll->save();
            } else {
                $payroll = EmployeePayroll::create($payload);
            }

            // 8 + 9. Apply newly computed Other Deductions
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
     * Lock the payroll period by primary key, then verify it belongs
     * to the client. Supports legacy periods (client_id = NULL, matched
     * through legacy_client_id).
     *
     * @throws ModelNotFoundException
     */
    private function lockPeriodForClient(int $periodId, int $clientId): PayrollPeriod
    {
        $period = PayrollPeriod::query()
            ->where('period_id', $periodId)
            ->lockForUpdate()
            ->firstOrFail();

        if ($period->client_id !== null && (int) $period->client_id === $clientId) {
            return $period;
        }

        if ($period->client_id === null) {
            $client = ClientMaster::query()
                ->where('client_id', $clientId)
                ->first();

            $legacyId = trim((string) ($client?->legacy_client_id ?? ''));

            if (
                $legacyId !== ''
                && trim((string) $period->legacy_client_id) === $legacyId
            ) {
                return $period;
            }
        }

        throw new ModelNotFoundException();
    }

    /**
     * Reject any change when the cutoff is already closed.
     */
    private function assertPeriodOpen(PayrollPeriod $period): void
    {
        if ($period->isClosed()) {
            throw ValidationException::withMessages([
                'period_id' => 'Closed na ang cutoff na ito. Hindi na pwedeng i-edit.',
            ]);
        }
    }

    /**
     * Get the rate that was active during the payroll period.
     * Falls back to the latest rate if no period match found.
     */
    private function getActiveRate($employee, $period)
    {
        $periodStart = $period->start_date;

        $rate = $employee->basicRates()
            ->where('effective_date', '<=', $periodStart)
            ->where(function ($q) use ($periodStart) {
                $q->whereNull('end_date')
                  ->orWhere('end_date', '>=', $periodStart);
            })
            ->orderBy('effective_date', 'desc')
            ->first();

        if (!$rate) {
            $rate = $employee->basicRates()
                ->orderBy('effective_date', 'desc')
                ->first();
        }

        return $rate;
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
     * Hindi pwede kapag closed na ang cutoff.
     *
     * Period lookup is by period_id (primary key), kaya gumagana rin
     * sa legacy periods.
     */
    public function reopen(EmployeePayroll $payroll): EmployeePayroll
    {
        return DB::transaction(function () use ($payroll) {

            $period = PayrollPeriod::query()
                ->where('period_id', $payroll->period_id)
                ->lockForUpdate()
                ->firstOrFail();

            $this->assertPeriodOpen($period);

            $payroll->update([
                'payroll_status' => 'pending',
            ]);

            return $payroll->fresh();
        });
    }

    /**
     * Build employee_payroll payload from computation result.
     *
     * Includes snapshot columns:
     * - daily_rate_snapshot
     * - hourly_rate_snapshot
     * - monthly_rate_snapshot
     * - employee_name_snapshot
     * - tax_status_snapshot
     * - sss_no_snapshot
     * - philhealth_no_snapshot
     * - pagibig_no_snapshot
     * - tin_no_snapshot
     * - account_no_snapshot
     */
    private function buildPayload(array $computed, array $data, $employee, $rate): array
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

            // ============================================================
            // SNAPSHOT — capture employee state at payroll time
            // ============================================================
            'daily_rate_snapshot'    => $rate?->daily_rate,
            'hourly_rate_snapshot'   => $rate?->hourly_rate,
            'monthly_rate_snapshot'  => $rate?->monthly_rate,
            'employee_name_snapshot' => trim(
                ($employee->last_name ?? '') . ', ' .
                ($employee->first_name ?? '') . ' ' .
                ($employee->middle_name ?? '')
            ),
            'tax_status_snapshot'    => $employee->civil_status,
            'sss_no_snapshot'        => $employee->sss_no,
            'philhealth_no_snapshot' => $employee->philhealth_no,
            'pagibig_no_snapshot'    => $employee->pagibig_no,
            'tin_no_snapshot'        => $employee->tin_no,
            'account_no_snapshot'    => $employee->account_no,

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

            // Excess holiday / Sunday OT
            'excess_leg_hol_ot_hrs' => $inputs['excess_leg_hol_ot_hrs'] ?? 0,
            'excess_leg_hol_ot_pay' => $earnings['excess_legal_hol_ot_pay'] ?? 0,
            'excess_sun_leg_ot_hrs' => $inputs['excess_sun_leg_ot_hrs'] ?? 0,
            'excess_sun_leg_ot_pay' => $earnings['excess_sun_legal_ot_pay'] ?? 0,
            'excess_sun_sp_hrs'     => $inputs['excess_sun_sp_ot_hrs'] ?? 0,
            'excess_sun_sp_pay'     => $earnings['excess_sun_special_ot_pay'] ?? 0,

            // ============================================================
            // Night differential / premium combinations (hours + pay)
            // ============================================================
            // LH ND (H_ND)
            'leg_hol_nd_hrs'          => $inputs['leg_hol_nd_hrs'] ?? 0,
            'leg_hol_nd_pay'          => $earnings['leg_hol_nd_pay'] ?? 0,
            // SH ND (SH_ND)
            'sp_hol_nd_hrs'           => $inputs['sp_hol_nd_hrs'] ?? 0,
            'sp_hol_nd_pay'           => $earnings['sp_hol_nd_pay'] ?? 0,
            // WDO ND OT (WDO_ND_OT)
            'rest_day_nd_ot_hrs'      => $inputs['rest_day_nd_ot_hrs'] ?? 0,
            'rest_day_nd_ot_pay'      => $earnings['rest_day_nd_ot_pay'] ?? 0,
            // WDO ND (WDO_ND)
            'rest_day_nd_hrs'         => $inputs['rest_day_nd_hrs'] ?? 0,
            'rest_day_nd_pay'         => $earnings['rest_day_nd_pay'] ?? 0,
            // ND OT (ND_OT)
            'nd_ot_hrs'               => $inputs['nd_ot_hrs'] ?? 0,
            'nd_ot_pay'               => $earnings['nd_ot_pay'] ?? 0,
            // SH WDO ND (SH_WDO_ND)
            'sp_hol_rest_day_nd_hrs'  => $inputs['sp_hol_rest_day_nd_hrs'] ?? 0,
            'sp_hol_rest_day_nd_pay'  => $earnings['sp_hol_rest_day_nd_pay'] ?? 0,
            // LH WDO ND (LH_WDO_ND)
            'leg_hol_rest_day_nd_hrs' => $inputs['leg_hol_rest_day_nd_hrs'] ?? 0,
            'leg_hol_rest_day_nd_pay' => $earnings['leg_hol_rest_day_nd_pay'] ?? 0,
            // SH NDOT (SH_NDOT)
            'sp_hol_nd_ot_hrs'        => $inputs['sp_hol_nd_ot_hrs'] ?? 0,
            'sp_hol_nd_ot_pay'        => $earnings['sp_hol_nd_ot_pay'] ?? 0,

            'ot_no_prem_hrs'   => $inputs['ot_no_prem_hrs'] ?? 0,
            'ot_no_prem_pay'   => $earnings['ot_without_premium_pay'] ?? 0,
            'salary_adj'       => $earnings['salary_adjustment'] ?? 0,
            'incentive_pay'    => $earnings['incentive_pay'] ?? 0,

            // SIL and Commission (encode only)
            'sil_pay'          => $earnings['sil_pay'] ?? 0,
            'commission_pay'   => $earnings['commission_pay'] ?? 0,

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
            'deduct_tax'        => (bool) ($switches['deduct_tax'] ?? true),

            // Status
            'payroll_status' => 'done',
            'entry_by'       => Auth::id() ?? 1,
            'entry_date'     => now(),
        ];
    }
}