<?php

namespace App\Services\Dashboard;

use App\Models\AuditLog;
use App\Models\ClientMaster;
use App\Models\EmployeeMaster;
use App\Models\EmployeePayroll;
use App\Models\PayrollPeriod;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

class PayrollDashboardService
{
    /** Cache key ng Pending Employees (i-forget ito kapag may nag-save/close/reopen ng payroll). */
    public const PENDING_EMPLOYEES_CACHE_KEY = 'dashboard.payroll.pending_employees';
    private const PENDING_EMPLOYEES_TTL = 60; // 1 minuto (mabilis mag-refresh)

    /** user_type ng Payroll (tugma sa DashboardController). */
    private const PAYROLL_USER_TYPE = 5;

    /** Ilan ang ipapadala sa modal ng Activity Logs (para hindi bumigat ang response). */
    private const ACTIVITY_LOG_LIMIT = 100;

    /** Ilan ang ipapakita sa card. */
    private const ACTIVITY_LOG_PREVIEW = 5;

    public function getData($user, array $welcome = []): array
    {
        return [
            'welcome'            => $welcome,
            'this_month_payroll' => $this->thisMonthPayroll($user),
            'pending_cutoffs'    => $this->pendingCutoffs($user),
            'active_employees'   => $this->activeEmployees(),
            'pending_employees'  => $this->pendingEmployees($user),
            'last_payroll_run'   => $this->lastPayrollRun($user),
            'activity_logs'      => $this->activityLogs(),
        ];
    }

    /**
     * ✅ Manual cache invalidation — tawagin ito kapag may nag-close/reopen/archive
     *    ng cutoff o nag-save ng payroll.
     */
    public static function invalidatePendingEmployeesCache(): void
    {
        Cache::forget(self::PENDING_EMPLOYEES_CACHE_KEY);
    }

    /** This Month Done Payroll — per user (entry_by), isang query. */
    private function thisMonthPayroll($user): array
    {
        try {
            $now        = now();
            $monthStart = $now->copy()->startOfMonth();
            $monthEnd   = $now->copy()->endOfMonth();
            $userId     = (int) ($user->user_id ?? $user->id ?? 0);

            $ep = (new EmployeePayroll)->getTable();
            $cm = (new ClientMaster)->getTable();

            $breakdown = DB::table("$ep as ep")
                ->leftJoin("$cm as c", 'c.client_id', '=', 'ep.client_id')
                ->where('ep.entry_by', $userId)
                ->where('ep.payroll_status', 'done')
                ->whereBetween('ep.entry_date', [$monthStart, $monthEnd])
                ->groupBy('ep.client_id', 'c.client_name')
                ->selectRaw('
                    ep.client_id,
                    c.client_name,
                    COUNT(*) as payroll_count,
                    SUM(ep.gross_pay) as total_gross
                ')
                ->orderByDesc('payroll_count')
                ->get()
                ->map(fn ($r) => [
                    'client_id'     => $r->client_id,
                    'client_name'   => $r->client_name ?? "Client #{$r->client_id}",
                    'payroll_count' => (int) $r->payroll_count,
                    'total_gross'   => (float) $r->total_gross,
                ]);

            return [
                'total'        => (int) $breakdown->sum('payroll_count'),
                'client_count' => $breakdown->count(),
                'gross_total'  => (float) $breakdown->sum('total_gross'),
                'month'        => $now->format('F Y'),
                'breakdown'    => $breakdown->values()->toArray(),
            ];
        } catch (Throwable $e) {
            report($e);
            return [
                'total'        => 0,
                'client_count' => 0,
                'gross_total'  => 0,
                'month'        => now()->format('F Y'),
                'breakdown'    => [],
            ];
        }
    }

    /**
     * ✅ Pending Cutoffs — open cutoffs (status 0, hindi archived).
     *    This Month = end_date nasa kasalukuyang buwan.
     *    Overdue    = end_date mas luma pa sa buwang ito.
     */
    private function pendingCutoffs($user = null): array
    {
        $empty = ['total' => 0, 'this_month' => 0, 'overdue' => 0, 'breakdown' => []];

        try {
            $periods = PayrollPeriod::query()
                ->whereNull('archived_at')
                ->where('status', PayrollPeriod::STATUS_OPEN)
                ->get(['period_id', 'client_id', 'legacy_client_id', 'end_date']);

            if ($periods->isEmpty()) {
                return $empty;
            }

            $monthStart = now()->startOfMonth()->toDateString();
            $monthEnd   = now()->endOfMonth()->toDateString();
            $thisMonth  = 0;
            $overdue    = 0;

            foreach ($periods as $period) {
                if (!$period->end_date) {
                    continue;
                }

                $end = Carbon::parse($period->end_date)->toDateString();

                if ($end < $monthStart) {
                    $overdue++;
                } elseif ($end <= $monthEnd) {
                    $thisMonth++;
                }
            }

            $clientIds = $periods->pluck('client_id')->filter()->unique()->values()->all();
            $legacyIds = $periods->whereNull('client_id')
                ->pluck('legacy_client_id')
                ->map(fn ($v) => trim((string) $v))
                ->filter()
                ->unique()
                ->values()
                ->all();

            $clients = ClientMaster::query()
                ->where(function ($q) use ($clientIds, $legacyIds) {
                    if ($clientIds) {
                        $q->whereIn('client_id', $clientIds);
                    }
                    if ($legacyIds) {
                        $q->orWhereIn('legacy_client_id', $legacyIds);
                    }
                })
                ->get(['client_id', 'client_name', 'legacy_client_id']);

            $byId     = $clients->keyBy('client_id');
            $byLegacy = $clients
                ->filter(fn ($c) => trim((string) $c->legacy_client_id) !== '')
                ->keyBy(fn ($c) => trim((string) $c->legacy_client_id));

            $counts = [];
            foreach ($periods as $period) {
                if ($period->client_id !== null) {
                    $key    = 'c:' . $period->client_id;
                    $client = $byId[$period->client_id] ?? null;
                    $id     = $period->client_id;
                } else {
                    $legacy = trim((string) $period->legacy_client_id);
                    $key    = 'l:' . $legacy;
                    $client = $byLegacy[$legacy] ?? null;
                    $id     = $client?->client_id;
                }

                $counts[$key] ??= [
                    'client_id'    => $id,
                    'client_name'  => $client?->client_name
                        ?? ($id ? "Client #{$id}" : 'Unknown client'),
                    'cutoff_count' => 0,
                ];
                $counts[$key]['cutoff_count']++;
            }

            $breakdown = collect($counts)->sortByDesc('cutoff_count')->values();

            return [
                'total'      => (int) $breakdown->sum('cutoff_count'),
                'this_month' => $thisMonth,
                'overdue'    => $overdue,
                'breakdown'  => $breakdown->toArray(),
            ];
        } catch (Throwable $e) {
            report($e);
            return $empty;
        }
    }

    /** Active Employees — parehong rules ng CutoffEmployeeService. */
    private function activeEmployees(): array
    {
        try {
            $em = (new EmployeeMaster)->getTable();
            $br = 'employee_basic_rate';

            $eligible = function () use ($em, $br) {
                return DB::table("$em as em")
                    ->whereNotNull('em.employment_status')
                    ->whereRaw("UPPER(TRIM(em.employment_status)) NOT IN ('T','W','X','Y','Z')")
                    ->whereExists(function ($q) use ($br) {
                        $q->select(DB::raw(1))
                            ->from("$br as br")
                            ->whereColumn('br.emp_id', 'em.emp_id')
                            ->where('br.employee_status', 1);
                    });
            };

            $byClient = $eligible()
                ->whereNotNull('em.client_id')
                ->groupBy('em.client_id')
                ->selectRaw('em.client_id as cid, COUNT(*) as cnt')
                ->pluck('cnt', 'cid')
                ->mapWithKeys(fn ($v, $k) => [(string) $k => (int) $v]);

            $byLegacy = $eligible()
                ->whereNull('em.client_id')
                ->whereNotNull('em.legacy_client_id')
                ->groupBy('em.legacy_client_id')
                ->selectRaw('em.legacy_client_id as lid, COUNT(*) as cnt')
                ->pluck('cnt', 'lid')
                ->mapWithKeys(fn ($v, $k) => [(string) $k => (int) $v]);

            if ($byClient->isEmpty() && $byLegacy->isEmpty()) {
                return ['total' => 0, 'breakdown' => []];
            }

            $clients = ClientMaster::query()
                ->where(function ($q) use ($byClient, $byLegacy) {
                    if ($byClient->isNotEmpty()) {
                        $q->whereIn('client_id', $byClient->keys()->all());
                    }
                    if ($byLegacy->isNotEmpty()) {
                        $q->orWhereIn('legacy_client_id', $byLegacy->keys()->all());
                    }
                })
                ->get(['client_id', 'client_name', 'legacy_client_id']);

            $breakdown = $clients->map(function ($client) use ($byClient, $byLegacy) {
                $count = (int) ($byClient[(string) $client->client_id] ?? 0);

                $legacy = trim((string) ($client->legacy_client_id ?? ''));
                if ($legacy !== '') {
                    $count += (int) ($byLegacy[$legacy] ?? 0);
                }

                return [
                    'client_id'      => $client->client_id,
                    'client_name'    => $client->client_name ?? "Client #{$client->client_id}",
                    'employee_count' => $count,
                ];
            })
                ->filter(fn ($row) => $row['employee_count'] > 0)
                ->sortByDesc('employee_count')
                ->values();

            return [
                'total'     => (int) $breakdown->sum('employee_count'),
                'breakdown' => $breakdown->toArray(),
            ];
        } catch (Throwable $e) {
            report($e);
            return ['total' => 0, 'breakdown' => []];
        }
    }

    /**
     * Pending Employees — naka-cache (1 minuto).
     * I-clear gamit ang: PayrollDashboardService::invalidatePendingEmployeesCache();
     */
    private function pendingEmployees($user = null): array
    {
        try {
            return Cache::remember(
                self::PENDING_EMPLOYEES_CACHE_KEY,
                self::PENDING_EMPLOYEES_TTL,
                fn () => $this->computePendingEmployees()
            );
        } catch (Throwable $e) {
            report($e);
            return ['total' => 0, 'this_month' => 0, 'overdue' => 0, 'breakdown' => []];
        }
    }

    /**
     * Parehong rules ng CutoffEmployeeService:
     *  para sa bawat OPEN cutoff: eligible employees ng client MINUS mga done na.
     *
     * ✅ OPEN cutoffs lang (status = 0, archived_at IS NULL)
     * ✅ This Month / Overdue — base sa end_date ng cutoff.
     */
    private function computePendingEmployees(): array
    {
        $empty = ['total' => 0, 'this_month' => 0, 'overdue' => 0, 'breakdown' => []];

        try {
            // 1) OPEN cutoffs only
            $periods = PayrollPeriod::query()
                ->whereNull('archived_at')
                ->where('status', PayrollPeriod::STATUS_OPEN)
                ->get(['period_id', 'client_id', 'legacy_client_id', 'end_date']);

            if ($periods->isEmpty()) {
                return $empty;
            }

            // 2) Clients
            $clientIds = $periods->pluck('client_id')->filter()->unique()->values()->all();
            $legacyIds = $periods->whereNull('client_id')
                ->pluck('legacy_client_id')
                ->map(fn ($v) => trim((string) $v))
                ->filter()->unique()->values()->all();

            $clients = ClientMaster::query()
                ->where(function ($q) use ($clientIds, $legacyIds) {
                    if ($clientIds) {
                        $q->whereIn('client_id', $clientIds);
                    }
                    if ($legacyIds) {
                        $q->orWhereIn('legacy_client_id', $legacyIds);
                    }
                })
                ->get(['client_id', 'client_name', 'legacy_client_id']);

            $byId = $clients->keyBy('client_id');
            $byLegacyClient = $clients
                ->filter(fn ($c) => trim((string) $c->legacy_client_id) !== '')
                ->keyBy(fn ($c) => trim((string) $c->legacy_client_id));

            $monthStart = now()->startOfMonth()->toDateString();
            $monthEnd   = now()->endOfMonth()->toDateString();

            $periodClient = [];
            $periodGroup  = [];

            foreach ($periods as $period) {
                $client = $period->client_id !== null
                    ? ($byId[$period->client_id] ?? null)
                    : ($byLegacyClient[trim((string) $period->legacy_client_id)] ?? null);

                if (!$client) {
                    continue;
                }

                $periodClient[$period->period_id] = $client;

                $group = null;
                if ($period->end_date) {
                    $end = Carbon::parse($period->end_date)->toDateString();

                    if ($end < $monthStart) {
                        $group = 'overdue';
                    } elseif ($end <= $monthEnd) {
                        $group = 'this_month';
                    }
                }
                $periodGroup[$period->period_id] = $group;
            }

            if (empty($periodClient)) {
                return $empty;
            }

            // 3) Eligible employees
            $resolved   = collect($periodClient)->unique('client_id');
            $eClientIds = $resolved->pluck('client_id')->all();
            $eLegacyIds = $resolved
                ->map(fn ($c) => trim((string) $c->legacy_client_id))
                ->filter()->unique()->values()->all();

            $em = (new EmployeeMaster)->getTable();

            $eligible = function () use ($em) {
                return DB::table("$em as em")
                    ->whereNotNull('em.employment_status')
                    ->whereRaw("UPPER(TRIM(em.employment_status)) NOT IN ('T','W','X','Y','Z')")
                    ->whereIn('em.emp_id', function ($q) {
                        $q->select('emp_id')
                            ->from('employee_basic_rate')
                            ->where('employee_status', 1);
                    });
            };

            $cols = ['em.emp_id', 'em.client_id', 'em.legacy_client_id', 'em.employee_num'];

            $byClientRows = $eligible()
                ->whereIn('em.client_id', $eClientIds)
                ->get($cols);

            $byLegacyRows = $eLegacyIds
                ? $eligible()
                    ->whereNull('em.client_id')
                    ->whereIn('em.legacy_client_id', $eLegacyIds)
                    ->get($cols)
                : collect();

            $empByClient = [];
            foreach ($byClientRows as $emp) {
                $empByClient[$emp->client_id][] = $emp;
            }

            $empByLegacy = [];
            foreach ($byLegacyRows as $emp) {
                $empByLegacy[trim((string) $emp->legacy_client_id)][] = $emp;
            }

            // 4) Done payroll rows ng mga OPEN cutoff
            $doneRows = DB::table((new EmployeePayroll)->getTable())
                ->whereIn('period_id', array_keys($periodClient))
                ->where(function ($q) {
                    $q->whereNull('payroll_status')->orWhere('payroll_status', 'done');
                })
                ->get(['period_id', 'client_id', 'emp_id', 'employee_num']);

            $doneNums = [];
            $doneIds  = [];
            foreach ($doneRows as $row) {
                $num = trim((string) ($row->employee_num ?? ''));
                if ($num !== '') {
                    $doneNums[$row->period_id][$num] = true;
                }
                if ($row->client_id !== null && $row->emp_id !== null) {
                    $doneIds[$row->period_id][$row->client_id . '|' . $row->emp_id] = true;
                }
            }

            // 5) Bilangin ang pending per cutoff
            $counts           = [];
            $thisMonthPending = 0;
            $overduePending   = 0;

            foreach ($periodClient as $periodId => $client) {
                $list = $empByClient[$client->client_id] ?? [];

                $legacy = trim((string) ($client->legacy_client_id ?? ''));
                if ($legacy !== '' && isset($empByLegacy[$legacy])) {
                    $list = array_merge($list, $empByLegacy[$legacy]);
                }

                $pending = 0;
                foreach ($list as $emp) {
                    $num = trim((string) ($emp->employee_num ?? ''));

                    $isDone = ($num !== '' && isset($doneNums[$periodId][$num]))
                        || ($emp->client_id !== null
                            && isset($doneIds[$periodId][$emp->client_id . '|' . $emp->emp_id]));

                    if (!$isDone) {
                        $pending++;
                    }
                }

                if ($pending > 0) {
                    $counts[$client->client_id] ??= [
                        'client_id'      => $client->client_id,
                        'client_name'    => $client->client_name ?? "Client #{$client->client_id}",
                        'employee_count' => 0,
                    ];
                    $counts[$client->client_id]['employee_count'] += $pending;

                    if (($periodGroup[$periodId] ?? null) === 'this_month') {
                        $thisMonthPending += $pending;
                    } elseif (($periodGroup[$periodId] ?? null) === 'overdue') {
                        $overduePending += $pending;
                    }
                }
            }

            $breakdown = collect($counts)->sortByDesc('employee_count')->values();

            return [
                'total'      => (int) $breakdown->sum('employee_count'),
                'this_month' => $thisMonthPending,
                'overdue'    => $overduePending,
                'breakdown'  => $breakdown->toArray(),
            ];
        } catch (Throwable $e) {
            report($e);
            return $empty;
        }
    }

    /** Last payroll run — global. */
    private function lastPayrollRun($user = null): array
    {
        try {
            $last = EmployeePayroll::query()
                ->where('payroll_status', 'done')
                ->orderByDesc('entry_date')
                ->orderByDesc('payroll_id')
                ->first(['payroll_id', 'period_id', 'client_id', 'entry_date']);

            if (!$last) {
                return ['date' => null, 'total' => 0, 'count' => 0, 'client_name' => null];
            }

            $agg = EmployeePayroll::query()
                ->where('payroll_status', 'done')
                ->where('period_id', $last->period_id)
                ->selectRaw('COUNT(*) as cnt, SUM(gross_pay) as total')
                ->first();

            $client = ClientMaster::where('client_id', $last->client_id)->first(['client_id', 'client_name']);

            $date = $last->entry_date?->format('M d, Y')
                ?? PayrollPeriod::where('period_id', $last->period_id)->first()?->end_date?->format('M d, Y');

            return [
                'date'        => $date,
                'total'       => (float) ($agg->total ?? 0),
                'count'       => (int) ($agg->cnt ?? 0),
                'client_name' => $client?->client_name ?? "Client #{$last->client_id}",
                'period_id'   => $last->period_id,
            ];
        } catch (Throwable $e) {
            report($e);
            return ['date' => null, 'total' => 0, 'count' => 0, 'client_name' => null];
        }
    }

    /**
     * Activity Logs — aksyon ng Payroll users lang (user_type = 5).
     *  - total  : kabuuang bilang ng logs
     *  - recent : pinakabagong 5 (para sa card)
     *  - logs   : hanggang ACTIVITY_LOG_LIMIT (para sa View modal, may pagination sa JS)
     *
     *  ✅ May old_values / new_values para sa collapsible diff (tulad ng System dashboard)
     */
    private function activityLogs(): array
    {
        $empty = ['total' => 0, 'recent' => [], 'logs' => []];

        try {
            $userModel = config('auth.providers.users.model');
            $instance  = new $userModel;
            $table     = $instance->getTable();
            $key       = $instance->getKeyName();

            $base = fn () => AuditLog::query()
                ->whereIn('user_id', function ($q) use ($table, $key) {
                    $q->select($key)
                        ->from($table)
                        ->where('user_type', self::PAYROLL_USER_TYPE);
                });

            $total = (int) $base()->count();

            $logs = $base()
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->limit(self::ACTIVITY_LOG_LIMIT)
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
                ->values();

            return [
                'total'  => $total,
                'recent' => $logs->take(self::ACTIVITY_LOG_PREVIEW)->values()->toArray(),
                'logs'   => $logs->toArray(),
            ];
        } catch (Throwable $e) {
            report($e);
            return $empty;
        }
    }
}