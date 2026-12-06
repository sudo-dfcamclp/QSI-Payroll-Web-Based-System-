<?php

namespace App\Services\Payroll;

use App\Models\ClientMaster;
use App\Models\EmployeeMaster;
use App\Models\EmployeePayroll;
use App\Models\PayrollPeriod;
use Illuminate\Support\Collection;

/**
 * Single source of truth: sino ang eligible employee sa isang cutoff,
 * at sino ang Done / Pending.
 *
 * Ginagamit ng:
 *  - PayrollEmployeeController (employee list sa UI)
 *  - PayrollCutoffController::updateStatus (close check)
 */
class CutoffEmployeeService
{
    /**
     * @return array{pending: Collection, done: Collection}
     */
    public function classify(ClientMaster $client, PayrollPeriod $period): array
    {
        $hasLegacy = trim((string) ($client->legacy_client_id ?? '')) !== '';

        /*
         * Payroll transactions ng cutoff.
         * Done = payroll_status 'done' (o NULL para sa legacy rows).
         * Reopened payroll ('pending') ay HINDI binibilang na done.
         */
        $payrollRows = EmployeePayroll::query()
            ->where('period_id', $period->period_id)
            ->where(function ($q) use ($client, $hasLegacy) {
                $q->where('client_id', $client->client_id);

                if ($hasLegacy) {
                    $q->orWhere(function ($legacy) use ($client) {
                        $legacy->whereNull('client_id')
                            ->where('legacy_client_id', $client->legacy_client_id);
                    });
                }
            })
            ->get(['client_id', 'emp_id', 'employee_num', 'payroll_status']);

        $doneNums = [];
        $doneIds = [];

        foreach ($payrollRows as $payroll) {
            $isDone = $payroll->payroll_status === null
                || $payroll->payroll_status === 'done';

            if (!$isDone) {
                continue;
            }

            $num = trim((string) ($payroll->employee_num ?? ''));
            if ($num !== '') {
                $doneNums[$num] = true;
            }

            if ($payroll->client_id !== null && $payroll->emp_id !== null) {
                $doneIds[$payroll->client_id . '|' . $payroll->emp_id] = true;
            }
        }

        /*
         * Eligible employees:
         * - belongs to client (including legacy)
         * - employment_status not NULL, not T/W/X/Y/Z
         * - has active basic rate (employee_status = 1)
         */
        $employees = EmployeeMaster::query()
            ->where(function ($q) use ($client, $hasLegacy) {
                $q->where('employee_master.client_id', $client->client_id);

                if ($hasLegacy) {
                    $q->orWhere(function ($legacy) use ($client) {
                        $legacy->whereNull('employee_master.client_id')
                            ->where('employee_master.legacy_client_id', $client->legacy_client_id);
                    });
                }
            })
            ->whereNotNull('employee_master.employment_status')
            ->whereRaw(
                "UPPER(TRIM(employee_master.employment_status))
                    NOT IN ('T', 'W', 'X', 'Y', 'Z')"
            )
            ->whereHas('basicRates', function ($q) {
                $q->where('employee_basic_rate.employee_status', 1);
            })
            ->select([
                'employee_master.emp_id',
                'employee_master.client_id',
                'employee_master.legacy_client_id',
                'employee_master.employee_num',
                'employee_master.last_name',
                'employee_master.first_name',
                'employee_master.middle_name',
                'employee_master.start_contract',
                'employee_master.end_contract',
                'employee_master.employment_status',
            ])
            ->with([
                'basicRates' => function ($q) {
                    $q->where('employee_basic_rate.employee_status', 1)
                        ->orderByDesc('employee_basic_rate.effective_date');
                },
            ])
            ->orderBy('employee_master.last_name')
            ->orderBy('employee_master.first_name')
            ->get();

        $pending = collect();
        $done = collect();

        foreach ($employees as $employee) {
            $num = trim((string) ($employee->employee_num ?? ''));

            $isDone = false;

            // First: legacy EmployeeNum match.
            if ($num !== '' && isset($doneNums[$num])) {
                $isDone = true;
            }

            // Fallback: new-system identifiers.
            if (
                !$isDone
                && $employee->client_id !== null
                && $employee->emp_id !== null
            ) {
                $isDone = isset($doneIds[$employee->client_id . '|' . $employee->emp_id]);
            }

            $employee->payroll_status = $isDone ? 'done' : 'pending';

            if ($isDone) {
                $done->push($employee);
            } else {
                $pending->push($employee);
            }
        }

        return ['pending' => $pending, 'done' => $done];
    }
}