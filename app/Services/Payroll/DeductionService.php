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

        // ============================================================
        // SWITCH RESOLUTION
        // ------------------------------------------------------------
        // - $inputs['deduct_sss'] / ['deduct_philhealth'] = per-run checkbox
        // - $config->withhold_* = global config gate
        // - $overrides[type] = true means "force manual override path"
        //   (set by PayrollComputationService when the checkbox is OFF)
        // ============================================================
        $sssChecked        = $this->resolveSwitch($inputs['deduct_sss'] ?? null, $config->withhold_sss ?? null);
        $philhealthChecked = $this->resolveSwitch($inputs['deduct_philhealth'] ?? null, $config->withhold_philhealth ?? null);
        $pagibigEnabled    = $this->isContributionEnabled($config->withhold_pagibig ?? null) && ($inputs['deduct_pagibig'] ?? true);

        $periodDate = $period->end_date
            ? Carbon::parse($period->end_date)->format('Y-m-d')
            : now()->toDateString();

        $cutoffs = max(1, (int) ($ctx['cutoffs'] ?? 1));

        // ==========================================
        // 1. SSS — DYNAMIC (auto-compute when CHECKED)
        // ==========================================
        if ($sssChecked && empty($overrides['sss'])) {
            // Legacy basis: config->sss_basis_basic_pay ? basic_pay : gross_pay
            $sssBasis = !empty($config->sss_basis_basic_pay) ? $basicPay : $grossPay;

            $sssBracket = PayrollSssConfig::query()
                ->where('is_active', true)
                ->where('min_wage', '<=', $sssBasis)
                ->where(fn($q) => $q->whereNull('max_wage')->orWhere('max_wage', '>=', $sssBasis))
                ->where(fn($q) => $q->whereNull('effective_date')->orWhereDate('effective_date', '<=', $periodDate))
                ->where(fn($q) => $q->whereNull('end_date')->orWhereDate('end_date', '>=', $periodDate))
                ->orderByDesc('min_wage')
                ->first();

            if ($sssBracket) {
                // Legacy formula (frmPayTrans.SSSPayment):
                //   ee = ee_share + sss_add_on
                //   er = er_share + ec_share   (ECC separate column)
                $sssAddOn = (float) ($config->sss_add_on ?? 0);

                $ee = (float) $sssBracket->ee_share + $sssAddOn;
                $erBase = (float) $sssBracket->er_share;
                $ecc = (float) $sssBracket->ec_share;

                // Legacy divides by cutoffs only for semi-monthly/weekly
                // (PayrollComputationService already supplies $ctx['cutoffs']).
                $ee = $ee / $cutoffs;
                $erBase = $erBase / $cutoffs;
                $ecc = $ecc / $cutoffs;

                $result['sss_ee'] = $this->money($ee);
                $result['sss_er_base'] = $this->money($erBase);
                $result['ecc_er'] = $this->money($ecc);
                $result['sss_er'] = $this->money($erBase + $ecc);
            } else {
                $this->warnings[] = "SSS bracket not found for basis {$sssBasis} on {$periodDate}.";
            }
        }

        // ==========================================
        // 2. PAG-IBIG — unchanged (as requested)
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
                ->orderByDesc('min_wage')
                ->first();

            if ($bracket) {
                $max = (float) ($bracket->pagibig_max ?? 0);
                $over = $pagibigBasis > 5000;
                $ee = $this->money(($over ? $max : (float) $bracket->pagibig_ee) / $cutoffs);
                $er = $this->money(($over ? $max : (float) $bracket->pagibig_er) / $cutoffs);

                if (number_format($er, 2, '.', '') === '0.02') {
                    $ee = 0.00; $er = 0.00;
                }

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
        // 3. PHILHEALTH — DYNAMIC (auto-compute when CHECKED)
        // ==========================================
        if ($philhealthChecked && empty($overrides['philhealth'])) {
            // Legacy base = gross + absent_deduction + tardiness_deduction
            // (earnings BEFORE attendance deductions; see legacy note §2)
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

                    // 0 / negative ceiling = no cap
                    $effectiveCeiling = $ceiling > 0 ? $ceiling : $contributionBase;

                    $base = max($floor, min($effectiveCeiling, $contributionBase));

                    $premiumRate = (float) $cfg->premium_rate;         // e.g. 0.05 (total 5%)
                    $eeRate      = (float) $cfg->employee_share_rate;  // e.g. 0.02 (EE 2%)

                    // Legacy order:
                    //   total = round(base * premium_rate, 2)
                    //   ee    = round(base * employee_share_rate, 2)
                    //   er    = round(total - ee, 2)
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

                    // Divide by cutoffs (legacy does this for semi-monthly / weekly)
                    $ee = round($ee / $cutoffs, 2);
                    $er = round($er / $cutoffs, 2);

                    // Optional add-on (EE only, e.g. legacy "philhealth_add_on")
                    if ($ee > 0 && !empty($config->philhealth_add_on)) {
                        $ee += (float) $config->philhealth_add_on;
                    }

                    $result['philhealth_ee'] = $this->money($ee);
                    $result['philhealth_er'] = $this->money($er);
                } else {
                    $this->warnings[] = "PhilHealth config not found for {$periodDate}.";
                }
            }
        }

        // ==========================================
        // 4. MANUAL OVERRIDES (checkbox OFF only)
        // ------------------------------------------------------------
        // Legacy: when the MODE checkbox is OFF, whatever number is
        // in the textbox (or manual input) is used as-is, even 0.
        // The $overrides[type] flag is set by PayrollComputationService
        // when the per-employee switch is OFF.
        // ==========================================
        if (!empty($overrides['sss'])) {
            $result['sss_ee']      = $this->money($inputs['sss_ee'] ?? 0);
            $result['sss_er']      = $this->money($inputs['sss_er'] ?? 0);
            $result['sss_er_base'] = $this->money($inputs['sss_er'] ?? 0);
            $result['ecc_er']      = 0.00;
        }
        if (!empty($overrides['philhealth'])) {
            $result['philhealth_ee'] = $this->money($inputs['philhealth_ee'] ?? 0);
            $result['philhealth_er'] = $this->money($inputs['philhealth_er'] ?? 0);
        }
        if (!empty($overrides['pagibig'])) {
            $result['pagibig_ee'] = $this->money($inputs['pagibig_ee'] ?? 0);
            $result['pagibig_er'] = $this->money($inputs['pagibig_er'] ?? 0);
        }

        $result['debug']['warnings'] = array_values(array_unique($this->warnings));
        return $result;
    }

    // ============================================================
    // HELPERS
    // ============================================================

    /**
     * Resolve the effective per-run switch.
     *
     * - If the request explicitly set `deduct_*` (true/false), trust it.
     * - Else fall back to the client-level `withhold_*` flag.
     * - Null => enabled (legacy default).
     */
    private function resolveSwitch(?bool $runSwitch, $configFlag): bool
    {
        if ($runSwitch !== null) {
            return (bool) $runSwitch;
        }
        return $this->isContributionEnabled($configFlag);
    }

    private function isContributionEnabled($value): bool
    {
        return $value === null ? true : (bool) $value;
    }

    private function money($value): float
    {
        return round((float) $value, 2);
    }
}