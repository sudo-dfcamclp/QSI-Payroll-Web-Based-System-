<?php

namespace App\Traits;

use App\Models\AuditLog;

trait Auditable
{
    /**
     * ✅ Auto-record audit trail on created / updated / deleted
     */
    public static function bootAuditable(): void
    {
        static::created(function ($model) {
            AuditLog::record(
                action: 'created',
                model: class_basename($model),
                modelId: $model->getKey(),
                description: static::auditDescription('created', $model),
                newValues: $model->getAttributes(),
            );
        });

        static::updated(function ($model) {
            $changes = $model->getChanges();

            // Skip kung walang changes (e.g., save() na walang binago)
            if (empty($changes)) return;

            $oldValues = [];
            foreach (array_keys($changes) as $key) {
                $oldValues[$key] = $model->getOriginal($key);
            }

            AuditLog::record(
                action: 'updated',
                model: class_basename($model),
                modelId: $model->getKey(),
                description: static::auditDescription('updated', $model),
                oldValues: $oldValues,
                newValues: $changes,
            );
        });

        static::deleted(function ($model) {
            AuditLog::record(
                action: 'deleted',
                model: class_basename($model),
                modelId: $model->getKey(),
                description: static::auditDescription('deleted', $model),
                oldValues: $model->getAttributes(),
            );
        });
    }

    /**
     * ✅ Override this method sa model para custom description
     */
    protected static function auditDescription(string $action, $model): string
    {
        $name = $model->name
            ?? $model->client_name
            ?? $model->employee_num
            ?? "Record #{$model->getKey()}";

        $modelName = class_basename($model);

        return match ($action) {
            'created' => "{$modelName} '{$name}' was created",
            'updated' => "{$modelName} '{$name}' was updated",
            'deleted' => "{$modelName} '{$name}' was deleted",
            default   => "{$modelName} '{$name}' — {$action}",
        };
    }
}