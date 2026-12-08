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

        // ============================================================
        // DEDUCTION SCHEDULE (both / first / last) PER CONTRIBUTION
        // ============================================================
        $sssSched        = $this->resolveSchedule($config->sss_deduction_schedule ?? null, $period, $cutoffs);
        $philhealthSched = $this->resolveSchedule($config->philhealth_deduction_schedule ?? null, $period, $cutoffs);
        $pagibigSched    = $this->resolveSchedule($config->pagibig_deduction_schedule ?? null, $period, $cutoffs);

        // ==========================================
        // 1. SSS — DYNAMIC (auto-compute when CHECKED)
        // ------------------------------------------------------------
        // Basis priority:
        //   1. "Set SSS to Basic Pay" (sss_basis_basic_pay = 1):
        //        basic pay lang (days worked lang, walang OT/premium/allowance)
        //        — sa KAHIT ANONG schedule (both / first / last)
        //   2. Single-cutoff mode (first/last) na hindi naka-check ang basic pay:
        //        buwanang sahod (monthly_rate)
        //   3. Default: gross pay
        // ==========================================
        if ($sssChecked && $sssSched['applies'] && empty($overrides['sss'])) {
            $useBasicPay = !empty($config->sss_basis_basic_pay);

            if ($useBasicPay) {
                $sssBasis  = max(0, $basicPay);
                $sssSource = 'basic_pay';
            } elseif ($sssSched['single']) {
                $sssBasis  = $this->monthlyBasis($rate, $grossPay, $cutoffs);
                $sssSource = ((float) ($rate->monthly_rate ?? 0)) > 0
                    ? 'monthly_rate'
                    : 'gross_pay_x_cutoffs';
            } else {
                $sssBasis  = $grossPay;
                $sssSource = 'gross_pay';
            }

            $result['debug']['sss_basis'] = [
                'amount' => round($sssBasis, 2),
                'source' => $sssSource,
            ];

            $sssBracket = PayrollSSSConfig::query()
                ->where('is_active', true)
                ->where('min_wage', '<=', $sssBasis)
                ->where(fn($q) => $q->whereNull('max_wage')->orWhere('max_wage', '>=', $sssBasis))
                ->where(fn($q) => $q->whereNull('effective_date')->orWhereDate('effective_date', '<=', $periodDate))
                ->where(fn($q) => $q->whereNull('end_date')->orWhereDate('end_date', '>=', $periodDate))
                ->orderByDesc('min_wage')
                ->first();

            if ($sssBracket) {
                $sssAddOn = (float) ($config->sss_add_on ?? 0);
                $d = $sssSched['divisor'];

                $ee     = ((float) $sssBracket->ee_share + $sssAddOn) / $d;
                $erBase = (float) $sssBracket->er_share / $d;
                $ecc    = (float) $sssBracket->ec_share / $d;

                $result['sss_ee']      = $this->money($ee);
                $result['sss_er_base'] = $this->money($erBase);
                $result['ecc_er']      = $this->money($ecc);
                $result['sss_er']      = $this->money($erBase + $ecc);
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
        if ($pagibigEnabled && $pagibigSched['applies'] && empty($overrides['pagibig'])) {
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

                // 5. Percentage computation (divisor depende sa schedule)
                $d  = $pagibigSched['divisor'];
                $ee = $this->money(($pagibigBasis * (float) $bracket->pagibig_ee) / $d);
                $er = $this->money(($pagibigBasis * (float) $bracket->pagibig_er) / $d);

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
        if ($philhealthChecked && $philhealthSched['applies'] && empty($overrides['philhealth'])) {
            // Single-cutoff mode: buwanang sahod ang base, hindi gross ng cutoff.
            $contributionBase = $philhealthSched['single']
                ? $this->monthlyBasis($rate, $grossPay, $cutoffs)
                : max(0, $grossPay + $absentDeduction + $tardinessDeduction);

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

                    $ee = round($ee / $philhealthSched['divisor'], 2);
                    $er = round($er / $philhealthSched['divisor'], 2);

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

    /**
     * both  → kakaltas sa bawat cutoff, hinati sa bilang ng cutoff (dating asal)
     * first → buong buwanang halaga, first cutoff lang
     * last  → buong buwanang halaga, last cutoff lang
     *
     * @return array{applies: bool, divisor: int, single: bool}
     */
    private function resolveSchedule(?string $schedule, $period, int $cutoffs): array
    {
        $cutoffNo = (int) ($period->cutoff_no ?? 1);

        return match (strtolower(trim((string) $schedule))) {
            'first' => ['applies' => $cutoffNo === 1,        'divisor' => 1,        'single' => true],
            'last'  => ['applies' => $cutoffNo === $cutoffs, 'divisor' => 1,        'single' => true],
            default => ['applies' => true,                   'divisor' => $cutoffs, 'single' => false],
        };
    }

    // Buwanang basis kapag isang beses lang kakaltas
    private function monthlyBasis($rate, float $grossPay, int $cutoffs): float
    {
        $monthly = (float) ($rate->monthly_rate ?? 0);
        return $monthly > 0 ? $monthly : $grossPay * $cutoffs; // fallback na pagtantiya
    }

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