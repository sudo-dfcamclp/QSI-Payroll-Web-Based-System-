<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;

class PayrollSSSConfig extends Model
{
    use Auditable;

    protected $table = 'sss_config';

    protected $fillable = [
        'min_wage', 'max_wage', 'credit', 'ec_share', 'er_share', 'ee_share',
        'med_er', 'er_total', 'med_ee', 'ee_total', 'grand_total', 'bracket',
        'effective_date', 'end_date', 'is_active', 'created_by',
    ];

    protected $casts = [
        'min_wage'       => 'decimal:2',
        'max_wage'       => 'decimal:2',
        'credit'         => 'decimal:2',
        'ec_share'       => 'decimal:2',
        'er_share'       => 'decimal:2',
        'ee_share'       => 'decimal:2',
        'med_er'         => 'decimal:2',
        'er_total'       => 'decimal:2',
        'med_ee'         => 'decimal:2',
        'ee_total'       => 'decimal:2',
        'grand_total'    => 'decimal:2',
        'effective_date' => 'date',
        'end_date'       => 'date',
        'is_active'      => 'boolean',
        'created_by'     => 'integer',
    ];

    protected static function auditDescription(string $action, $model): string
    {
        $range = ($model->min_wage ?? '?') . '–' . ($model->max_wage ?? '∞');
        $ee = $model->ee_share ?? 'N/A';
        $status = $model->is_active ? 'active' : 'inactive';

        return match ($action) {
            'created' => "SSS contribution table ({$range}, EE: ₱{$ee}) was created ({$status})",
            'updated' => "SSS contribution table ({$range}, EE: ₱{$ee}) was updated ({$status})",
            'deleted' => "SSS contribution table ({$range}) was deleted",
            default   => "SSS contribution table ({$range}) — {$action}",
        };
    }
}