<?php

namespace App\Services\Payroll;

use App\Models\PayrollTaxConfig;
use Illuminate\Support\Carbon;

/**
 * Withholding tax — DATABASE DRIVEN (tax_config table).
 *
 *   tax = fixed_tax + (taxable_pay - range_from) × rate
 *
 * - Bracket = row na may pinakamataas na range_from na <= taxable_pay
 *   (active, tugma ang pay_frequency, at saklaw ng effective_date/end_date ang period).
 * - Frequency galing sa $ctx['cutoffs']: 1 = monthly, 2 = semi_monthly, 4 = weekly.
 * - Walang bracket / walang table row  => 0.00 + warning (walang hinuhulaang formula).
 * - Per-cutoff ang computation (hindi na hinihintay ang "last cutoff" at hindi na
 *   nagdadagdag ng previous gross).
 */
class TaxService
{
    /** @var string[] */
    private array $warnings = [];

    private const FREQUENCY_BY_CUTOFFS = [
        1 => 'monthly',
        2 => 'semi_monthly',
        4 => 'weekly',
    ];

    public function compute(
        $employee,
        $rate,
        $config,
        $period,
        float $taxableIncome,
        float $otPayExcludedWhenOtNoTax,
        array $data,
        $minWageRate,
        array $ctx = []
    ): array {
        $this->warnings = [];

        $result = [
            'amount' => 0.00,
            'debug' => ['warnings' => []],
        ];

        if (empty($config->withhold_tax)) {
            $result['debug']['reason'] = 'WITHHOLD_TAX_OFF: naka-off/walang laman ang withhold_tax sa client_payroll_config.';
            $result['debug']['warnings'][] = $result['debug']['reason'];
            return $result;
        }

        $expTax = (float) ($rate->exp_tax ?? 0);
        // Monthly-basis: 0 ang daily_rate, kaya gamitin ang daily_base ng context.
        $dailyRate = (float) $rate->daily_rate > 0 ? (float) $rate->daily_rate : (float) ($ctx['daily_base'] ?? 0);
        $minWageEarner = (float) $minWageRate > 0 && $dailyRate < (float) $minWageRate;

        // Minimum wage earner = exempt, maliban kung may fixed exp_tax.
        if ($minWageEarner && $expTax <= 0) {
            $result['debug']['exempt'] = 'minimum_wage_earner';
            $result['debug']['warnings'][] = "TAX_EXEMPT_MWE: daily rate {$dailyRate} < min wage {$minWageRate}.";
            return $result;
        }

        $taxable = $taxableIncome;
        if (!empty($rate->ot_no_tax)) {
            $taxable -= $otPayExcludedWhenOtNoTax;
        }
        $taxable = $this->money(max(0, $taxable));

        $tax = 0.0;

        if (!empty($config->tax_percent_flag)) {
            // Legacy flat-percent option ng client.
            $tax = $taxable * ((float) ($config->tax_percentage ?? 0) / 100);
            $result['debug']['method'] = 'flat_percent';
        } elseif ($taxable > 0) {
            $frequency = $this->resolveFrequency($ctx);

            if ($frequency === null) {
                $this->warnings[] = 'TAX_NO_FREQUENCY: hindi matukoy ang pay frequency (cutoffs = '
                    . (int) ($ctx['cutoffs'] ?? 0) . ').';
            } else {
                $periodDate = $period->end_date
                    ? Carbon::parse($period->end_date)->format('Y-m-d')
                    : now()->toDateString();

                $bracket = $this->findBracket($frequency, $taxable, $periodDate);

                if ($bracket) {
                    $tax = (float) $bracket->fixed_tax
                        + ($taxable - (float) $bracket->range_from) * (float) $bracket->rate;

                    $result['debug'] += [
                        'method' => 'tax_config',
                        'frequency' => $frequency,
                        'taxable_base' => $taxable,
                        'bracket_id' => $bracket->getKey(),
                        'range_from' => (float) $bracket->range_from,
                        'fixed_tax' => (float) $bracket->fixed_tax,
                        'rate' => (float) $bracket->rate,
                    ];
                } else {
                    $this->warnings[] = "TAX_NO_BRACKET: walang active na tax_config row para sa {$frequency}, "
                        . "amount {$taxable}, petsa {$periodDate}. Tax = 0.";
                }
            }
        }

        // Legacy fixed expected-tax override (kept).
        if ($expTax > 0) {
            $tax = (float) $rate->monthly_rate * $expTax / 2;
            $result['debug']['method'] = 'exp_tax';
        }

        if ($taxable <= 0 && empty($config->tax_percent_flag)) {
            $this->warnings[] = 'TAX_ZERO_BASE: taxable amount is 0.';
        }

        $result['amount'] = $this->money(max(0, $tax));
        $result['debug']['warnings'] = array_values(array_unique($this->warnings));

        return $result;
    }

    private function resolveFrequency(array $ctx): ?string
    {
        $cutoffs = (int) ($ctx['cutoffs'] ?? 0);
        return self::FREQUENCY_BY_CUTOFFS[$cutoffs] ?? null;
    }

    /**
     * Kunin muna ang pinakabagong effective table na umiiral sa petsa ng period,
     * saka hanapin ang bracket (pinakamataas na range_from <= amount) sa loob nito.
     */
    private function findBracket(string $frequency, float $amount, string $periodDate)
    {
        $rows = PayrollTaxConfig::query()
            ->where('is_active', true)
            ->where('pay_frequency', $frequency)
            ->where(fn ($q) => $q->whereNull('effective_date')->orWhereDate('effective_date', '<=', $periodDate))
            ->where(fn ($q) => $q->whereNull('end_date')->orWhereDate('end_date', '>=', $periodDate))
            ->get();

        if ($rows->isEmpty()) {
            return null;
        }

        $latest = $rows->map(fn ($r) => $r->effective_date ? (string) $r->effective_date->format('Y-m-d') : '')->max();

        return $rows
            ->filter(fn ($r) => ($r->effective_date ? $r->effective_date->format('Y-m-d') : '') === $latest)
            ->filter(fn ($r) => (float) $r->range_from <= $amount)
            ->sortByDesc(fn ($r) => (float) $r->range_from)
            ->first();
    }

    private function money($value, int $precision = 2): float
    {
        return round((float) $value, $precision);
    }
}