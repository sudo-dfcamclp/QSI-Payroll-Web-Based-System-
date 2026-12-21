<?php

namespace App\Services\Dashboard;

use App\Models\AuditLog;
use App\Models\EmployeeMaster;
use App\Services\Payroll\EndContractService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Throwable;

class HRDashboardService
{
    /** Ilang araw bago ma-expire ang contract para ituring na "expiring". */
    private const CONTRACT_EXPIRY_DAYS = 30;

    /** user_type ng HR (tugma sa DashboardController). */
    private const HR_USER_TYPE = 4;

    /** Ilan ang ipapakita sa card. */
    private const ACTIVITY_LOG_PREVIEW = 5;

    public function getData($user, array $welcome = []): array
    {
        return [
            'welcome'               => $welcome,
            'total_employees'       => $this->totalEmployees(),
            'new_this_month'        => $this->newThisMonth(),
            'contracts_expiring'    => $this->contractsExpiring(),
            'end_of_contract_month' => $this->endOfContractThisMonth(),
            'recent_activities'     => $this->recentActivities(),
        ];
    }

    /** Parehong rules ng CutoffEmployeeService / Payroll dashboard. */
    private function eligible()
    {
        $em = (new EmployeeMaster)->getTable();

        return DB::table("$em as em")
            ->whereNotNull('em.employment_status')
            ->whereRaw("UPPER(TRIM(em.employment_status)) NOT IN ('T','W','X','Y','Z')")
            ->whereExists(function ($q) {
                $q->select(DB::raw(1))
                    ->from('employee_basic_rate as br')
                    ->whereColumn('br.emp_id', 'em.emp_id')
                    ->where('br.employee_status', 1);
            });
    }

    /**
     * Contractual / Project Based codes — galing sa End of Contract report.
     * Sinusuportahan ang ['C' => 'Contractual', ...] at ['C', 'P'].
     */
    private function eocCodes(): array
    {
        return collect(EndContractService::EOC_CODES)
            ->map(fn ($value, $key) => is_string($key) ? $key : $value)
            ->map(fn ($code) => strtoupper(trim((string) $code)))
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    private function totalEmployees(): int
    {
        try {
            return (int) $this->eligible()->count();
        } catch (Throwable $e) {
            report($e);
            return 0;
        }
    }

    /**
     * Bagong employees ngayong buwan — base sa start_contract.
     * Hindi ginagamit ang created_at dahil pare-pareho ito sa migration/import.
     */
    private function newThisMonth(): int
    {
        try {
            return (int) $this->eligible()
                ->whereBetween('em.start_contract', [
                    now()->startOfMonth()->toDateString(),
                    now()->endOfMonth()->toDateString(),
                ])
                ->count();
        } catch (Throwable $e) {
            report($e);
            return 0;
        }
    }

    private function contractsExpiring(): array
    {
        try {
            $count = (int) $this->eligible()
                ->whereBetween('em.end_contract', [
                    now()->toDateString(),
                    now()->addDays(self::CONTRACT_EXPIRY_DAYS)->toDateString(),
                ])
                ->count();

            return ['count' => $count, 'days' => self::CONTRACT_EXPIRY_DAYS];
        } catch (Throwable $e) {
            report($e);
            return ['count' => 0, 'days' => self::CONTRACT_EXPIRY_DAYS];
        }
    }

    /**
     * Contractual / Project Based na matatapos ang contract ngayong buwan.
     * Sumusunod sa EOC_CODES ng End of Contract report.
     */
    private function endOfContractThisMonth(): array
    {
        $empty = ['total' => 0, 'month' => now()->format('F Y'), 'employees' => []];

        try {
            $codes = $this->eocCodes();

            if (empty($codes)) {
                return $empty;
            }

            $rows = $this->eligible()
                ->leftJoin('client_master as c', 'c.client_id', '=', 'em.client_id')
                ->leftJoin('client_master as c2', function ($join) {
                    $join->whereRaw('em.client_id IS NULL')
                        ->on('c2.legacy_client_id', '=', 'em.legacy_client_id');
                })
                ->whereIn(DB::raw('UPPER(TRIM(em.employment_status))'), $codes)
                ->whereBetween('em.end_contract', [
                    now()->startOfMonth()->toDateString(),
                    now()->endOfMonth()->toDateString(),
                ])
                ->orderBy('em.end_contract')
                ->orderBy('em.last_name')
                ->orderBy('em.first_name')
                ->get([
                    'em.emp_id',
                    'em.last_name',
                    'em.first_name',
                    'em.middle_name',
                    'em.end_contract',
                    DB::raw('COALESCE(c.client_name, c2.client_name) as client_name'),
                ]);

            $employees = $rows->map(function ($r) {
                $mi = trim((string) $r->middle_name) !== ''
                    ? ' ' . mb_strtoupper(mb_substr(trim($r->middle_name), 0, 1)) . '.'
                    : '';
                $name = trim("{$r->last_name}, {$r->first_name}{$mi}");

                return [
                    'emp_id'        => $r->emp_id,
                    'employee_name' => $name,
                    'client_name'   => $r->client_name ?? '—',
                    'end_contract'  => $r->end_contract
                        ? Carbon::parse($r->end_contract)->format('M d, Y')
                        : '—',
                ];
            })->values();

            return [
                'total'     => $employees->count(),
                'month'     => now()->format('F Y'),
                'employees' => $employees->toArray(),
            ];
        } catch (Throwable $e) {
            report($e);
            return $empty;
        }
    }

    /**
     * Pinakabagong aktibidad ng HR users lang (user_type = 4).
     * Ang users table at key ay galing sa auth user model.
     *
     * ✅ May old_values / new_values para sa collapsible diff (tulad ng Payroll / System dashboard)
     */
    private function recentActivities(): array
    {
        try {
            $userModel = config('auth.providers.users.model');
            $instance  = new $userModel;
            $table     = $instance->getTable();
            $key       = $instance->getKeyName();

            return AuditLog::query()
                ->whereIn('user_id', function ($q) use ($table, $key) {
                    $q->select($key)
                        ->from($table)
                        ->where('user_type', self::HR_USER_TYPE);
                })
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->limit(self::ACTIVITY_LOG_PREVIEW)
                ->get()
                ->map(fn ($log) => [
                    'id'               => $log->id,
                    'action'           => $log->action,
                    'model'            => $log->model,
                    'model_id'         => $log->model_id,
                    'description'      => $log->description,
                    'old_values'       => $log->old_values,   // ✅ para sa diff
                    'new_values'       => $log->new_values,   // ✅ para sa diff
                    'user_name'        => $log->user_name,
                    'created_at'       => $log->created_at?->toIso8601String(),
                    'created_at_human' => $log->created_at?->diffForHumans(),
                ])
                ->values()
                ->toArray();
        } catch (Throwable $e) {
            report($e);
            return [];
        }
    }
}