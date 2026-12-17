<?php

namespace App\Http\Controllers;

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

    /**
     * ✅ Main entry — dispatch base sa user role
     * GET /api/dashboard
     */
    public function index(Request $request)
    {
        try {
            $user = $request->user();

            if (!$user) {
                return response()->json(['success' => false, 'message' => 'Unauthenticated.'], 401);
            }

            $data = match ($user->role) {
                'super_admin', 'admin' => $this->system->getData($user),
                'payroll'              => $this->payroll->getData($user),
                'hr'                   => $this->hr->getData($user),
                'employee'             => $this->admin->getData($user),
                default                => [
                    'welcome' => [
                        'user_name' => $user->name ?? 'User',
                        'greeting'  => 'Welcome',
                        'date'      => now()->format('l, F j, Y'),
                    ],
                ],
            };

            return response()->json([
                'success' => true,
                'type'    => $user->role,
                'data'    => $data,
            ]);
        } catch (Throwable $e) {
            report($e);
            return response()->json([
                'success' => false,
                'message' => 'Unable to load dashboard.',
            ], 500);
        }
    }
}