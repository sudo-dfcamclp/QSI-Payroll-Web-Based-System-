<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class DeductionTypes extends Model
{
    use HasFactory;
    use Auditable;
    use SoftDeletes;

    protected $table = 'deduction_types';

    protected $fillable = [
        'title',
        'description',
        'is_mandatory_loan',
        'status',
        'entry_by',
    ];

    protected $casts = [
        'status' => 'boolean',
        'is_mandatory_loan' => 'boolean',
    ];

    public function entryBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'entry_by', 'user_id');
    }

    public function employeeDeductions(): HasMany
    {
        return $this->hasMany(EmployeeDeductions::class, 'deduction_type_id', 'id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(EmployeeDeductionPayment::class, 'deduction_type_id', 'id');
    }

    /**
     * ✅ Custom audit description
     */
    protected static function auditDescription(string $action, $model): string
    {
        $title = $model->title ?? "Deduction #{$model->getKey()}";
        $status = $model->status ? 'active' : 'inactive';

        return match ($action) {
            'created' => "Deduction type '{$title}' was created ({$status})",
            'updated' => "Deduction type '{$title}' was updated ({$status})",
            'deleted' => "Deduction type '{$title}' was deleted",
            default   => "Deduction type '{$title}' — {$action}",
        };
    }
}