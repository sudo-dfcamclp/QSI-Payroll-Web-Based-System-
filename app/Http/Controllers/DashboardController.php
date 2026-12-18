<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Services\Dashboard\SystemDashboardService;
use App\Services\Dashboard\PayrollDashboardService;
use App\Services\Dashboard\HRDashboardService;
use App\Services\Dashboard\AdminDashboardService;
use Illuminate\Http\Request;
use Throwable;

class DashboardController extends Controller
{
    public function __construct(
        private SystemDashboardService $system,
        private PayrollDashboardService $payroll,
        private HRDashboardService $hr,
        private AdminDashboardService $admin,
    ) {}

    public function index(Request $request)
    {
        try {
            $user = $request->user();

            if (!$user) {
                return response()->json(['success' => false, 'message' => 'Unauthenticated.'], 401);
            }

            $welcome = $this->getWelcomeData($user);

            $data = match ((int) $user->user_type) {
                2 => $this->system->getData($user, $welcome),
                3 => $this->admin->getData($user, $welcome),
                4 => $this->hr->getData($user, $welcome),
                5 => $this->payroll->getData($user, $welcome),
                default => ['welcome' => $welcome],
            };

            return response()->json([
                'success'   => true,
                'user_type' => (int) $user->user_type,
                'welcome'   => $welcome,
                'data'      => $data,
            ]);
        } catch (Throwable $e) {
            report($e);
            return response()->json([
                'success' => false,
                'message' => 'Unable to load dashboard.',
            ], 500);
        }
    }

    public function auditLogs(Request $request)
    {
        try {
            $page = max(1, (int) $request->input('page', 1));
            $perPage = max(1, min(100, (int) $request->input('per_page', 20)));

            $query = AuditLog::query()
                ->orderByDesc('created_at')
                ->orderByDesc('id');

            $total = $query->count();
            $logs = $query->skip(($page - 1) * $perPage)
                ->take($perPage)
                ->get()
                ->map(fn($log) => [
                    'id'               => $log->id,
                    'user_id'          => $log->user_id,
                    'user_name'        => $log->user_name,
                    'action'           => $log->action,
                    'model'            => $log->model,
                    'model_id'         => $log->model_id,
                    'description'      => $log->description,
                    'old_values'       => $log->old_values,      // ✅ Idagdag
                    'new_values'       => $log->new_values,      // ✅ Idagdag
                    'ip_address'       => $log->ip_address,
                    'created_at'       => $log->created_at?->toIso8601String(),
                    'created_at_human' => $log->created_at?->diffForHumans(),
                ]);

            return response()->json([
                'success'    => true,
                'logs'       => $logs,
                'pagination' => [
                    'current_page' => $page,
                    'last_page'    => (int) ceil($total / $perPage),
                    'total'        => $total,
                    'per_page'     => $perPage,
                    'from'         => $total ? (($page - 1) * $perPage) + 1 : 0,
                    'to'           => $total ? min($page * $perPage, $total) : 0,
                ],
            ]);
        } catch (Throwable $e) {
            report($e);
            return response()->json([
                'success' => false,
                'message' => 'Unable to load audit logs.',
            ], 500);
        }
    }

    public function summary()
    {
        try {
            return response()->json([
                'success' => true,
                'data'    => [
                    'total_employees'  => \App\Models\EmployeeMaster::where('status', 'active')->count(),
                    'total_clients'    => \App\Models\ClientMaster::where('status', 'active')->count(),
                    'total_audit_logs' => AuditLog::count(),
                    'error_count'      => AuditLog::errors()->count(),
                ],
            ]);
        } catch (Throwable $e) {
            report($e);
            return response()->json(['success' => false, 'message' => 'Unable to load summary.'], 500);
        }
    }

    private function getWelcomeData($user): array
    {
        $hour = (int) now()->format('G');
        $greeting = match (true) {
            $hour < 12 => 'Good morning',
            $hour < 18 => 'Good afternoon',
            default    => 'Good evening',
        };

        $displayName = $user->username ?? $user->email ?? 'User';

        $roleLabel = match ((int) $user->user_type) {
            1 => 'Not Assigned',
            2 => 'Super Admin',
            3 => 'Admin',
            4 => 'HR',
            5 => 'Payroll',
            default => 'User',
        };

        $profileUrl = !empty($user->profile)
            ? \Storage::disk('public')->url($user->profile)
            : null;

        return [
            'user_id'     => $user->user_id ?? null,
            'user_name'   => $displayName,
            'username'    => $user->username ?? null,
            'email'       => $user->email ?? null,
            'user_type'   => (int) ($user->user_type ?? 0),
            'role_label'  => $roleLabel,
            'greeting'    => $greeting,
            'message'     => "Welcome back, {$displayName}!",
            'date'        => now()->format('l, F j, Y'),
            'profile_url' => $profileUrl,
        ];
    }
}