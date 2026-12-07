<?php

namespace App\Services\Payroll;

use App\Models\PayrollPagibigConfig;
use App\Models\PayrollPhilhealthConfig;
use App\Models\PayrollSSSConfig;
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
                $sssAddOn = (float) ($config->sss_add_on ?? 0);

                $ee = (float) $sssBracket->ee_share + $sssAddOn;
                $erBase = (float) $sssBracket->er_share;
                $ecc = (float) $sssBracket->ec_share;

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
        // 2. PAG-IBIG — DYNAMIC (percentage + MFS cap)
        // ------------------------------------------------------------
        // 2024 HDMF Circular 460:
        //   - MFS = ₱10,000 (configurable per rate row via `mfs` column)
        //   - ≤ ₱1,500 → EE 1%, ER 2%
        //   - > ₱1,500 → EE 2%, ER 2%
        //   - Max contribution per side = ₱200
        //
        // The MFS ceiling is read from the `mfs` column of the matched
        // `pagibig_config` row so historical payroll (backpay, late
        // runs) always uses the MFS that was in effect for that period.
        // ==========================================
        if ($pagibigEnabled && empty($overrides['pagibig'])) {
            // 1. Monthly basis
            $pagibigBasis = max(0, (float) $rate->monthly_rate);

            // 2. ECOLA inclusion (legacy quirk, kept for compatibility)
            if (empty($config->pagibig_exclude_ecola)) {
                $ecolaRate = (float) ($ctx['ecola_rate'] ?? 0);
                $daysPerMonth = (float) ($ctx['days_per_month'] ?? 26);
                $pagibigBasis += (($ctx['basis'] ?? 'daily') === 'monthly')
                    ? ($ecolaRate * 2)
                    : ($ecolaRate * $daysPerMonth);
            }

            // 3. Hanapin ang rate record (kasama ang `mfs` column)
            $bracket = PayrollPagibigConfig::query()
                ->where('is_active', true)
                ->where('min_wage', '<=', $pagibigBasis)
                ->where(fn($q) => $q->whereNull('max_wage')->orWhere('max_wage', '>=', $pagibigBasis))
                ->where(fn($q) => $q->whereNull('effective_date')->orWhereDate('effective_date', '<=', $periodDate))
                ->where(fn($q) => $q->whereNull('end_date')->orWhereDate('end_date', '>=', $periodDate))
                ->orderByDesc('min_wage')
                ->first();

            if ($bracket) {
                // 4. MFS cap mula sa DB (default ₱10,000 kung null)
                $pagibigMfs = (float) ($bracket->mfs ?? 10000);
                $pagibigBasis = min($pagibigBasis, $pagibigMfs);

                // 5. Percentage computation
                $ee = $this->money(($pagibigBasis * (float) $bracket->pagibig_ee) / $cutoffs);
                $er = $this->money(($pagibigBasis * (float) $bracket->pagibig_er) / $cutoffs);

                // 6. Legacy 0.02 ER workaround (kept)
                if (number_format($er, 2, '.', '') === '0.02') {
                    $ee = 0.00; $er = 0.00;
                }

                // 7. Legacy fixed monthly/weekly overrides (kept)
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

                    $effectiveCeiling = $ceiling > 0 ? $ceiling : $contributionBase;

                    $base = max($floor, min($effectiveCeiling, $contributionBase));

                    $premiumRate = (float) $cfg->premium_rate;
                    $eeRate      = (float) $cfg->employee_share_rate;

                    $total = round($base * $premiumRate, 2);
                    $ee    = round($base * $eeRate, 2);
                    $er    = round($total - $ee, 2);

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

                    $ee = round($ee / $cutoffs, 2);
                    $er = round($er / $cutoffs, 2);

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