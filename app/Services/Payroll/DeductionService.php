<?php

namespace App\Services\Payroll;

use App\Models\PayrollPagibigConfig;
use App\Models\PayrollPhilhealthConfig;
use App\Models\PayrollSssConfig;
use Illuminate\Support\Carbon;

class DeductionService
{
    private array $warnings = [];

    public function compute(
        $rate,
        $config,
        array $ctx,
        float $grossPay,
        float $basicPay,
        $period,
        array $overrides = [],
        array $inputs = [],
        float $absentDeduction = 0,
        float $tardinessDeduction = 0
    ): array {
        $this->warnings = [];
        $result = [
            'sss_ee' => 0.00, 'sss_er' => 0.00, 'sss_er_base' => 0.00, 'ecc_er' => 0.00,
            'philhealth_ee' => 0.00, 'philhealth_er' => 0.00,
            'pagibig_ee' => 0.00, 'pagibig_er' => 0.00,
            'debug' => ['warnings' => []]
        ];

        $sssEnabled = $this->isContributionEnabled($config->withhold_sss ?? null) && ($inputs['deduct_sss'] ?? true);
        $pagibigEnabled = $this->isContributionEnabled($config->withhold_pagibig ?? null) && ($inputs['deduct_pagibig'] ?? true);
        $philhealthEnabled = $this->isContributionEnabled($config->withhold_philhealth ?? null) && ($inputs['deduct_philhealth'] ?? true);

        $periodDate = $period->end_date ? Carbon::parse($period->end_date)->format('Y-m-d') : now()->toDateString();
        $cutoffs = max(1, (int) ($ctx['cutoffs'] ?? 1));

        // ==========================================
        // 1. SSS COMPUTATION (Dynamic Table Only)
        // ==========================================
        if ($sssEnabled && empty($overrides['sss'])) {
            $sssBasis = !empty($config->sss_basis_basic_pay) ? $basicPay : $grossPay;
            $sssBracket = PayrollSssConfig::query()
                ->where('is_active', true)
                ->where('min_wage', '<=', $sssBasis)
                ->where(fn($q) => $q->whereNull('max_wage')->orWhere('max_wage', '>=', $sssBasis))
                ->where(fn($q) => $q->whereNull('effective_date')->orWhereDate('effective_date', '<=', $periodDate))
                ->where(fn($q) => $q->whereNull('end_date')->orWhereDate('end_date', '>=', $periodDate))
                ->orderByDesc('min_wage')->first();

            if ($sssBracket) {
                $sssAddOn = (float) ($config->sss_add_on ?? 0);
                $result['sss_ee'] = $this->money((float)$sssBracket->ee_share + $sssAddOn);
                $result['sss_er_base'] = $this->money((float)$sssBracket->er_share);
                $result['ecc_er'] = $this->money((float)$sssBracket->ec_share);
                $result['sss_er'] = $this->money((float)$sssBracket->er_share + (float)$sssBracket->ec_share);
            }
            // If no bracket found, stays 0.00 (relies on manual override if needed)
        }

        // ==========================================
        // 2. PAG-IBIG COMPUTATION (Dynamic Table Only)
        // ==========================================
        if ($pagibigEnabled && empty($overrides['pagibig'])) {
            $pagibigBasis = max(0, (float) $rate->monthly_rate);

            if (empty($config->pagibig_exclude_ecola)) {
                $ecolaRate = (float) ($ctx['ecola_rate'] ?? 0);
                $daysPerMonth = (float) ($ctx['days_per_month'] ?? 26);
                $pagibigBasis += (($ctx['basis'] ?? 'daily') === 'monthly')
                    ? ($ecolaRate * 2)
                    : ($ecolaRate * $daysPerMonth);
            }

            $bracket = PayrollPagibigConfig::query()
                ->where('is_active', true)
                ->where('min_wage', '<=', $pagibigBasis)
                ->where(fn($q) => $q->whereNull('max_wage')->orWhere('max_wage', '>=', $pagibigBasis))
                ->where(fn($q) => $q->whereNull('effective_date')->orWhereDate('effective_date', '<=', $periodDate))
                ->where(fn($q) => $q->whereNull('end_date')->orWhereDate('end_date', '>=', $periodDate))
                ->orderByDesc('min_wage')->first();

            if ($bracket) {
                $max = (float) ($bracket->pagibig_max ?? 0);
                // Note: Threshold logic can be moved to DB config later, keeping it here for now based on legacy rule
                $over = $pagibigBasis > 5000;
                $ee = $this->money(($over ? $max : (float)$bracket->pagibig_ee) / $cutoffs);
                $er = $this->money(($over ? $max : (float)$bracket->pagibig_er) / $cutoffs);

                // Legacy 0.02 ER workaround
                if (number_format($er, 2, '.', '') === '0.02') {
                    $ee = 0.00; $er = 0.00;
                }

                // Basis overrides (Monthly/Weekly fixed rates if configured)
                if (($ctx['basis'] ?? 'daily') === 'monthly' && (!empty($config->pagibig_half_sss_pay) || !($rate->sss_ded_is_monthly ?? false))) {
                    $ee = $er = (float) ($config->pagibig_fixed_monthly ?? 50.00);
                }
                if (($ctx['basis'] ?? 'daily') === 'weekly') {
                    $ee = $er = (float) ($config->pagibig_fixed_weekly ?? 25.00);
                }

                $result['pagibig_ee'] = $this->money($ee);
                $result['pagibig_er'] = $this->money($er);
            }
        }

        // ==========================================
        // 3. PHILHEALTH COMPUTATION
        // Base: earnings BEFORE absent/tardy deductions
        //     = gross_pay + absent_deduction + tardiness_deduction
        // ==========================================
        if ($philhealthEnabled && empty($overrides['philhealth'])) {
            $contributionBase = max(0, $grossPay + $absentDeduction + $tardinessDeduction);

            if ($contributionBase > 0) {
                $cfg = PayrollPhilhealthConfig::query()
                    ->where('effective_from', '<=', $periodDate)
                    ->where(function ($q) use ($periodDate) {
                        $q->whereNull('effective_to')->orWhere('effective_to', '>=', $periodDate);
                    })
                    ->orderByDesc('effective_from')
                    ->first();

                if ($cfg) {
                    $floor   = (float) $cfg->minimum_salary;
                    $ceiling = (float) $cfg->maximum_salary;

                    // 0 or negative ceiling = walang cap (use base itself)
                    $effectiveCeiling = $ceiling > 0 ? $ceiling : $contributionBase;

                    $base = max($floor, min($effectiveCeiling, $contributionBase));

                    // Renamed to avoid shadowing the $rate object
                    $premiumRate = (float) $cfg->premium_rate;
                    $eeRate      = (float) $cfg->employee_share_rate;

                    $total = round($base * $premiumRate, 2);
                    $ee    = round($base * $eeRate, 2);
                    $er    = round($total - $ee, 2);

                    // Apply min/max contribution limits if > 0
                    $min = (float) $cfg->minimum_contribution;
                    $max = (float) $cfg->maximum_contribution;

                    if ($min > 0) {
                        $total = max($total, $min * 2);
                        $ee    = max($ee, $min);
                        $er    = max($er, $min);
                    }
                    if ($max > 0) {
                        $total = min($total, $max * 2);
                        $ee    = min($ee, $max);
                        $er    = min($er, $max);
                    }

                    // Divide by cutoffs
                    $ee = round($ee / $cutoffs, 2);
                    $er = round($er / $cutoffs, 2);

                    // Add any configured add-on (EE only)
                    if ($ee > 0) {
                        $ee += (float) ($config->philhealth_add_on ?? 0);
                    }

                    $result['philhealth_ee'] = $this->money($ee);
                    $result['philhealth_er'] = $this->money($er);
                }
                // If no config found, stays 0.00 (relies on manual override if needed)
            }
        }

        // ==========================================
        // 4. MANUAL OVERRIDES (Highest Priority)
        // ==========================================
        $manualOverrides = [
            'sss' => ['ee' => 'sss_ee', 'er' => 'sss_er', 'flag' => $config->withhold_sss ?? null],
            'pagibig' => ['ee' => 'pagibig_ee', 'er' => 'pagibig_er', 'flag' => $config->withhold_pagibig ?? null],
            'philhealth' => ['ee' => 'philhealth_ee', 'er' => 'philhealth_er', 'flag' => $config->withhold_philhealth ?? null],
        ];

        foreach ($manualOverrides as $name => $fields) {
            // If override is active AND contribution is enabled for this employee/client
            if (!empty($overrides[$name]) && $this->isContributionEnabled($fields['flag'])) {
                $result[$fields['ee']] = $this->money($inputs[$fields['ee']] ?? 0);
                $result[$fields['er']] = $this->money($inputs[$fields['er']] ?? 0);
            }
        }

        $result['debug']['warnings'] = array_values(array_unique($this->warnings));
        return $result;
    }

    private function isContributionEnabled($value): bool {
        return $value === null ? true : (bool) $value;
    }

    private function money($value): float {
        return round((float) $value, 2);
    }
}