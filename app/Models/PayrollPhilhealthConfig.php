<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;

class PayrollPhilhealthConfig extends Model
{
    use Auditable;

    protected $table = 'philhealth_config';

    protected $fillable = [
        'effective_from', 'effective_to', 'deduction_frequency', 'premium_rate',
        'minimum_salary', 'maximum_salary', 'minimum_contribution',
        'maximum_contribution', 'employee_share_rate', 'created_by',
    ];

    protected $casts = [
        'effective_from'       => 'date',
        'effective_to'         => 'date',
        'deduction_frequency'  => 'string',
        'premium_rate'         => 'decimal:4',
        'minimum_salary'       => 'decimal:2',
        'maximum_salary'       => 'decimal:2',
        'minimum_contribution' => 'decimal:2',
        'maximum_contribution' => 'decimal:2',
        'employee_share_rate'  => 'decimal:4',
        'created_by'           => 'integer',
    ];

    protected static function auditDescription(string $action, $model): string
    {
        $from = $model->effective_from?->format('M d, Y') ?? '';
        $to = $model->effective_to?->format('M d, Y') ?? 'present';
        $rate = $model->premium_rate ?? 'N/A';

        return match ($action) {
            'created' => "PhilHealth contribution table ({$from}–{$to}, rate: {$rate}%) was created",
            'updated' => "PhilHealth contribution table ({$from}–{$to}, rate: {$rate}%) was updated",
            'deleted' => "PhilHealth contribution table ({$from}–{$to}) was deleted",
            default   => "PhilHealth contribution table — {$action}",
        };
    }
}