<?php

namespace App\Services\Dashboard;

use App\Models\AuditLog;
use App\Models\ClientMaster;
use Illuminate\Support\Facades\DB;
use Throwable;

class AdminDashboardService
{
    /** user_type ng Admin (tugma sa DashboardController). */
    private const ADMIN_USER_TYPE = 3;

    /** Ilan ang ipapakita sa recent activities. */
    private const ACTIVITY_LIMIT = 5;

    /** Ilan ang ipapakita sa preview (4 items). */
    private const PREVIEW_LIMIT = 4;

    public function getData($user, array $welcome = []): array
    {
        return [
            'welcome'                     => $welcome,
            'active_clients'              => $this->activeClients(),
            'total_employees_with_deduction' => $this->totalEmployeesWithDeduction(),
            'this_month_upcoming_deduction'  => $this->thisMonthUpcomingDeduction(),
            'recent_activities'           => $this->recentActivities(),
            'this_month_deductions'       => $this->thisMonthDeductions(),
        ];
    }

    /** Total clients — client_master where status = 'active'. */
    private function activeClients(): array
    {
        try {
            $now        = now();
            $monthStart = $now->copy()->startOfMonth();

            $total = (int) ClientMaster::where('status', 'active')->count();

            $newThisMonth = (int) ClientMaster::where('status', 'active')
                ->where('created_at', '>=', $monthStart)
                ->count();

            return [
                'total'          => $total,
                'new_this_month' => $newThisMonth,
            ];
        } catch (Throwable $e) {
            report($e);
            return ['total' => 0, 'new_this_month' => 0];
        }
    }

    /**
     * Total Employees with Deduction — COUNT(DISTINCT emp_id) sa employee_deductions
     * where status = 0 (active) at payment > 0.
     */
    private function totalEmployeesWithDeduction(): array
    {
        try {
            $ed = 'employee_deductions';

            $total = (int) DB::table("$ed as ed")
                ->where('ed.status', 0)
                ->where('ed.payment', '>', 0)
                ->distinct()
                ->count('ed.emp_id');

            return [
                'total' => $total,
            ];
        } catch (Throwable $e) {
            report($e);
            return ['total' => 0];
        }
    }

    /**
     * This Month Upcoming Deduction — employee_deductions na may
     * start_date o end_date sa kasalukuyang buwan (upcoming / ongoing).
     *
     *  - total        : bilang ng employees na may upcoming deduction this month
     *  - preview      : unang 4 employees (para sa card)
     *  - employees    : lahat ng employees (para sa View All modal)
     */
    private function thisMonthUpcomingDeduction(): array
    {
        $empty = [
            'total'     => 0,
            'month'     => now()->format('F Y'),
            'preview'   => [],
            'employees' => [],
        ];

        try {
            $monthStart = now()->startOfMonth()->toDateString();
            $monthEnd   = now()->endOfMonth()->toDateString();

            $ed = 'employee_deductions';
            $dt = 'deduction_types';
            $em = 'employee_master';
            $cm = 'client_master';

            // ✅ Employees na may upcoming deduction this month
            $rows = DB::table("$ed as ed")
                ->leftJoin("$dt as dt", 'dt.id', '=', 'ed.deduction_type_id')
                ->leftJoin("$em as em", 'em.emp_id', '=', 'ed.emp_id')
                ->leftJoin("$cm as c", 'c.client_id', '=', 'em.client_id')
                ->leftJoin("$cm as c2", function ($join) {
                    $join->whereRaw('em.client_id IS NULL')
                        ->on('c2.legacy_client_id', '=', 'em.legacy_client_id');
                })
                ->where('ed.status', 0)
                ->where('ed.payment', '>', 0)
                ->where(function ($q) use ($monthStart, $monthEnd) {
                    $q->whereBetween('ed.start_date', [$monthStart, $monthEnd])
                        ->orWhereBetween('ed.end_date', [$monthStart, $monthEnd]);
                })
                ->groupBy(
                    'ed.emp_id',
                    'em.first_name',
                    'em.last_name',
                    'ed.deduction_type_id',
                    'dt.title',
                    DB::raw('COALESCE(c.client_name, c2.client_name)')
                )
                ->selectRaw('
                    ed.emp_id,
                    em.first_name,
                    em.last_name,
                    ed.deduction_type_id,
                    COALESCE(dt.title, "Other Deduction") as deduction_type_title,
                    COALESCE(c.client_name, c2.client_name) as client_name,
                    SUM(ed.payment) as total_payment
                ')
                ->orderByDesc('total_payment')
                ->get()
                ->map(function ($e) {
                    $name = trim(($e->last_name ?? '') . ', ' . ($e->first_name ?? ''));
                    if ($name === ', ') {
                        $name = "Employee #{$e->emp_id}";
                    }

                    return [
                        'emp_id'               => $e->emp_id,
                        'employee_name'        => $name,
                        'client_name'          => $e->client_name ?? '—',
                        'deduction_type_title' => $e->deduction_type_title,
                        'total_payment'        => (float) $e->total_payment,
                    ];
                })
                ->values()
                ->toArray();

            $total = count($rows);

            // Preview — first 4
            $preview = array_slice($rows, 0, self::PREVIEW_LIMIT);

            return [
                'total'     => $total,
                'month'     => now()->format('F Y'),
                'preview'   => $preview,
                'employees' => $rows,
            ];
        } catch (Throwable $e) {
            report($e);
            return $empty;
        }
    }

    /**
     * Recent Admin activities — AuditLog ng Admin users (user_type = 3).
     * May old_values / new_values para sa collapsible diff.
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
                        ->where('user_type', self::ADMIN_USER_TYPE);
                })
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->limit(self::ACTIVITY_LIMIT)
                ->get()
                ->map(fn ($log) => [
                    'id'               => $log->id,
                    'action'           => $log->action,
                    'model'            => $log->model,
                    'model_id'         => $log->model_id,
                    'description'      => $log->description,
                    'old_values'       => $log->old_values,
                    'new_values'       => $log->new_values,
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

    /**
     * This Month Deductions — per deduction type (SSS Calamity, SSS Loan, Pag-IBIG Calamity, Pag-IBIG Loan, etc.)
     * Base sa employee_payroll_deductions (source of truth) na na-create sa kasalukuyang buwan.
     *
     *  - total_employees : bilang ng DISTINCT emp_id na may deduction this month
     *  - total_amount    : kabuuang amount ng lahat ng deductions this month
     *  - preview         : unang 4 items lang (para sa card — parang Activity Logs)
     *  - breakdown       : per deduction type — employee_count, payment_count, total_amount, employees[]
     */
    private function thisMonthDeductions(): array
    {
        $empty = [
            'total_employees' => 0,
            'total_amount'    => 0,
            'month'           => now()->format('F Y'),
            'preview'         => [],
            'breakdown'       => [],
        ];

        try {
            $monthStart = now()->startOfMonth();
            $monthEnd   = now()->endOfMonth();

            $epd = 'employee_payroll_deductions';
            $ep  = 'employee_payroll';
            $dt  = 'deduction_types';
            $em  = 'employee_master';
            $cm  = 'client_master';

            // ✅ Group by deduction type — count employees + total amount
            $rows = DB::table("$epd as epd")
                ->join("$ep as ep", 'ep.payroll_id', '=', 'epd.employee_payroll_id')
                ->leftJoin("$dt as dt", 'dt.id', '=', 'epd.deduction_type_id')
                ->whereBetween('epd.created_at', [$monthStart, $monthEnd])
                ->groupBy('epd.deduction_type_id', 'dt.title')
                ->selectRaw('
                    epd.deduction_type_id,
                    COALESCE(dt.title, "Other Deduction") as deduction_type_title,
                    COUNT(DISTINCT ep.emp_id) as employee_count,
                    COUNT(*) as payment_count,
                    SUM(epd.amount) as total_amount
                ')
                ->orderByDesc('total_amount')
                ->get();

            if ($rows->isEmpty()) {
                return $empty;
            }

            // ✅ Per deduction type — list ng employees + client + amount
            $breakdown = [];
            foreach ($rows as $row) {
                $employees = DB::table("$epd as epd")
                    ->join("$ep as ep", 'ep.payroll_id', '=', 'epd.employee_payroll_id')
                    ->leftJoin("$em as em", 'em.emp_id', '=', 'ep.emp_id')
                    ->leftJoin("$cm as c", 'c.client_id', '=', 'em.client_id')
                    ->leftJoin("$cm as c2", function ($join) {
                        $join->whereRaw('em.client_id IS NULL')
                            ->on('c2.legacy_client_id', '=', 'em.legacy_client_id');
                    })
                    ->whereBetween('epd.created_at', [$monthStart, $monthEnd])
                    ->where('epd.deduction_type_id', $row->deduction_type_id)
                    ->groupBy(
                        'ep.emp_id',
                        'em.first_name',
                        'em.last_name',
                        DB::raw('COALESCE(c.client_name, c2.client_name)')
                    )
                    ->selectRaw('
                        ep.emp_id,
                        em.first_name,
                        em.last_name,
                        COALESCE(c.client_name, c2.client_name) as client_name,
                        SUM(epd.amount) as total_deducted
                    ')
                    ->orderByDesc('total_deducted')
                    ->get()
                    ->map(function ($e) {
                        $name = trim(($e->last_name ?? '') . ', ' . ($e->first_name ?? ''));
                        if ($name === ', ') {
                            $name = "Employee #{$e->emp_id}";
                        }

                        return [
                            'emp_id'         => $e->emp_id,
                            'employee_name'  => $name,
                            'client_name'    => $e->client_name ?? '—',
                            'total_deducted' => (float) $e->total_deducted,
                        ];
                    })
                    ->values()
                    ->toArray();

                $breakdown[] = [
                    'deduction_type_id'    => $row->deduction_type_id,
                    'deduction_type_title' => $row->deduction_type_title,
                    'employee_count'       => (int) $row->employee_count,
                    'payment_count'        => (int) $row->payment_count,
                    'total_amount'         => (float) $row->total_amount,
                    'employees'            => $employees,
                ];
            }

            // ✅ Preview — flat list ng lahat ng employees (lahat ng deduction types), first 4
            $preview = [];
            foreach ($breakdown as $type) {
                foreach ($type['employees'] as $emp) {
                    $preview[] = [
                        'deduction_type_title' => $type['deduction_type_title'],
                        'employee_name'        => $emp['employee_name'],
                        'client_name'          => $emp['client_name'],
                        'total_deducted'       => $emp['total_deducted'],
                    ];
                }
            }

            usort($preview, fn ($a, $b) => $b['total_deducted'] <=> $a['total_deducted']);
            $preview = array_slice($preview, 0, self::PREVIEW_LIMIT);

            return [
                'total_employees' => (int) collect($breakdown)->sum('employee_count'),
                'total_amount'    => (float) collect($breakdown)->sum('total_amount'),
                'month'           => now()->format('F Y'),
                'preview'         => $preview,
                'breakdown'       => $breakdown,
            ];
        } catch (Throwable $e) {
            report($e);
            return $empty;
        }
    }
}