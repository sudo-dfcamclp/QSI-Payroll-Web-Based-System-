<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EmployeeDeductions extends Model
{
    use HasFactory;
    use Auditable;

    protected $table = 'employee_deductions';

    protected $fillable = [
        'emp_id',
        'client_id',
        'deduction_type_id',
        'payment',
        'loan_amort',
        'repayment_frequency',
        'total_amount',
        'balance',
        'start_date',
        'end_date',
        'status',
        'entry_by',
    ];

    protected $casts = [
        'payment' => 'decimal:2',
        'loan_amort' => 'decimal:2',
        'repayment_frequency' => 'integer',
        'total_amount' => 'decimal:2',
        'balance' => 'decimal:2',
        'status' => 'integer',
        'start_date' => 'date',
        'end_date' => 'date',
    ];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(EmployeeMaster::class, 'emp_id', 'emp_id');
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(ClientMaster::class, 'client_id', 'client_id');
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

    public function payments(): HasMany
    {
        return $this->hasMany(EmployeeDeductionPayment::class, 'emp_id', 'emp_id')
            ->where('deduction_type_id', $this->deduction_type_id);
    }

    /**
     * ✅ Custom audit description
     */
    protected static function auditDescription(string $action, $model): string
    {
        $employeeName = $model->employee
            ? trim(($model->employee->first_name ?? '') . ' ' . ($model->employee->last_name ?? ''))
            : "Employee #{$model->emp_id}";

        $type = $model->deductionType?->title ?? "Deduction #{$model->deduction_type_id}";
        $amount = $model->total_amount ?? 'N/A';
        $balance = $model->balance ?? 'N/A';

        return match ($action) {
            'created' => "Deduction '{$type}' for '{$employeeName}' was created (₱{$amount}, balance: ₱{$balance})",
            'updated' => "Deduction '{$type}' for '{$employeeName}' was updated (₱{$amount}, balance: ₱{$balance})",
            'deleted' => "Deduction '{$type}' for '{$employeeName}' was deleted",
            default   => "Deduction '{$type}' for '{$employeeName}' — {$action}",
        };
    }
}