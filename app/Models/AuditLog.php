<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AuditLog extends Model
{
    protected $table = 'audit_logs';

    protected $fillable = [
        'user_id',
        'user_name',
        'action',
        'model',
        'model_id',
        'description',
        'old_values',
        'new_values',
        'ip_address',
        'user_agent',
    ];

    protected $casts = [
        'old_values' => 'array',
        'new_values' => 'array',
    ];

    /**
     * ✅ Static helper — record an audit entry
     */
    public static function record(
        string $action,
        ?string $model = null,
        ?int $modelId = null,
        ?string $description = null,
        ?array $oldValues = null,
        ?array $newValues = null
    ): self {
        $user = auth()->user();

        return static::create([
            'user_id'     => $user?->user_id,
            'user_name'   => $user?->username
                ?? $user?->email
                ?? 'system',
            'action'      => $action,
            'model'       => $model,
            'model_id'    => $modelId,
            'description' => $description,
            'old_values'  => $oldValues,
            'new_values'  => $newValues,
            'ip_address'  => request()->ip(),
            'user_agent'  => request()->userAgent(),
        ]);
    }

    // =========================================================
    // Scopes
    // =========================================================

    public function scopeRecent($query, int $limit = 10)
    {
        return $query->latest()->limit($limit);
    }

    public function scopeErrors($query)
    {
        return $query->where('action', 'error');
    }

    public function scopeForModel($query, string $model, ?int $modelId = null)
    {
        $query->where('model', $model);

        if ($modelId !== null) {
            $query->where('model_id', $modelId);
        }

        return $query;
    }
}