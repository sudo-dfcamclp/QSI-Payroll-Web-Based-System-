<?php

namespace App\Console\Commands;

use App\Models\EmployeePayroll;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class BackfillPayrollDeductionSnapshots extends Command
{
    protected $signature = 'payroll:backfill-deduction-snapshots
                            {--dry-run : Preview lang, walang insert}
                            {--chunk=100 : Chunk size}';

    protected $description = 'Backfill employee_payroll_deductions snapshot para sa existing payrolls na walang snapshot.';

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $chunkSize = (int) $this->option('chunk');

        $query = EmployeePayroll::query()
            ->whereDoesntHave('deductionSnapshots')
            ->with('period');

        $total = $query->count();
        $this->info("Found {$total} payroll(s) without deduction snapshots.");

        if ($total === 0) {
            $this->info('Walang kailangang i-backfill.');
            return self::SUCCESS;
        }

        $inserted = 0;
        $skipped = 0;
        $errors = [];

        $query->chunkById($chunkSize, function ($payrolls) use (
            $dryRun,
            &$inserted,
            &$skipped,
            &$errors
        ) {
            foreach ($payrolls as $payroll) {
                $period = $payroll->period;
                if (!$period) {
                    $skipped++;
                    continue;
                }

                $deductions = DB::table('employee_deductions')
                    ->where('emp_id', $payroll->emp_id)
                    ->where('client_id', $payroll->client_id)
                    ->where('status', 0)
                    ->where(function ($q) use ($period) {
                        $q->where(function ($q2) use ($period) {
                            $q2->whereDate('start_date', '<=', $period->start_date)
                               ->whereDate('end_date', '>=', $period->start_date);
                        })->orWhere(function ($q2) use ($period) {
                            $q2->whereDate('start_date', '<=', $period->end_date)
                               ->whereDate('end_date', '>=', $period->end_date);
                        });
                    })
                    ->get();

                foreach ($deductions as $ded) {
                    $amount = round(min((float) $ded->payment, (float) $ded->balance), 2);
                    if ($amount <= 0) {
                        continue;
                    }

                    if ($dryRun) {
                        $this->line("[DRY] payroll={$payroll->payroll_id} deduction={$ded->id} type={$ded->deduction_type_id} amount={$amount}");
                        $inserted++;
                        continue;
                    }

                    try {
                        DB::table('employee_payroll_deductions')->insert([
                            'employee_payroll_id'   => $payroll->payroll_id,
                            'employee_deduction_id' => $ded->id,
                            'deduction_type_id'     => $ded->deduction_type_id,
                            'amount'                => $amount,
                            'created_at'            => now(),
                            'updated_at'            => now(),
                        ]);
                        $inserted++;
                    } catch (\Exception $e) {
                        $errors[] = "Payroll {$payroll->payroll_id}: " . $e->getMessage();
                        $skipped++;
                    }
                }
            }
        });

        $this->info("Inserted: {$inserted}");
        $this->warn("Skipped: {$skipped}");

        if (!empty($errors)) {
            $this->error("Errors (" . count($errors) . "):");
            foreach (array_slice($errors, 0, 20) as $err) {
                $this->line("  - {$err}");
            }
        }

        return self::SUCCESS;
    }
}