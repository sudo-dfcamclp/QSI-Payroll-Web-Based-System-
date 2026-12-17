<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;

class PayrollTaxConfig extends Model
{
    use Auditable;

    protected $table = 'tax_config';

    protected $fillable = [
        'pay_frequency',
        'tax_code',
        'range_from',
        'range_to',
        'fixed_tax',
        'rate',
        'effective_date',
        'end_date',
        'is_active',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'range_from' => 'decimal:2',
        'range_to' => 'decimal:2',
        'fixed_tax' => 'decimal:2',
        'rate' => 'decimal:4',
        'effective_date' => 'date:Y-m-d',
        'end_date' => 'date:Y-m-d',
        'is_active' => 'boolean',
    ];

    protected static function auditDescription(string $action, $model): string
    {
        $freq = $model->pay_frequency ?? 'N/A';
        $range = ($model->range_from ?? '?') . '–' . ($model->range_to ?? '∞');
        $rate = $model->rate ?? 'N/A';
        $status = $model->is_active ? 'active' : 'inactive';

        return match ($action) {
            'created' => "Tax bracket ({$freq}, {$range}, rate: {$rate}%) was created ({$status})",
            'updated' => "Tax bracket ({$freq}, {$range}, rate: {$rate}%) was updated ({$status})",
            'deleted' => "Tax bracket ({$freq}, {$range}) was deleted",
            default   => "Tax bracket ({$freq}, {$range}) — {$action}",
        };
    }
}