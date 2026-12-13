<?php

namespace App\Http\Controllers;

use App\Models\Role;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PermissionController extends Controller
{
    /**
     * GET /api/admin/permissions/catalog
     * Full catalog from config/permissions.php for the admin UI.
     */
    public function catalog(): JsonResponse
    {
        $groups = [];

        foreach (config('permissions', []) as $group => $meta) {
            $actions = [];
            foreach ($meta['actions'] ?? [] as $action => $label) {
                $actions[] = [
                    'key'    => "{$group}.{$action}",
                    'action' => $action,
                    'label'  => $label,
                ];
            }

            $groups[] = [
                'group'   => $group,
                'label'   => $meta['label'] ?? $group,
                'actions' => $actions,
            ];
        }

        return response()->json([
            'success' => true,
            'groups'  => $groups,
        ]);
    }

    /**
     * GET /api/admin/users/{user}/permissions
     * Returns the user's current grants + whether they are Super Admin.
     */
    public function forUser(User $user): JsonResponse
    {
        return response()->json([
            'success'  => true,
            'user_id'  => $user->user_id,
            'is_super' => $user->hasRoleId(Role::SUPER_ADMIN),
            'granted'  => $user->permissionMap(),
        ]);
    }

    /**
     * PATCH /api/admin/users/{user}/permissions
     *
     * Single mode:
     *   { "name": "employee-deduction.create", "allowed": true }
     *
     * Bulk mode:
     *   { "permissions": { "employee-deduction.create": true, "client-master.update": false } }
     */
    public function updateUser(Request $request, User $user): JsonResponse
    {
        if ($user->hasRoleId(Role::SUPER_ADMIN)) {
            return response()->json([
                'success' => false,
                'message' => 'Super Admin permissions cannot be modified here.',
            ], 403);
        }

        // Bulk mode
        if ($request->has('permissions') && is_array($request->input('permissions'))) {
            $catalog = $this->validKeys();

            DB::transaction(function () use ($request, $user, $catalog) {
                foreach ($request->input('permissions') as $key => $allowed) {
                    if (! in_array($key, $catalog, true)) {
                        continue;
                    }
                    $user->setPermission($key, (bool) $allowed);
                }
            });

            return response()->json([
                'success' => true,
                'message' => 'Permissions updated.',
                'granted' => $user->permissionMap(),
            ]);
        }

        // Single mode
        $validated = $request->validate([
            'name'    => ['required', 'string'],
            'allowed' => ['required', 'boolean'],
        ]);

        if (! in_array($validated['name'], $this->validKeys(), true)) {
            return response()->json([
                'success' => false,
                'message' => 'Unknown permission key.',
            ], 422);
        }

        $user->setPermission($validated['name'], (bool) $validated['allowed']);

        return response()->json([
            'success' => true,
            'message' => $validated['allowed']
                ? 'Permission granted.'
                : 'Permission revoked.',
            'granted' => $user->permissionMap(),
        ]);
    }

    /**
     * Flatten config/permissions.php into a flat list of valid keys.
     */
    protected function validKeys(): array
    {
        $keys = [];
        foreach (config('permissions', []) as $group => $meta) {
            foreach (array_keys($meta['actions'] ?? []) as $action) {
                $keys[] = "{$group}.{$action}";
            }
        }
        return $keys;
    }
}