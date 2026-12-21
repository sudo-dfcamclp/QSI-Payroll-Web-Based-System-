<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmployeeDeductionPayment extends Model
{
    use HasFactory;
    use Auditable;

    protected $table = 'employee_deduction_payments';

    protected $fillable = [
        'emp_id',
        'deduction_type_id',
        'amount',
        'start_date',
        'end_date',
        'entry_by',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'start_date' => 'date',
        'end_date' => 'date',
    ];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(EmployeeMaster::class, 'emp_id', 'emp_id');
    }

    public function deductionType(): BelongsTo
    {
        // withTrashed: nananatili ang title kahit na-soft delete na ang type
        return $this->belongsTo(DeductionTypes::class, 'deduction_type_id', 'id')->withTrashed();
    }

    public function entryBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'entry_by', 'user_id');
    }

    protected static function auditDescription(string $action, $model): string
    {
        $employeeName = $model->employee
            ? trim(($model->employee->first_name ?? '') . ' ' . ($model->employee->last_name ?? ''))
            : "Employee #{$model->emp_id}";

        $type = $model->deductionType?->title ?? "Deduction #{$model->deduction_type_id}";
        $amount = $model->amount ?? 'N/A';

        return match ($action) {
            'created' => "Deduction payment '{$type}' for '{$employeeName}' (₱{$amount}) was created",
            'updated' => "Deduction payment '{$type}' for '{$employeeName}' (₱{$amount}) was updated",
            'deleted' => "Deduction payment '{$type}' for '{$employeeName}' was deleted",
            default   => "Deduction payment '{$type}' for '{$employeeName}' — {$action}",
        };
    }
}