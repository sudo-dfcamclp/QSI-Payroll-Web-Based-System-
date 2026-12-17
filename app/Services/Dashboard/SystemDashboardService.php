<?php

namespace App\Services\Dashboard;

use App\Models\AuditLog;
use App\Models\ClientMaster;
use App\Models\EmployeeMaster;
use Illuminate\Support\Facades\DB;
use Throwable;

class SystemDashboardService
{
    /**
     * ✅ Main data — System Dashboard
     */
    public function getData($user): array
    {
        return [
            'welcome'       => $this->welcomeMessage($user),
            'active_users'  => $this->countActiveUsers(),
            'database_size' => $this->getDatabaseSize(),
            'error_count'   => $this->countErrors(),
            'audit_logs'    => $this->recentAuditLogs(10),
            'server_health' => $this->getServerHealth(),
            'summary'       => $this->summary(),
        ];
    }

    /**
     * ✅ Welcome message
     */
    private function welcomeMessage($user): array
    {
        return [
            'user_name' => $user?->name ?? 'Guest',
            'user_role' => $user?->role ?? 'guest',
            'greeting'  => $this->greeting(),
            'message'   => "Welcome back, " . ($user?->name ?? 'User') . "!",
            'date'      => now()->format('l, F j, Y'),
        ];
    }

    /**
     * ✅ Count active users
     */
    private function countActiveUsers(): int
    {
        try {
            return \App\Models\User::where('status', 'active')->count();
        } catch (Throwable $e) {
            return 0;
        }
    }

    /**
     * ✅ Database size in GB
     */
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

    /**
     * ✅ Count system errors
     */
    private function countErrors(): int
    {
        try {
            return AuditLog::errors()->count();
        } catch (Throwable $e) {
            return 0;
        }
    }

    /**
     * ✅ Recent audit logs
     */
    private function recentAuditLogs(int $limit = 10): array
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
                'ip_address'       => $log->ip_address,
                'created_at'       => $log->created_at?->toIso8601String(),
                'created_at_human' => $log->created_at?->diffForHumans(),
            ];
        })->toArray();
    }

    /**
     * ✅ Server health — static values
     *    (i-integrate sa real server monitoring kung may monitoring tool)
     */
    private function getServerHealth(): array
    {
        return [
            'cpu'  => 24,
            'ram'  => 68,
            'disk' => 45,
        ];
    }

    /**
     * ✅ Summary stats
     */
    private function summary(): array
    {
        return [
            'total_employees'  => EmployeeMaster::where('status', 'active')->count(),
            'total_clients'    => ClientMaster::where('status', 'active')->count(),
            'total_audit_logs' => AuditLog::count(),
            'error_count'      => $this->countErrors(),
        ];
    }

    /**
     * ✅ Greeting base sa oras
     */
    private function greeting(): string
    {
        $hour = (int) now()->format('G');

        return match (true) {
            $hour < 12 => 'Good morning',
            $hour < 18 => 'Good afternoon',
            default    => 'Good evening',
        };
    }
}