<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PayrollPeriod extends Model
{
    use Auditable;

    public const STATUS_OPEN = 0;
    public const STATUS_CLOSED = 1;

    protected $table = 'payroll_period';

    protected $primaryKey = 'period_id';

    protected $fillable = [
        'client_id',
        'legacy_client_id',
        'month_no',
        'start_date',
        'end_date',
        'cutoff_no',
        'status',
        'archived_at',
    ];

    protected $casts = [
        'month_no' => 'integer',
        'start_date' => 'date',
        'end_date' => 'date',
        'cutoff_no' => 'integer',
        'status' => 'integer',
        'archived_at' => 'datetime',
    ];

    public function isClosed(): bool
    {
        return (int) $this->status === self::STATUS_CLOSED;
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }

    public function scopeActive($query)
    {
        return $query->whereNull('archived_at');
    }

    public function scopeArchived($query)
    {
        return $query->whereNotNull('archived_at');
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(
            ClientMaster::class,
            'client_id',
            'client_id'
        );
    }

    public function employeePayrolls(): HasMany
    {
        return $this->hasMany(
            EmployeePayroll::class,
            'period_id',
            'period_id'
        );
    }

    /**
     * ✅ Custom audit description
     */
    protected static function auditDescription(string $action, $model): string
    {
        $clientName = $model->client?->client_name ?? "Client #{$model->client_id}";
        $start = $model->start_date?->format('M d') ?? '';
        $end = $model->end_date?->format('M d, Y') ?? '';
        $cutoff = $model->cutoff_no ?? '?';
        $status = (int) $model->status === self::STATUS_CLOSED ? 'closed' : 'open';
        $archived = $model->archived_at ? ', archived' : '';

        return match ($action) {
            'created' => "Payroll period for '{$clientName}' ({$start}–{$end}, cutoff #{$cutoff}) was created",
            'updated' => "Payroll period for '{$clientName}' ({$start}–{$end}, cutoff #{$cutoff}) was updated ({$status}{$archived})",
            'deleted' => "Payroll period for '{$clientName}' ({$start}–{$end}) was deleted",
            default   => "Payroll period for '{$clientName}' — {$action}",
        };
    }
}