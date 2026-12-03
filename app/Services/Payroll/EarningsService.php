<?php

namespace App\Services\Payroll;

class EarningsService
{
    /** @var array<string, array{configured: float, used: float, defaulted: bool}> */
    private array $rateLog = [];

    /** @var string[] */
    private array $warnings = [];

    /**
     * Night Differential / Premium combinations.
     *
     * key => [input key, client config column, multiply by night_differential_rate?, fallback config column]
     *
     * multiplyByNd = true  -> pay = hourly × config_rate × night_differential_rate × hrs
     *                         (config rate ay pure multiplier, hal. 2.00 = 200%, 1.30 = 130%)
     * multiplyByNd = false -> pay = hourly × config_rate × hrs
     *                         (config rate ay kasama na ang ND, hal. 1.859, 0.13, 1.375)
     */
    private const ND_COMBOS = [
        'lh_nd'     => ['leg_hol_nd_hrs',          'nd_legal_holiday_rate',      true,  'legal_holiday_rate'],
        'sh_nd'     => ['sp_hol_nd_hrs',           'nd_special_holiday_rate',    true,  'special_holiday_rate'],
        'wdo_nd_ot' => ['rest_day_nd_ot_hrs',      'nd_rest_day_ot_rate',        false, null],
        'wdo_nd'    => ['rest_day_nd_hrs',         'nd_rest_day_rate',           false, null],
        'nd_ot'     => ['nd_ot_hrs',               'nd_overtime_rate',           false, null],
        'sh_wdo_nd' => ['sp_hol_rest_day_nd_hrs',  'nd_special_rest_day_rate',   false, null],
        'lh_wdo_nd' => ['leg_hol_rest_day_nd_hrs', 'nd_legal_rest_day_rate',     false, null],
        'sh_ndot'   => ['sp_hol_nd_ot_hrs',        'nd_special_holiday_ot_rate', false, null],
    ];

    public function compute(array $inputs, $rate, $config, array $ctx): array
    {
        $this->rateLog = [];
        $this->warnings = [];

        $basicPay = $this->computeBasicPay($inputs, $rate, $ctx);
        $premium = $this->computePremiumEarnings($inputs, $ctx, $config);

        // Night Differential / Premium combinations (8)
        $nd = $this->computeNdCombos($inputs, $rate, $config, $ctx);
        $ndTotal = $this->money(array_sum($nd));
        $lhNdPay = $nd['lh_nd'];

        $fixedAllowance = $this->resolveFixedAllowance($inputs, $rate, $ctx);
        $allowances = $this->money(
            $fixedAllowance
            + $inputs['load_allow']
            + $inputs['meal_allow']
            + $inputs['transpo_allow']
        );

        $adjustments = $this->money($inputs['salary_adj'] + $inputs['incentive_pay']);

        $absentDeduction = $this->money($inputs['days_absent'] * $ctx['daily_base']);
        $tardyDeduction = $this->money($inputs['tardy_hrs'] * $ctx['hourly_base']);

        $thirteenthMonthPay = $this->computeThirteenthMonth(
            $inputs, $rate, $config, $ctx, $basicPay, $tardyDeduction
        );

        $thirteenthInGross = $this->cfgFlag(
            $config,
            ['add_13th_month_to_gross_pay', 'display_13th_month_pay', 'display_13th_month', 'display13monthpay'],
            false
        );

        $earningsBeforeAbsentTardy = $this->money(
            $basicPay
            + $premium['total']
            + $ndTotal
            + $allowances
            + $adjustments
            + ($thirteenthInGross ? $thirteenthMonthPay : 0)
        );

        $grossPay = $this->money(
            $earningsBeforeAbsentTardy - $absentDeduction - $tardyDeduction
        );

        return [
            'basic_pay' => $basicPay,
            'premium' => $premium,
            'lh_nd_pay' => $lhNdPay,        // kept for backward compatibility
            'nd_combos' => $nd,             // lahat ng 8 ND pays
            'nd_combos_total' => $ndTotal,
            'fixed_allowance' => $fixedAllowance,
            'allowances' => $allowances,
            'adjustments' => $adjustments,
            'absent_deduction' => $absentDeduction,
            'tardy_deduction' => $tardyDeduction,
            'thirteenth_month_pay' => $thirteenthMonthPay,
            'thirteenth_in_gross' => $thirteenthInGross,
            'earnings_before_absent_tardy' => $earningsBeforeAbsentTardy,
            'gross_pay' => $grossPay,
            'debug' => [
                'rates_used' => $this->rateLog,
                'warnings' => array_values(array_unique($this->warnings)),
            ]
        ];
    }

    private function computeBasicPay(array $inputs, $rate, array $ctx): float
    {
        switch ($ctx['basis']) {
            case 'hourly':
                $hours = $inputs['hours_worked'] > 0
                    ? $inputs['hours_worked']
                    : $inputs['days_present'];
                return $this->money($hours * (float) $rate->hourly_rate);

            case 'monthly':
                return $this->money((float) $rate->monthly_rate / max(1, $ctx['cutoffs']));

            default:
                return $this->money($inputs['days_present'] * (float) $rate->daily_rate);
        }
    }

    /**
     * Hourly base para sa ND combos (RATE / 8).
     * Gumagamit ng $ctx['hourly_base'] (tama para sa daily, monthly at hourly basis).
     * Fallback: daily_rate / hours_per_day.
     */
    private function ndHourlyBase(array $ctx, $rate, $config): float
    {
        $hourlyBase = (float) ($ctx['hourly_base'] ?? 0);
        if ($hourlyBase > 0) return $hourlyBase;

        $hoursPerDay = (float) ($config->hours_per_day ?? 8);
        if ($hoursPerDay <= 0) $hoursPerDay = 8;

        return (float) $rate->daily_rate / $hoursPerDay;
    }

    /**
     * Compute lahat ng Night Differential / Premium combinations.
     *
     * LH ND      = RATE/8 × nd_legal_holiday_rate (2.00)   × ND (0.10) × hrs
     * SH ND      = RATE/8 × nd_special_holiday_rate (1.30) × ND (0.10) × hrs
     * WDO ND OT  = RATE/8 × nd_rest_day_ot_rate (1.859)               × hrs
     * WDO ND     = RATE/8 × nd_rest_day_rate (0.13)                   × hrs
     * ND OT      = RATE/8 × nd_overtime_rate (1.375)                  × hrs
     * SH WDO ND  = RATE/8 × nd_special_rest_day_rate (0.15)           × hrs
     * LH WDO ND  = RATE/8 × nd_legal_rest_day_rate (0.26)             × hrs
     * SH NDOT    = RATE/8 × nd_special_holiday_ot_rate (1.859)        × hrs
     *
     * @return array<string, float>
     */
    private function computeNdCombos(array $inputs, $rate, $config, array $ctx): array
    {
        $hourlyBase = $this->ndHourlyBase($ctx, $rate, $config);
        $ndRate = (float) ($config->night_differential_rate ?? 0);

        $results = [];

        foreach (self::ND_COMBOS as $name => [$inputKey, $configKey, $multiplyByNd, $fallbackKey]) {
            $hours = (float) ($inputs[$inputKey] ?? 0);

            if ($hours <= 0) {
                $results[$name] = 0.00;
                continue;
            }

            $configured = (float) ($config->{$configKey} ?? 0);
            $used = $configured;
            $defaulted = false;

            if ($used == 0.0 && $fallbackKey !== null) {
                $used = (float) ($config->{$fallbackKey} ?? 0);
                $defaulted = $used != 0.0;
            }

            $this->rateLog[$configKey] = [
                'configured' => $configured,
                'used' => $used,
                'defaulted' => $defaulted,
            ];

            if ($used == 0.0) {
                $this->warnings[] = "RATE_MISSING: {$configKey} is 0/null in client_payroll_config — pay will be 0.";
            }

            if ($multiplyByNd) {
                $this->rateLog['night_differential_rate'] = [
                    'configured' => $ndRate,
                    'used' => $ndRate,
                    'defaulted' => false,
                ];

                if ($ndRate == 0.0) {
                    $this->warnings[] = 'RATE_MISSING: night_differential_rate is 0/null in client_payroll_config — pay will be 0.';
                }

                $results[$name] = $this->money($hourlyBase * $used * $ndRate * $hours);
            } else {
                $results[$name] = $this->money($hourlyBase * $used * $hours);
            }
        }

        return $results;
    }

    private function computePremiumEarnings(array $inputs, array $ctx, $config): array
    {
        $rate = fn (string $key, ?float $default) => $this->clientRate($config, $key, $default);

        $regularOt = $this->premiumPay($inputs['ot_hrs'], $rate('regular_overtime_rate', 0.0), 0.0, $ctx);
        $nightDiff = $this->premiumPay($inputs['night_diff_ot'], $rate('night_differential_rate', 0.0), 0.0, $ctx);
        $restDay = $this->premiumPay($inputs['rest_day_ot_hrs'], $rate('rest_day_rate', 0.0), 0.0, $ctx);

        $sundayOt = $this->premiumPay(
            $inputs['sunday_ot'],
            $rate('rest_day_overtime_rate', 0.0),
            0.0,
            $ctx
        );

        $special = $this->premiumPay($inputs['sp_hol_hrs'], $rate('special_holiday_rate', 0.0), 0.0, $ctx);
        $legal = $this->premiumPay($inputs['leg_hol_hrs'], $rate('legal_holiday_rate', 0.0), 0.0, $ctx);
        $specialOt = $this->premiumPay($inputs['sp_hol_ot_hrs'], $rate('special_holiday_overtime_rate', 0.0), 0.0, $ctx);
        $legalOt = $this->premiumPay($inputs['leg_hol_ot_hrs'], $rate('legal_holiday_overtime_rate', 0.0), 0.0, $ctx);

        $excessOt = $this->premiumPay($inputs['excess_ot_hrs'], $rate('special_holiday_rest_day_rate', 0.0), 0.0, $ctx);
        $excessSunSpecial = $this->premiumPay($inputs['excess_sun_sp_ot_hrs'], $rate('special_holiday_rest_day_overtime_rate', 0.0), 0.0, $ctx);
        $excessSunLegal = $this->premiumPay($inputs['excess_sun_leg_ot_hrs'], $rate('legal_holiday_rest_day_overtime_rate', 0.0), 0.0, $ctx);
        $excessLegalHol = $this->premiumPay($inputs['excess_leg_hol_ot_hrs'], $rate('legal_holiday_rest_day_rate', 0.0), 0.0, $ctx);
        $otNoPremium = $this->premiumPay($inputs['ot_no_prem_hrs'], $rate('ot_without_premium_rate', 0.0), 0.0, $ctx);

        return [
            'regular_ot' => $regularOt,
            'night_diff' => $nightDiff,
            'rest_day' => $restDay,
            'sunday_ot' => $sundayOt,
            'special' => $special,
            'legal' => $legal,
            'special_ot' => $specialOt,
            'legal_ot' => $legalOt,
            'excess_ot' => $excessOt,
            'excess_sun_legal' => $excessSunLegal,
            'excess_legal_hol' => $excessLegalHol,
            'excess_sun_special' => $excessSunSpecial,
            'ot_no_premium' => $otNoPremium,
            'total' => $this->money(
                $regularOt + $nightDiff + $restDay + $sundayOt
                + $special + $legal + $specialOt + $legalOt
                + $excessOt + $excessSunLegal + $excessLegalHol
                + $excessSunSpecial
            ),
        ];
    }

    private function premiumPay(float $hours, float $multiplier, ?float $default, array $ctx): float
    {
        if ($hours <= 0) return 0.00;
        if ($default !== null && $multiplier == 0.0) $multiplier = $default;

        $base = $hours * $ctx['hourly_base'];

        return $this->money($multiplier * $base);
    }

    private function clientRate($config, string $key, ?float $default): float
    {
        $configured = (float) ($config->{$key} ?? 0);
        $used = $configured;
        $defaulted = false;

        if ($configured == 0.0 && $default !== null) {
            $used = $default;
            $defaulted = true;
        }

        if ($configured == 0.0 && $default === 0.0) {
            $this->warnings[] = "RATE_MISSING: {$key} is 0/null in client_payroll_config — pay will be 0.";
        }

        $this->rateLog[$key] = [
            'configured' => $configured,
            'used' => $used,
            'defaulted' => $defaulted,
        ];

        return $used;
    }

    private function resolveFixedAllowance(array $inputs, $rate, array $ctx): float
    {
        if ($inputs['allowance'] > 0) return $this->money($inputs['allowance']);

        $monthlyAllowance = (float) $rate->allowance;
        if ($monthlyAllowance <= 0 || $ctx['basis'] === 'daily') return 0.00;

        return $this->money(
            $ctx['basis'] === 'weekly' ? $monthlyAllowance / 4 : $monthlyAllowance / 2
        );
    }

    private function computeThirteenthMonth(array $inputs, $rate, $config, array $ctx, float $basicPay, float $tardyDeduction): float
    {
        if ($inputs['thirteenth_month_pay'] > 0) return $this->money($inputs['thirteenth_month_pay']);

        if (!$this->cfgFlag($config, ['include_13th_month_pay', 'with_13th_month', 'with_13th_month_pay', 'with13monthpay'], false)) return 0.00;

        $hourly13 = (float) $rate->hourly_13th_month_rate;
        $days = $inputs['days_present'];
        $daily = (float) $rate->daily_rate;

        if ($ctx['basis'] === 'monthly') {
            if ($hourly13 != 0.0) return $this->money($hourly13 - $tardyDeduction);

            $base = $basicPay - $tardyDeduction;

            return $this->money($base / 12);
        }

        if ($hourly13 != 0.0) return $this->money(($hourly13 - $tardyDeduction) * $days);
        if ($ctx['basis'] === 'hourly') return $this->money((($daily * $days) - $tardyDeduction) / 12 / 8);

        return $this->money((($daily * $days) - $tardyDeduction) / 12);
    }

    private function cfgFlag($config, array $keys, bool $default): bool
    {
        foreach ($keys as $key) {
            $value = $config->{$key} ?? null;
            if ($value !== null) return (bool) $value;
        }
        return $default;
    }

    private function money($value, int $precision = 2): float
    {
        return round((float) $value, $precision);
    }
}