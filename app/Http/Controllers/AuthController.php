<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AuthController extends Controller
{
    // Return current user permissions
    public function permissions()
    {
        $user = Auth::user();

        if (!$user) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthenticated.',
            ], 401);
        }

        // Get all role IDs assigned to the current user
        $roleIds = $user->roles
            ->pluck('role_id')
            ->map(fn ($roleId) => (int) $roleId)
            ->values()
            ->toArray();

        /*
        |--------------------------------------------------------------------------
        | ALLOWED TABS
        |--------------------------------------------------------------------------
        |
        | Permissions are ADDITIVE.
        | Multiple roles combine their allowed tabs.
        |
        */

        $allowedTabs = [];

        // Settings — available to every authenticated user
        $allowedTabs = array_merge($allowedTabs, [
            'settings',
        ]);

        // Super Admin
        if (in_array(1, $roleIds, true)) {
            $allowedTabs = array_merge($allowedTabs, [
                'employee-info',
                'employee-batch',
                'employee-deduction',
                'employee-payroll',
                'first-last-cutoff',
                'payroll-config',
                'contract-monitoring',
                'client-master',
                'user-management',
                'role-management',
                'system-settings',
                'billing-transaction',
                'old-deduction',
                'mandatory',
                'deduction-type',
                'batch-payroll',
            ]);
        }

        // Payroll
        if (in_array(2, $roleIds, true)) {
            $allowedTabs = array_merge($allowedTabs, [
                'employee-deduction',
                'employee-payroll',
                'first-last-cutoff',
                'payroll-config',
                'billing-transaction',
                'old-deduction',
                'mandatory',
                'batch-payroll',
            ]);
        }

        // Admin
        if (in_array(3, $roleIds, true)) {
            $allowedTabs = array_merge($allowedTabs, [
                'employee-info',
                'employee-deduction',
                'contract-monitoring',
                'client-master',
                'deduction-type',
            ]);
        }

        // HR
        if (in_array(4, $roleIds, true)) {
            $allowedTabs = array_merge($allowedTabs, [
                'employee-info',
                'employee-batch',
                'employee-deduction',
                'contract-monitoring',
            ]);
        }

        // Remove duplicate tabs
        $allowedTabs = array_values(array_unique($allowedTabs));

        return response()->json([
            'success' => true,

            'user' => [
                'user_id' => $user->user_id,
            ],

            'roles' => $roleIds,

            'allowed_tabs' => $allowedTabs,

            // NEW: per-user write permissions (Shape 2)
            // { "employee-deduction.create": true, ... }
            // Missing key = denied.
            'permissions' => $user->permissionMap(),
        ]);
    }

    // Logout authenticated user
    public function logout(Request $request)
    {
        $user = Auth::user();

        Auth::logout();

        $request->session()->invalidate();

        $request->session()->regenerateToken();

        // 🆕 Forget the remember-me cookie (prevents silent re-login on back)
        $recallerName = Auth::guard('web')->getRecallerName();
        $cookie = cookie()->forget($recallerName);

        // 🆕 Wipe remember_token in DB (server-side invalidation)
        if ($user) {
            $user->forceFill([
                'remember_token' => null,
            ])->save();
        }

        // 🆕 Return JSON for AJAX requests (used by sidebar.js fetch)
        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'success'  => true,
                'message'  => 'Logged out successfully.',
                'redirect' => route('login'),
            ], 200)->withCookie($cookie);
        }

        // Traditional form submission fallback
        return redirect()->route('login')->withCookie($cookie);
    }
}