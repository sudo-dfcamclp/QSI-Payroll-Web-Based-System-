<?php

namespace App\Models;

use App\Models\Role;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use HasFactory, Notifiable, SoftDeletes;

    protected $table = 'users';
    protected $primaryKey = 'user_id';
    public $incrementing = true;
    protected $keyType = 'int';

    const DELETED_AT = 'delete_at';

    protected $fillable = [
        'username',
        'email',
        'password',
        'profile',
        'user_type',        
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'password'  => 'hashed',
            'delete_at' => 'datetime',
        ];
    }


    public function userType()
    {
        return $this->belongsTo(UserType::class, 'user_type', 'id');
    }

    // Get user's roles
    public function roles()
    {
        return $this->belongsToMany(
            Role::class,
            'user_roles',
            'user_id',
            'role_id'
        )->withPivot('created_at');
    }

    public function hasRoleId(int $roleId): bool
    {
        if ($this->relationLoaded('roles')) {
            return $this->roles->contains('role_id', $roleId);
        }

        return $this->roles()->where('role.role_id', $roleId)->exists();
    }

    public function hasAnyRoleId(array $roleIds): bool
    {
        if ($this->relationLoaded('roles')) {
            return $this->roles->whereIn('role_id', $roleIds)->isNotEmpty();
        }

        return $this->roles()->whereIn('role.role_id', $roleIds)->exists();
    }

    /*
    |--------------------------------------------------------------------------
    | PERMISSIONS (Shape 2 — one row per user per granted action)
    |--------------------------------------------------------------------------
    |
    | Row exists in `permission` = granted. Row missing = denied.
    | Super Admin bypasses all checks.
    |
    */

    /**
     * All permission grants for this user.
     */
    public function permissions()
    {
        return $this->hasMany(Permission::class, 'user_id', 'user_id');
    }

    /**
     * Check a single write permission key, e.g. "employee-deduction.create".
     */
    public function hasPermission(string $name): bool
    {
        if ($this->hasRoleId(Role::SUPER_ADMIN)) {
            return true;
        }

        return $this->permissions()->where('name', $name)->exists();
    }

    /**
     * Flat map for the frontend:
     *   { "employee-deduction.create": true, "client-master.update": true, ... }
     *
     * Missing key on the frontend = denied.
     */
    public function permissionMap(): array
    {
        if ($this->hasRoleId(Role::SUPER_ADMIN)) {
            return $this->superAdminPermissionMap();
        }

        return $this->permissions()
            ->pluck('name')
            ->mapWithKeys(fn ($name) => [$name => true])
            ->all();
    }

    /**
     * Build the "all true" map for Super Admin from config/permissions.php.
     */
    protected function superAdminPermissionMap(): array
    {
        $map = [];

        foreach (config('permissions', []) as $group => $meta) {
            foreach (array_keys($meta['actions'] ?? []) as $action) {
                $map["{$group}.{$action}"] = true;
            }
        }

        return $map;
    }

    /**
     * Grant or revoke a single permission.
     */
    public function setPermission(string $name, bool $allowed): void
    {
        if ($allowed) {
            $this->permissions()->firstOrCreate(['name' => $name]);
        } else {
            $this->permissions()->where('name', $name)->delete();
        }
    }
}