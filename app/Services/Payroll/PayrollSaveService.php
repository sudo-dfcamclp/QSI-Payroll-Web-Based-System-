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

    public function save(array $data): EmployeePayroll
    {
        return DB::transaction(function () use ($data) {

            $period = $this->lockPeriodForClient(
                (int) $data['period_id'],
                (int) $data['client_id']
            );

            $this->assertPeriodOpen($period);

            $payroll = EmployeePayroll::query()
                ->where('client_id', $data['client_id'])
                ->where('period_id', $data['period_id'])
                ->where('emp_id', $data['emp_id'])
                ->lockForUpdate()
                ->first();

            if ($payroll) {
                $this->otherDeductionService
                    ->restorePreviousPayrollDeductions(
                        (int) $payroll->payroll_id,
                        (int) $data['emp_id'],
                        (int) $data['client_id']
                    );
            }

            $computed = $this->payrollComputationService->compute($data);

            $employee = EmployeeMaster::with('basicRates')
                ->where('emp_id', $data['emp_id'])
                ->firstOrFail();

            $rate = $this->getActiveRate($employee, $period);

            $payload = $this->buildPayload($computed, $data, $employee, $rate);

            if ($payroll) {
                $payroll->fill($payload);
                $payroll->save();
            } else {
                $payroll = EmployeePayroll::create($payload);
            }

            $this->applyOtherDeductionSnapshots(
                $payroll,
                $computed,
                $data
            );

            return $payroll->fresh();
        });
    }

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

    private function assertPeriodOpen(PayrollPeriod $period): void
    {
        if ($period->isClosed()) {
            throw ValidationException::withMessages([
                'period_id' => 'Closed na ang cutoff na ito. Hindi na pwedeng i-edit.',
            ]);
        }
    }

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

    private function applyOtherDeductionSnapshots(
        EmployeePayroll $payroll,
        array $computed,
        array $data
    ): void {
        $databaseDetails = $computed['other_deduction_details'] ?? [];

        $this->otherDeductionService->applyBalancesAfterPayrollSaved(
            (int) $data['emp_id'],
            (int) $data['client_id'],
            $databaseDetails,
            (int) $payroll->payroll_id
        );
    }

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

            // SNAPSHOT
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

            // Night differential / premium combinations (hours + pay)
            'leg_hol_nd_hrs'          => $inputs['leg_hol_nd_hrs'] ?? 0,
            'leg_hol_nd_pay'          => $earnings['leg_hol_nd_pay'] ?? 0,
            'sp_hol_nd_hrs'           => $inputs['sp_hol_nd_hrs'] ?? 0,
            'sp_hol_nd_pay'           => $earnings['sp_hol_nd_pay'] ?? 0,
            'rest_day_nd_ot_hrs'      => $inputs['rest_day_nd_ot_hrs'] ?? 0,
            'rest_day_nd_ot_pay'      => $earnings['rest_day_nd_ot_pay'] ?? 0,
            'rest_day_nd_hrs'         => $inputs['rest_day_nd_hrs'] ?? 0,
            'rest_day_nd_pay'         => $earnings['rest_day_nd_pay'] ?? 0,
            'nd_ot_hrs'               => $inputs['nd_ot_hrs'] ?? 0,
            'nd_ot_pay'               => $earnings['nd_ot_pay'] ?? 0,
            'sp_hol_rest_day_nd_hrs'  => $inputs['sp_hol_rest_day_nd_hrs'] ?? 0,
            'sp_hol_rest_day_nd_pay'  => $earnings['sp_hol_rest_day_nd_pay'] ?? 0,
            'leg_hol_rest_day_nd_hrs' => $inputs['leg_hol_rest_day_nd_hrs'] ?? 0,
            'leg_hol_rest_day_nd_pay' => $earnings['leg_hol_rest_day_nd_pay'] ?? 0,
            'sp_hol_nd_ot_hrs'        => $inputs['sp_hol_nd_ot_hrs'] ?? 0,
            'sp_hol_nd_ot_pay'        => $earnings['sp_hol_nd_ot_pay'] ?? 0,

            'ot_no_prem_hrs'   => $inputs['ot_no_prem_hrs'] ?? 0,
            'ot_no_prem_pay'   => $earnings['ot_without_premium_pay'] ?? 0,
            'salary_adj'       => $earnings['salary_adjustment'] ?? 0,
            'incentive_pay'    => $earnings['incentive_pay'] ?? 0,

            // ✅ SIL, Commission, Cover Up
            'sil_pay'          => $earnings['sil_pay'] ?? 0,
            'commission_pay'   => $earnings['commission_pay'] ?? 0,
            'cover_up_pay'     => $earnings['cover_up_pay'] ?? 0,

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
            'deduct_cover_up'   => (bool) ($switches['deduct_cover_up'] ?? false), // ✅ Cover Up switch

            // Status
            'payroll_status' => 'done',
            'entry_by'       => Auth::id() ?? 1,
            'entry_date'     => now(),
        ];
    }
}