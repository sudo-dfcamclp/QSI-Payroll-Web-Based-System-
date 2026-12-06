<?php

namespace App\Http\Controllers;

use App\Models\Role;
use App\Models\User;
use App\Models\UserType;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

class UserManagementController extends Controller
{
    public function index()
    {
        return view('admin.UserManagement');
    }

    public function users(Request $request): JsonResponse
    {
        $search = trim((string) $request->input('search', ''));
        $status = trim((string) $request->input('status', 'all'));

        $users = User::query()
            ->with('userType:id,name')
            ->whereNotIn('user_id', function ($query) {
                $query->select('user_id')
                    ->from('user_roles')
                    ->where('role_id', Role::SUPER_ADMIN);
            })
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($query) use ($search) {
                    $query->where('username', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%");
                });
            })
            ->when(
                in_array($status, ['active', 'pending', 'disabled'], true),
                function ($query) use ($status) {
                    $query->where('status', $status);
                }
            )
            ->orderBy('user_id', 'desc')
            ->paginate(15)
            ->withQueryString();

        $items = collect($users->items())->map(function ($user) {
            return [
                'user_id'        => $user->user_id,
                'username'       => $user->username,
                'email'          => $user->email,
                'profile'        => $user->profile,
                'status'         => $user->status,
                'user_type'      => $user->user_type ? (int) $user->user_type : null,
                'user_type_name' => $user->userType?->name,
                'created_at'     => $user->created_at,
                'updated_at'     => $user->updated_at,
            ];
        })->all();

        return response()->json([
            'success' => true,
            'users' => $items,
            'pagination' => [
                'current_page' => $users->currentPage(),
                'last_page' => $users->lastPage(),
                'per_page' => $users->perPage(),
                'total' => $users->total(),
                'from' => $users->firstItem(),
                'to' => $users->lastItem(),
            ],
        ]);
    }

    public function deletedUsers(Request $request): JsonResponse
    {
        $search = trim((string) $request->input('search', ''));

        $users = User::onlyTrashed()
            ->with('userType:id,name')
            ->whereNotIn('user_id', function ($query) {
                $query->select('user_id')
                    ->from('user_roles')
                    ->where('role_id', Role::SUPER_ADMIN);
            })
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($query) use ($search) {
                    $query->where('username', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%");
                });
            })
            ->orderBy('delete_at', 'desc')
            ->paginate(15)
            ->withQueryString();

        $items = collect($users->items())->map(function ($user) {
            return [
                'user_id'        => $user->user_id,
                'username'       => $user->username,
                'email'          => $user->email,
                'profile'        => $user->profile,
                'status'         => $user->status,
                'user_type'      => $user->user_type ? (int) $user->user_type : null,
                'user_type_name' => $user->userType?->name,
                'delete_at'      => $user->delete_at,
            ];
        })->all();

        return response()->json([
            'success' => true,
            'users' => $items,
            'pagination' => [
                'current_page' => $users->currentPage(),
                'last_page' => $users->lastPage(),
                'per_page' => $users->perPage(),
                'total' => $users->total(),
                'from' => $users->firstItem(),
                'to' => $users->lastItem(),
            ],
        ]);
    }

    public function userTypes(): JsonResponse
    {
        // ✅ Kukunin lang mula sa database. 
        // Wala nang prepend dito. I-assume na nasa DB na ang "Not Assigned" (id=0).
        $types = UserType::query()
            ->where('id', '!=', 2) // Exclude Super Admin
            ->orderBy('id')
            ->get(['id', 'name'])
            ->map(function ($type) {
                return [
                    'id' => (int) $type->id,
                    'name' => $type->name
                ];
            });

        return response()->json([
            'success' => true,
            'data' => $types,
        ]);
    }

    public function setUserType(Request $request, User $user): JsonResponse
    {
        if ($user->hasRoleId(Role::SUPER_ADMIN)) {
            return response()->json(['success' => false, 'message' => 'Super Admin users cannot be modified.'], 403);
        }

        if ((int) $request->user()->user_id === (int) $user->user_id) {
            return response()->json(['success' => false, 'message' => 'You cannot change your own user type.'], 403);
        }

        $validated = $request->validate([
            'user_type' => [
                'nullable',
                'integer',
                // 0 (Not Assigned) ay exempted sa exists check, pero kung > 0, dapat existing.
                Rule::exists('user_types', 'id')->where(fn ($q) => $q->where('id', '!=', 2)),
            ],
        ]);

        $userType = (int) ($validated['user_type'] ?? 0);
        $user->user_type = $userType > 0 ? $userType : null;
        $user->save();

        $user->load('userType:id,name');

        return response()->json([
            'success' => true,
            'message' => $user->user_type ? 'User type updated successfully.' : 'User type cleared successfully.',
            'user' => [
                'user_id'        => $user->user_id,
                'username'       => $user->username,
                'email'          => $user->email,
                'profile'        => $user->profile,
                'status'         => $user->status,
                'user_type'      => $user->user_type ? (int) $user->user_type : null,
                'user_type_name' => $user->userType?->name,
            ],
        ]);
    }

    public function toggleStatus(User $user): JsonResponse
    {
        if ($user->hasRoleId(Role::SUPER_ADMIN)) {
            return response()->json(['success' => false, 'message' => 'Super Admin users cannot be modified.'], 403);
        }
        if ((int) request()->user()->user_id === (int) $user->user_id) {
            return response()->json(['success' => false, 'message' => 'You cannot change your own account status.'], 403);
        }

        $user->status = $user->status === 'active' ? 'disabled' : 'active';
        $user->save();

        return response()->json([
            'success' => true,
            'message' => $user->status === 'active' ? 'User activated successfully.' : 'User disabled successfully.',
            'user' => [
                'user_id' => $user->user_id,
                'username' => $user->username,
                'email' => $user->email,
                'profile' => $user->profile,
                'status' => $user->status,
                'user_type' => $user->user_type ? (int) $user->user_type : null,
                'created_at' => $user->created_at,
                'updated_at' => $user->updated_at,
            ],
        ]);
    }

    public function resetPassword(Request $request, User $user): JsonResponse
    {
        if ($user->hasRoleId(Role::SUPER_ADMIN)) {
            return response()->json(['success' => false, 'message' => 'Super Admin passwords cannot be reset here.'], 403);
        }
        if ((int) request()->user()->user_id === (int) $user->user_id) {
            return response()->json(['success' => false, 'message' => 'You cannot reset your own password here.'], 403);
        }

        $validated = $request->validate(['password' => ['required', 'string', 'min:8', 'confirmed']]);
        $user->password = Hash::make($validated['password']);
        $user->save();

        return response()->json(['success' => true, 'message' => 'User password reset successfully.']);
    }

    public function deleteUser(User $user): JsonResponse
    {
        if ($user->hasRoleId(Role::SUPER_ADMIN)) {
            return response()->json(['success' => false, 'message' => 'Super Admin users cannot be deleted.'], 403);
        }
        if ((int) request()->user()->user_id === (int) $user->user_id) {
            return response()->json(['success' => false, 'message' => 'You cannot delete your own account.'], 403);
        }
        if ($user->trashed()) {
            return response()->json(['success' => false, 'message' => 'User is already deleted.'], 400);
        }

        $user->delete();
        return response()->json(['success' => true, 'message' => 'User account deleted successfully.']);
    }

    public function forceDeleteUser(int $userId): JsonResponse
    {
        $user = User::withTrashed()->find($userId);
        if (!$user) return response()->json(['success' => false, 'message' => 'User not found.'], 404);
        if ($user->hasRoleId(Role::SUPER_ADMIN)) return response()->json(['success' => false, 'message' => 'Super Admin users cannot be permanently deleted.'], 403);
        if ((int) request()->user()->user_id === (int) $user->user_id) return response()->json(['success' => false, 'message' => 'You cannot permanently delete your own account.'], 403);
        if (!$user->trashed()) return response()->json(['success' => false, 'message' => 'User must be soft deleted before permanent deletion.'], 403);

        DB::transaction(function () use ($user) {
            DB::table('user_roles')->where('user_id', $user->user_id)->delete();
            $user->forceDelete();
        });

        return response()->json(['success' => true, 'message' => 'User account permanently deleted.']);
    }
}