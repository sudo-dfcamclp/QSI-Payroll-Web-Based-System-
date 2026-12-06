<?php
namespace App\Services\Payroll;
use App\Models\ClientMaster;
use App\Models\EmployeeMaster;
use App\Models\EmployeePayroll;
use App\Models\PayrollPeriod;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PayrollComputationService {
    private const DEFAULT_MONTHLY_DIVISOR_DAYS = 313;
    private const DEFAULT_HOURS_DIVISOR = 8;

    protected EarningsService $earnings;
    protected DeductionService $deductions;
    protected TaxService $tax;
    protected OtherDeductionService $otherDeductions;

    public function __construct(EarningsService $earnings, DeductionService $deductions, TaxService $tax, OtherDeductionService $otherDeductions) {
        $this->earnings = $earnings;
        $this->deductions = $deductions;
        $this->tax = $tax;
        $this->otherDeductions = $otherDeductions;
    }

    public function compute(array $data): array {
        $employee = EmployeeMaster::with('basicRates')->where('emp_id', $data['emp_id'])->where('client_id', $data['client_id'])->firstOrFail();
        $period = PayrollPeriod::where('period_id', $data['period_id'])->where('client_id', $data['client_id'])->firstOrFail();
        $client = ClientMaster::with('payrollConfig')->where('client_id', $data['client_id'])->firstOrFail();

        $config = $client->payrollConfig;
        if (!$config) {
            throw ValidationException::withMessages(['client_id' => 'Payroll configuration not found for this client.']);
        }

        $rate = $this->getCurrentRate($employee);
        $inputs = $this->normalizeInputs($data['inputs'] ?? []);
        $ctx = $this->buildContext($rate, $config);

        $switches = [
            'deduct_sss' => array_key_exists('deduct_sss', $data['inputs'] ?? []) ? $this->toBool($data['inputs']['deduct_sss']) : null,
            'deduct_pagibig' => array_key_exists('deduct_pagibig', $data['inputs'] ?? []) ? $this->toBool($data['inputs']['deduct_pagibig']) : null,
            'deduct_philhealth' => array_key_exists('deduct_philhealth', $data['inputs'] ?? []) ? $this->toBool($data['inputs']['deduct_philhealth']) : null,
            'deduct_tax' => array_key_exists('deduct_tax', $data['inputs'] ?? []) ? $this->toBool($data['inputs']['deduct_tax']) : null,
        ];

        if ($switches['deduct_sss'] === null || $switches['deduct_pagibig'] === null || $switches['deduct_philhealth'] === null || $switches['deduct_tax'] === null) {
            $dbSettings = DB::table('employee_payroll_settings')
                ->where('emp_id', $employee->emp_id)
                ->where('period_id', $period->period_id)
                ->where('client_id', $employee->client_id)
                ->first();

            if ($dbSettings) {
                $switches['deduct_sss'] = $switches['deduct_sss'] ?? (bool) $dbSettings->deduct_sss;
                $switches['deduct_pagibig'] = $switches['deduct_pagibig'] ?? (bool) $dbSettings->deduct_pagibig;
                $switches['deduct_philhealth'] = $switches['deduct_philhealth'] ?? (bool) $dbSettings->deduct_philhealth;
                $switches['deduct_tax'] = $switches['deduct_tax'] ?? (bool) ($dbSettings->deduct_tax ?? true);
            } else {
                $switches['deduct_sss'] = $switches['deduct_sss'] ?? true;
                $switches['deduct_pagibig'] = $switches['deduct_pagibig'] ?? true;
                $switches['deduct_philhealth'] = $switches['deduct_philhealth'] ?? true;
                $switches['deduct_tax'] = $switches['deduct_tax'] ?? true;
            }
        }

        $inputs['deduct_sss'] = $switches['deduct_sss'];
        $inputs['deduct_pagibig'] = $switches['deduct_pagibig'];
        $inputs['deduct_philhealth'] = $switches['deduct_philhealth'];
        $inputs['deduct_tax'] = $switches['deduct_tax'];

        $e = $this->earnings->compute($inputs, $rate, $config, $ctx);

        $contributionOverrides = is_array($data['contribution_overrides'] ?? null) ? $data['contribution_overrides'] : [];
        foreach (['deduct_sss' => 'sss', 'deduct_pagibig' => 'pagibig', 'deduct_philhealth' => 'philhealth'] as $switch => $contribution) {
            if ($inputs[$switch] === false) {
                $contributionOverrides[$contribution] = true;
            }
        }

        // ⬇️ CHANGED: pass absent_deduction and tardy_deduction
        $deductions = $this->deductions->compute(
            $rate,
            $config,
            $ctx,
            $e['gross_pay'],
            $e['basic_pay'],
            $period,
            $contributionOverrides,
            $inputs,
            $e['absent_deduction'],
            $e['tardy_deduction']
        );
        // ⬆️ END CHANGE

        $taxableIncome = $e['gross_pay'];
        if (!empty($config->exclude_sss_pagibig_from_tax)) {
            $taxableIncome -= ($deductions['sss_ee'] + $deductions['pagibig_ee'] + $deductions['philhealth_ee']);
        }

        // Withholding tax:
        //  - CHECKED   -> auto-compute mula sa tax_config (TaxService)
        //  - UNCHECKED -> manual encode (inputs.wtax, default 0)
        if ($inputs['deduct_tax'] === false) {
            $tax = [
                'amount' => $this->money($inputs['wtax']),
                'debug' => ['manual' => true, 'warnings' => []],
            ];
        } else {
            $tax = $this->tax->compute(
                $employee, $rate, $config, $period, $taxableIncome,
                $e['premium']['regular_ot'] + $e['premium']['sunday_ot'],
                $data, $data['min_wage_rate'] ?? config('payroll.min_wage_rate', 0),
                $ctx
            );
        }

        // ⬇️ CHANGED: kunin ang existing payroll_id para maibalik (virtual) sa balance
        // ang nabawas na ng payroll na ito. Tama ang preview sa Done / Reopened na payroll.
        $existingPayrollId = EmployeePayroll::query()
            ->where('client_id', $employee->client_id)
            ->where('period_id', $period->period_id)
            ->where('emp_id', $employee->emp_id)
            ->value('payroll_id');

        $databaseDeductions = $this->otherDeductions->getForPayroll(
            (int) $employee->emp_id,
            (int) $employee->client_id,
            $period->start_date->toDateString(),
            $period->end_date->toDateString(),
            $existingPayrollId ? (int) $existingPayrollId : null
        );
        // ⬆️ END CHANGE

        $otherDeductionResult = $this->mergeOtherDeductions($databaseDeductions, $inputs['other_deductions']);

        $otherDeductions = $otherDeductionResult['total'];
        $overUnderPay = $this->money($inputs['over_under_pay']);

        $totalDeductions = $this->money(
            $otherDeductions +
            $overUnderPay + $deductions['sss_ee'] + $deductions['philhealth_ee'] +
            $deductions['pagibig_ee'] + $tax['amount']
        );
        $netPay = $this->money($e['gross_pay'] - $totalDeductions);

        return [
            'employee' => ['emp_id' => $employee->emp_id, 'name' => trim(($employee->first_name ?? '') . ' ' . ($employee->last_name ?? ''))],
            'period' => ['period_id' => $period->period_id, 'start_date' => $period->start_date, 'end_date' => $period->end_date],
            'rate' => [
                'rate_basis' => $rate->rate_basis, 'monthly_rate' => $rate->monthly_rate,
                'daily_rate' => $rate->daily_rate, 'hourly_rate' => $rate->hourly_rate,
                'hourly_base' => $this->money($ctx['hourly_base'], 6), 'daily_base' => $this->money($ctx['daily_base'], 6)
            ],
            'inputs' => $inputs,
            'earnings' => [
                'basic_pay' => $e['basic_pay'], 'regular_ot_pay' => $e['premium']['regular_ot'],
                'night_diff_pay' => $e['premium']['night_diff'], 'rest_day_ot_pay' => $e['premium']['rest_day'],
                'sunday_ot_pay' => $e['premium']['sunday_ot'], 'regular_holiday_pay' => $e['premium']['legal'],
                'regular_holiday_ot_pay' => $e['premium']['legal_ot'], 'special_holiday_pay' => $e['premium']['special'],
                'special_holiday_ot_pay' => $e['premium']['special_ot'], 'excess_ot_pay' => $e['premium']['excess_ot'],
                'excess_sun_legal_ot_pay' => $e['premium']['excess_sun_legal'], 'excess_legal_hol_ot_pay' => $e['premium']['excess_legal_hol'],
                'excess_sun_special_ot_pay' => $e['premium']['excess_sun_special'], 'ot_without_premium_pay' => $e['premium']['ot_no_premium'],

                // Night differential / premium combinations (8)
                'leg_hol_nd_pay' => $e['nd_combos']['lh_nd'],
                'sp_hol_nd_pay' => $e['nd_combos']['sh_nd'],
                'rest_day_nd_ot_pay' => $e['nd_combos']['wdo_nd_ot'],
                'rest_day_nd_pay' => $e['nd_combos']['wdo_nd'],
                'nd_ot_pay' => $e['nd_combos']['nd_ot'],
                'sp_hol_rest_day_nd_pay' => $e['nd_combos']['sh_wdo_nd'],
                'leg_hol_rest_day_nd_pay' => $e['nd_combos']['lh_wdo_nd'],
                'sp_hol_nd_ot_pay' => $e['nd_combos']['sh_ndot'],

                'allowance' => $this->money($e['fixed_allowance']), 'allowances' => $e['allowances'],
                'load_allow' => $this->money($inputs['load_allow']), 'meal_allow' => $this->money($inputs['meal_allow']),
                'transpo_allow' => $this->money($inputs['transpo_allow']), 'salary_adjustment' => $this->money($inputs['salary_adj']),
                'incentive_pay' => $this->money($inputs['incentive_pay']),

                // ✅ SIL and Commission (encode only, no formula)
                'sil_pay' => $e['sil_pay'],
                'commission_pay' => $e['commission_pay'],

                'thirteenth_month_pay' => $e['thirteenth_month_pay']
            ],
            'deductions' => [
                'absent_ded' => $e['absent_deduction'], 'tardy_ded' => $e['tardy_deduction'],
                'sss_ee' => $deductions['sss_ee'], 'philhealth_ee' => $deductions['philhealth_ee'],
                'pagibig_ee' => $deductions['pagibig_ee'], 'wtax' => $tax['amount'],
                'other_deductions' => $otherDeductions, 'over_under_pay' => $overUnderPay,
                'total_ded' => $totalDeductions
            ],
            'other_deduction_details' => $otherDeductionResult['database_details'],
            'manual_other_deduction_details' => $otherDeductionResult['manual_details'],
            'contributions' => $deductions,
            'summary' => [
                'earnings_before_absent_tardy' => $e['earnings_before_absent_tardy'],
                'gross_pay' => $e['gross_pay'], 'thirteenth_in_gross' => $e['thirteenth_in_gross'],
                'taxable_income' => $this->money($taxableIncome), 'total_deductions' => $totalDeductions,
                'net_pay' => $netPay
            ],
            'tax_debug' => $tax['debug'] ?? [],
            'switches' => $switches,
        ];
    }

    // Array ang tinatanggap para tugma sa OtherDeductionService
    private function mergeOtherDeductions(array $databaseDeductions, array $manualDeductions): array
    {
        $databaseDeductions = collect($databaseDeductions); // convert to collection

        $databaseById = $databaseDeductions->keyBy('id');
        $editedIds = [];
        $manualDetails = [];
        $databaseDetails = [];

        foreach ($manualDeductions as $index => $manual) {
            $amount = $this->num($manual['amount'] ?? 0);
            if (!is_finite($amount) || $amount < 0) {
                throw ValidationException::withMessages(["inputs.other_deductions.{$index}.amount" => 'Invalid deduction amount.']);
            }

            $deductionId = isset($manual['id']) && $manual['id'] !== '' ? (int) $manual['id'] : null;

            if ($deductionId !== null) {
                if ($deductionId <= 0 || !$databaseById->has($deductionId)) {
                    throw ValidationException::withMessages(["inputs.other_deductions.{$index}.id" => 'Invalid or unavailable employee deduction.']);
                }
                if (isset($editedIds[$deductionId])) {
                    throw ValidationException::withMessages(["inputs.other_deductions.{$index}.id" => 'Duplicate employee deduction.']);
                }

                $editedIds[$deductionId] = true;
                $databaseDeduction = $databaseById->get($deductionId);

                // ⬇️ CHANGED: i-cap sa min(balance, payment) para tugma sa
                // validation ng OtherDeductionService::applyBalancesAfterPayrollSaved
                $balance = round((float) $databaseDeduction->balance, 2);
                $payment = round((float) $databaseDeduction->payment, 2);
                $limit = min($balance, $payment);

                if ($amount > $limit) {
                    throw ValidationException::withMessages(["inputs.other_deductions.{$index}.amount" => "Deduction amount exceeds the allowed payment or remaining balance for deduction ID {$deductionId}."]);
                }
                // ⬆️ END CHANGE

                $databaseDeduction->amount = $this->money($amount);
                $databaseDetails[] = $databaseDeduction;
                continue;
            }

            $type = trim((string) ($manual['type'] ?? ''));
            if ($type === '' && $amount > 0) {
                throw ValidationException::withMessages(["inputs.other_deductions.{$index}.type" => 'Deduction type is required.']);
            }

            if ($amount > 0) {
                $manualDetails[] = ['id' => null, 'type' => $type, 'amount' => $this->money($amount)];
            }
        }

        foreach ($databaseDeductions as $deduction) {
            if (!isset($editedIds[(int) $deduction->id])) {
                $databaseDetails[] = $deduction;
            }
        }

        $databaseTotal = $this->otherDeductions->calculateTotal(collect($databaseDetails));
        $manualTotal = $this->money(collect($manualDetails)->sum('amount'));

        return [
            'total' => $this->money($databaseTotal + $manualTotal),
            'database_details' => collect($databaseDetails)->values()->toArray(),
            'manual_details' => collect($manualDetails)->values()->toArray()
        ];
    }

    private function normalizeInputs(array $inputs): array {
        $fields = [
            'days_present', 'days_absent', 'hours_worked', 'ot_hrs', 'excess_ot_hrs',
            'night_diff_ot', 'rest_day_ot_hrs', 'sunday_ot', 'sp_hol_hrs', 'sp_hol_ot_hrs',
            'excess_sp_hol_ot_hrs', 'leg_hol_hrs', 'leg_hol_ot_hrs', 'excess_leg_hol_ot_hrs',
            'excess_sun_leg_ot_hrs', 'excess_sun_sp_ot_hrs', 'ot_no_prem_hrs',

            // Night differential / premium combinations (8)
            'leg_hol_nd_hrs',          // LH ND
            'sp_hol_nd_hrs',           // SH ND
            'rest_day_nd_ot_hrs',      // WDO ND OT
            'rest_day_nd_hrs',         // WDO ND
            'nd_ot_hrs',               // ND OT
            'sp_hol_rest_day_nd_hrs',  // SH WDO ND
            'leg_hol_rest_day_nd_hrs', // LH WDO ND
            'sp_hol_nd_ot_hrs',        // SH NDOT

            'tardy_hrs', 'salary_adj', 'incentive_pay',
            'thirteenth_month_pay', 'allowance', 'load_allow', 'meal_allow',
            'transpo_allow', 'over_under_pay', 'sss_ee', 'sss_er', 'pagibig_ee', 'pagibig_er',
            'philhealth_ee', 'philhealth_er',

            // Manual withholding tax (gamit lang kapag naka-uncheck ang Tax switch)
            'wtax',

            // ✅ SIL and Commission (encode only)
            'sil_pay', 'commission_pay',
        ];

        $normalized = [];
        foreach ($fields as $field) {
            $normalized[$field] = $this->num($inputs[$field] ?? 0);
        }

        $normalized['sp_hol_hrs'] = $this->num($inputs['sp_hol_hrs'] ?? $inputs['sp_hol_days'] ?? 0);
        $normalized['leg_hol_hrs'] = $this->num($inputs['leg_hol_hrs'] ?? $inputs['leg_hol_days'] ?? 0);
        $normalized['excess_sun_sp_ot_hrs'] = $this->num($inputs['excess_sun_sp_ot_hrs'] ?? $inputs['excess_sp_hol_ot_hrs'] ?? $normalized['excess_sun_sp_ot_hrs']);

        foreach (['deduct_sss', 'deduct_pagibig', 'deduct_philhealth', 'deduct_tax'] as $switch) {
            $normalized[$switch] = array_key_exists($switch, $inputs) ? $this->toBool($inputs[$switch]) : null;
        }

        $normalized['other_deductions'] = is_array($inputs['other_deductions'] ?? null) ? $inputs['other_deductions'] : [];
        return $normalized;
    }

    private function getCurrentRate($employee) {
        $rate = $employee->basicRates->sortByDesc('effective_date')->first();
        $pick = function (string $key, $default = null) use ($rate, $employee) {
            return $rate->{$key} ?? $employee->{$key} ?? $default;
        };

        if (!$rate) {
            return (object) [
                'rate_basis' => 'Daily', 'monthly_rate' => 0.0, 'daily_rate' => 0.0, 'hourly_rate' => 0.0,
                'exp_tax' => 0.0, 'tax_code' => 'Z', 'allowance' => 0.0,
                'ot_no_tax' => false, 'sss_ded_is_monthly' => false,
                'hourly_13th_month_rate' => 0.0, 'ecola_rate' => 0.0
            ];
        }

        return (object) [
            'rate_basis' => $rate->rate_basis ?: 'Daily',
            'monthly_rate' => (float) ($rate->monthly_rate ?? 0),
            'daily_rate' => (float) ($rate->daily_rate ?? 0),
            'hourly_rate' => (float) ($rate->hourly_rate ?? 0),
            'exp_tax' => (float) $pick('exp_tax', 0),
            'tax_code' => $pick('tax_code') ?: 'Z',
            'allowance' => (float) $pick('allowance', 0),
            'ot_no_tax' => (bool) $pick('ot_no_tax', false),
            'sss_ded_is_monthly' => (bool) $pick('sss_ded_is_monthly', false),
            'hourly_13th_month_rate' => (float) $pick('hourly_13th_month_rate', 0),
            'ecola_rate' => (float) $pick('ecola_rate', 0),
        ];
    }

    private function buildContext($rate, $config): array {
        $basis = strtolower($rate->rate_basis ?? 'daily');
        $divisorDays = (float) (($config->monthly_divisor_days ?? null) ?: self::DEFAULT_MONTHLY_DIVISOR_DAYS);
        $hoursDivisor = (float) (($config->legacy_hours_divisor ?? null) ?: self::DEFAULT_HOURS_DIVISOR);
        $monthly = (float) $rate->monthly_rate;

        if ($basis === 'monthly') {
            $hourlyBase = $monthly * 12 / $divisorDays / $hoursDivisor;
            $dailyBase = $monthly * 12 / $divisorDays;
        } elseif ($basis === 'hourly') {
            $hourlyBase = (float) $rate->hourly_rate;
            $dailyBase = (float) $rate->hourly_rate;
        } else {
            $hourlyBase = (float) $rate->hourly_rate;
            $dailyBase = (float) $rate->daily_rate;
        }

        return [
            'basis' => $basis, 'cutoffs' => $this->resolveCutoffs($config),
            'monthly_rate' => $monthly, 'daily_rate' => (float) $rate->daily_rate,
            'hourly_base' => $hourlyBase, 'daily_base' => $dailyBase,
            'work_days_per_year' => (float) (($config->working_days_per_year ?? null) ?: 303),
            'work_hrs_per_day' => (float) (($config->hours_per_day ?? null) ?: 8),
            'days_per_month' => (float) (($config->working_days_per_month ?? null) ?: 26),
            'ecola_rate' => (float) ($rate->ecola_rate ?? 0),
        ];
    }

    private function resolveCutoffs($config): int {
        $configured = (int) ($config->cutoff_period ?? 0);
        if (in_array($configured, [1, 2, 4], true)) { return $configured; }

        $frequency = strtolower(trim((string) ($config->payroll_frequency ?? '')));
        if (str_contains($frequency, 'week')) return 4;
        if (str_contains($frequency, 'semi')) return 2;
        return 1;
    }

    private function computeOtherDeductions(array $deductions): float {
        $total = 0;
        foreach ($deductions as $deduction) { $total += $this->num($deduction['amount'] ?? 0); }
        return $this->money($total);
    }

    private function toBool($value): bool {
        if (is_bool($value)) return $value;
        if (is_string($value)) { return in_array(strtolower(trim($value)), ['1', 'true', 'yes', 'y', 'on', '-1'], true); }
        return (bool) $value;
    }

    private function num($value): float {
        if ($value === null || $value === '') return 0.0;
        if (is_string($value)) { $value = str_replace([',', ' ', '₱'], '', $value); }
        return is_numeric($value) ? (float) $value : 0.0;
    }

    private function money($value, int $precision = 2): float {
        return round((float) $value, $precision);
    }
}