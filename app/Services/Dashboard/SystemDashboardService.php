<?php

namespace App\Services\Dashboard;

use App\Models\AuditLog;
use App\Models\ClientMaster;
use App\Models\EmployeeMaster;
use Illuminate\Support\Facades\DB;
use Throwable;

class SystemDashboardService
{
    public function getData($user, array $welcome = []): array
    {
        return [
            'welcome'       => $welcome ?: $this->welcomeMessage($user),
            'active_users'  => $this->countActiveUsers(),
            'database_size' => $this->getDatabaseSize(),
            'error_count'   => $this->countErrors(),
            'audit_logs'    => $this->recentAuditLogs(6),
            'server_health' => $this->getServerHealth(),
            'summary'       => $this->summary(),
        ];
    }

    private function welcomeMessage($user): array
    {
        return [
            'user_name' => $user?->username ?? $user?->email ?? 'Guest',
            'user_role' => $user?->role ?? 'guest',
            'greeting'  => 'Welcome',
            'message'   => "Welcome back, " . ($user?->username ?? $user?->email ?? 'User') . "!",
            'date'      => now()->format('l, F j, Y'),
        ];
    }

    private function countActiveUsers(): int
    {
        try {
            return \App\Models\User::where('status', 'active')->count();
        } catch (Throwable $e) {
            return 0;
        }
    }

    private function getDatabaseSize(): string
    {
        try {
            $dbName = DB::getDatabaseName();
            $result = DB::selectOne(
                "SELECT ROUND(SUM(data_length + index_length) / 1024 / 1024 / 1024, 2) AS size_gb
                 FROM information_schema.tables
                 WHERE table_schema = ?",
                [$dbName]
            );

            $size = (float) ($result->size_gb ?? 0);
            return $size > 0 ? "{$size} GB" : "0 GB";
        } catch (Throwable $e) {
            return 'N/A';
        }
    }

    // =========================================================
    // ✅ ERRORS — 24h window (actionable, hindi misleading)
    // =========================================================

    private function countErrors(): int
    {
        try {
            return AuditLog::errors()
                ->where('created_at', '>=', now()->subDay())
                ->count();
        } catch (Throwable $e) {
            return 0;
        }
    }

    private function recentAuditLogs(int $limit = 6): array
    {
        return AuditLog::recent($limit)->get()->map(function ($log) {
            return [
                'id'               => $log->id,
                'user_id'          => $log->user_id,
                'user_name'        => $log->user_name,
                'action'           => $log->action,
                'model'            => $log->model,
                'model_id'         => $log->model_id,
                'description'      => $log->description,
                'old_values'       => $log->old_values,
                'new_values'       => $log->new_values,
                'ip_address'       => $log->ip_address,
                'created_at'       => $log->created_at?->toIso8601String(),
                'created_at_human' => $log->created_at?->diffForHumans(),
            ];
        })->toArray();
    }

    // =========================================================
    // ✅ SERVER HEALTH — platform-aware (Ubuntu live / Windows fallback)
    // =========================================================

    private function getServerHealth(): array
    {
        return \Cache::remember('dashboard.server_health', 60, function () {
            return [
                'cpu'  => $this->getCpuUsage(),
                'ram'  => $this->getRamUsage(),
                'disk' => $this->getDiskUsage(),
            ];
        });
    }

    private function getCpuUsage(): int
    {
        try {
            if (!function_exists('sys_getloadavg')) {
                return 0; // Windows fallback
            }

            $load = sys_getloadavg();
            if ($load === false || !is_array($load)) {
                return 0;
            }

            $cores = $this->getCpuCores();
            return (int) min(100, round(($load[0] / $cores) * 100));
        } catch (Throwable $e) {
            return 0;
        }
    }

    private function getCpuCores(): int
    {
        try {
            $cpuinfo = @file_get_contents('/proc/cpuinfo');
            if ($cpuinfo !== false) {
                $count = preg_match_all('/^processor\s*:/m', $cpuinfo);
                if ($count > 0) return $count;
            }

            return (int) (getenv('NUMBER_OF_PROCESSORS') ?: 1);
        } catch (Throwable $e) {
            return 1;
        }
    }

    private function getRamUsage(): int
    {
        try {
            $meminfo = @file_get_contents('/proc/meminfo');
            if ($meminfo === false) {
                return 0; // Windows fallback
            }

            preg_match('/MemTotal:\s+(\d+)/', $meminfo, $total);
            preg_match('/MemAvailable:\s+(\d+)/', $meminfo, $available);

            $totalKb = (int) ($total[1] ?? 0);
            $availKb = (int) ($available[1] ?? 0);

            if ($totalKb <= 0) return 0;
            return (int) round((($totalKb - $availKb) / $totalKb) * 100);
        } catch (Throwable $e) {
            return 0;
        }
    }

    private function getDiskUsage(): int
    {
        try {
            $total = disk_total_space(base_path());
            $free  = disk_free_space(base_path());

            if (!$total || $total <= 0) return 0;
            return (int) round((($total - $free) / $total) * 100);
        } catch (Throwable $e) {
            return 0;
        }
    }

    private function summary(): array
    {
        return [
            'total_employees'  => EmployeeMaster::where('status', 'active')->count(),
            'total_clients'    => ClientMaster::where('status', 'active')->count(),
            'total_audit_logs' => AuditLog::count(),
            'error_count'      => $this->countErrors(),
        ];
    }
}