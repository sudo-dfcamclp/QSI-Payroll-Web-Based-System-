<?php

namespace App\Services\Payroll;

use InvalidArgumentException;

class LoanAmortService
{
    public const MONTHLY      = 1;
    public const SEMI_MONTHLY = 2;
    public const WEEKLY       = 4;

    /**
     * Repayment frequency => label.
     * Ang value ay ang divisor ng monthly loan amort.
     */
    public const FREQUENCIES = [
        self::MONTHLY      => 'Monthly',
        self::SEMI_MONTHLY => 'Semi Monthly',
        self::WEEKLY       => 'Weekly',
    ];

    public function isValidFrequency(int $frequency): bool
    {
        return array_key_exists($frequency, self::FREQUENCIES);
    }

    /**
     * Partial payment per cutoff = loan amort / repayment frequency.
     *
     * Integer centavos ang gamit para pareho ang resulta ng JS preview
     * at ng server (walang floating point na pagkakaiba).
     */
    public function computePayment(float $loanAmort, int $frequency): float
    {
        if (!$this->isValidFrequency($frequency)) {
            throw new InvalidArgumentException('Invalid repayment frequency.');
        }

        if (!is_finite($loanAmort) || $loanAmort <= 0) {
            throw new InvalidArgumentException('Loan amort must be greater than zero.');
        }

        $amortCents = (int) round($loanAmort * 100);
        $perCutoffCents = (int) round($amortCents / $frequency, 0, PHP_ROUND_HALF_UP);

        return $perCutoffCents / 100;
    }
}