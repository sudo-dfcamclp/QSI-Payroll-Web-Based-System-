<?php

namespace App\Services\Payroll;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class OtherDeductionService
{
    /**
     * Retrieve active employee deductions applicable
     * to the selected payroll cutoff.
     *
     * Kung may $employeePayrollId (existing payroll), ang nabawas na ng
     * payroll na iyon (snapshot) ay idinadagdag pabalik sa balance
     * (virtual lang, walang binabago sa DB). Ito ay para tama ang
     * preview sa Done / Reopened na payroll.
     */
    public function getForPayroll(
        int $empId,
        int $clientId,
        string $cutoffStart,
        string $cutoffEnd,
        ?int $employeePayrollId = null
    ): array {
        $snapshots = $employeePayrollId
            ? DB::table('employee_payroll_deductions')
                ->where('employee_payroll_id', $employeePayrollId)
                ->selectRaw('employee_deduction_id, SUM(amount) as total')
                ->groupBy('employee_deduction_id')
                ->pluck('total', 'employee_deduction_id')
            : collect();

        $deductions = DB::table('employee_deductions as ed')
            ->leftJoin(
                'deduction_types as dt',
                'dt.id',
                '=',
                'ed.deduction_type_id'
            )
            ->where('ed.emp_id', $empId)
            ->where('ed.client_id', $clientId)
            ->where('ed.status', 0)
            ->where('ed.payment', '>', 0)

            // Correct date overlap condition.
            ->whereDate('ed.start_date', '<=', $cutoffEnd)
            ->whereDate('ed.end_date', '>=', $cutoffStart)

            ->select([
                'ed.id',
                'ed.emp_id',
                'ed.client_id',
                'ed.deduction_type_id',
                'ed.payment',
                'ed.total_amount',
                'ed.balance',
                'ed.start_date',
                'ed.end_date',
                'ed.status',
                'dt.title as deduction_type_title',
            ])
            ->orderBy('ed.id')
            ->get();

        return $deductions
            ->map(function ($deduction) use ($snapshots) {
                $snapshot = round((float) ($snapshots[$deduction->id] ?? 0), 2);
                $payment = max(0, (float) $deduction->payment);

                // Effective balance = current balance + nabawas na ng payroll na ito.
                $balance = max(0, round((float) $deduction->balance + $snapshot, 2));

                $deduction->balance = $balance;

                // Deduction cannot exceed scheduled payment
                // or remaining (effective) balance.
                // Kung may saved snapshot, iyon ang default na amount.
                $deduction->amount = round(
                    min($snapshot > 0 ? $snapshot : $payment, $payment, $balance),
                    2
                );

                $deduction->type = $deduction->deduction_type_title
                    ?? 'Other Deduction';

                return $deduction;
            })
            ->filter(fn ($deduction) => $deduction->amount > 0)
            ->values()
            ->toArray();
    }

    /**
     * Calculate total database Other Deductions.
     */
    public function calculateTotal(Collection $deductions): float
    {
        $total = 0;

        foreach ($deductions as $deduction) {
            $total += (float) ($deduction->amount ?? 0);
        }

        return round($total, 2);
    }

    /**
     * Restore previous deduction amounts from payroll snapshots.
     *
     * This must be called BEFORE recomputing payroll during re-save.
     *
     * Process:
     * 1. Retrieve previous snapshots for the payroll.
     * 2. Group amounts by employee_deduction_id.
     * 3. Restore the amounts to employee_deductions.balance.
     * 4. Delete the old snapshots after successful restoration.
     */
    public function restorePreviousPayrollDeductions(
        int $employeePayrollId,
        int $empId,
        int $clientId
    ): array {
        return DB::transaction(function () use (
            $employeePayrollId,
            $empId,
            $clientId
        ) {
            // Lock old snapshots to prevent concurrent modification.
            $snapshots = DB::table('employee_payroll_deductions')
                ->where('employee_payroll_id', $employeePayrollId)
                ->lockForUpdate()
                ->get();

            if ($snapshots->isEmpty()) {
                return [];
            }

            // Group snapshot amounts by employee deduction ID.
            $restoreAmounts = [];

            foreach ($snapshots as $snapshot) {
                $deductionId = (int) $snapshot->employee_deduction_id;
                $amount = round((float) $snapshot->amount, 2);

                if ($deductionId <= 0 || !is_finite($amount) || $amount < 0) {
                    throw new RuntimeException(
                        'Invalid previous payroll deduction snapshot.'
                    );
                }

                if (!isset($restoreAmounts[$deductionId])) {
                    $restoreAmounts[$deductionId] = 0;
                }

                $restoreAmounts[$deductionId] = round(
                    $restoreAmounts[$deductionId] + $amount,
                    2
                );
            }

            $restored = [];

            foreach ($restoreAmounts as $deductionId => $restoreAmount) {
                if ($restoreAmount <= 0) {
                    continue;
                }

                // Lock the original employee deduction record.
                // Do not filter by status because even an inactive
                // deduction must have its previous amount restored.
                $employeeDeduction = DB::table('employee_deductions')
                    ->where('id', $deductionId)
                    ->where('emp_id', $empId)
                    ->where('client_id', $clientId)
                    ->lockForUpdate()
                    ->first();

                if (!$employeeDeduction) {
                    throw new RuntimeException(
                        "Cannot restore deduction ID {$deductionId}. "
                        . 'The original employee deduction record was not found.'
                    );
                }

                $currentBalance = round(
                    (float) $employeeDeduction->balance,
                    2
                );

                $newBalance = round(
                    $currentBalance + $restoreAmount,
                    2
                );

                DB::table('employee_deductions')
                    ->where('id', $deductionId)
                    ->where('emp_id', $empId)
                    ->where('client_id', $clientId)
                    ->update([
                        'balance' => $newBalance,
                        'updated_at' => now(),
                    ]);

                $restored[] = [
                    'id' => (int) $deductionId,
                    'restored_amount' => $restoreAmount,
                    'previous_balance' => $currentBalance,
                    'restored_balance' => $newBalance,
                ];
            }

            // Delete old snapshots ONLY after all balances
            // have been successfully restored.
            DB::table('employee_payroll_deductions')
                ->where('employee_payroll_id', $employeePayrollId)
                ->delete();

            return $restored;
        });
    }

    /**
     * Apply deduction balances and save new snapshots
     * after payroll is saved.
     *
     * IMPORTANT:
     * Previous snapshots must already be restored and deleted
     * before calling this method during a payroll re-save.
     */
    public function applyBalancesAfterPayrollSaved(
        int $empId,
        int $clientId,
        array $deductions,
        int $employeePayrollId
    ): array {
        return DB::transaction(function () use (
            $empId,
            $clientId,
            $deductions,
            $employeePayrollId
        ) {
            $updated = [];
            $processedIds = [];

            // Safety check:
            // Never silently delete old snapshots here.
            // They must first be restored using
            // restorePreviousPayrollDeductions().
            $hasPreviousSnapshots = DB::table('employee_payroll_deductions')
                ->where('employee_payroll_id', $employeePayrollId)
                ->exists();

            if ($hasPreviousSnapshots) {
                throw new RuntimeException(
                    'Previous payroll deduction snapshots still exist. '
                    . 'Restore previous deductions before applying new deductions.'
                );
            }

            foreach ($deductions as $deduction) {
                $deductionId = (int) (
                    is_array($deduction)
                        ? ($deduction['id'] ?? 0)
                        : ($deduction->id ?? 0)
                );

                $amount = round((float) (
                    is_array($deduction)
                        ? ($deduction['amount'] ?? 0)
                        : ($deduction->amount ?? 0)
                ), 2);

                if ($deductionId <= 0) {
                    throw ValidationException::withMessages([
                        'other_deductions' =>
                            'Invalid employee deduction ID.',
                    ]);
                }

                if (isset($processedIds[$deductionId])) {
                    throw ValidationException::withMessages([
                        'other_deductions' =>
                            'Duplicate employee deduction detected.',
                    ]);
                }

                $processedIds[$deductionId] = true;

                if (!is_finite($amount) || $amount < 0) {
                    throw ValidationException::withMessages([
                        'other_deductions' =>
                            'Invalid deduction amount.',
                    ]);
                }

                if ($amount == 0.00) {
                    continue;
                }

                // Lock the source deduction record.
                $employeeDeduction = DB::table('employee_deductions')
                    ->where('id', $deductionId)
                    ->where('emp_id', $empId)
                    ->where('client_id', $clientId)
                    ->where('status', 0)
                    ->lockForUpdate()
                    ->first();

                if (!$employeeDeduction) {
                    throw new RuntimeException(
                        "Employee deduction ID {$deductionId} "
                        . 'was not found or is no longer active.'
                    );
                }

                $currentBalance = round(
                    (float) $employeeDeduction->balance,
                    2
                );

                $scheduledPayment = round(
                    (float) $employeeDeduction->payment,
                    2
                );

                // Validate against both scheduled payment
                // and remaining balance.
                $maximumAllowed = min(
                    $scheduledPayment,
                    $currentBalance
                );

                if ($amount > $maximumAllowed) {
                    throw ValidationException::withMessages([
                        'other_deductions' =>
                            "Deduction amount exceeds the allowed payment "
                            . "or remaining balance for deduction ID {$deductionId}.",
                    ]);
                }

                $newBalance = round(
                    $currentBalance - $amount,
                    2
                );

                // Update employee deduction balance.
                DB::table('employee_deductions')
                    ->where('id', $deductionId)
                    ->where('emp_id', $empId)
                    ->where('client_id', $clientId)
                    ->update([
                        'balance' => $newBalance,
                        'updated_at' => now(),
                    ]);

                // Save the new payroll deduction snapshot.
                DB::table('employee_payroll_deductions')->insert([
                    'employee_payroll_id'   => $employeePayrollId,
                    'employee_deduction_id' => $deductionId,
                    'deduction_type_id'     => $employeeDeduction->deduction_type_id,
                    'amount'                => $amount,
                    'created_at'            => now(),
                    'updated_at'            => now(),
                ]);

                $updated[] = [
                    'id' => $deductionId,
                    'deducted_amount' => $amount,
                    'previous_balance' => $currentBalance,
                    'remaining_balance' => $newBalance,
                ];
            }

            return $updated;
        });
    }
}