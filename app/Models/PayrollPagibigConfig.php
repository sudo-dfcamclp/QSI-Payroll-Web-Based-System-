<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;

class PayrollPagibigConfig extends Model
{
    use Auditable;

    protected $table = 'pagibig_config';

    protected $fillable = [
        'min_wage', 'max_wage', 'pagibig_ee', 'pagibig_er',
        'pagibig_total', 'pagibig_max', 'mfs',
        'effective_date', 'end_date', 'is_active', 'created_by',
    ];

    protected $casts = [
        'min_wage'       => 'decimal:2',
        'max_wage'       => 'decimal:2',
        'pagibig_ee'     => 'decimal:4',
        'pagibig_er'     => 'decimal:4',
        'pagibig_total'  => 'decimal:4',
        'pagibig_max'    => 'decimal:2',
        'mfs'            => 'decimal:2',
        'effective_date' => 'date',
        'end_date'       => 'date',
        'is_active'      => 'boolean',
        'created_by'     => 'integer',
    ];

    protected static function auditDescription(string $action, $model): string
    {
        $range = ($model->min_wage ?? '?') . '–' . ($model->max_wage ?? '∞');
        $ee = $model->pagibig_ee ?? 'N/A';
        $status = $model->is_active ? 'active' : 'inactive';

        return match ($action) {
            'created' => "Pag-IBIG contribution table ({$range}, EE: {$ee}%) was created ({$status})",
            'updated' => "Pag-IBIG contribution table ({$range}, EE: {$ee}%) was updated ({$status})",
            'deleted' => "Pag-IBIG contribution table ({$range}) was deleted",
            default   => "Pag-IBIG contribution table ({$range}) — {$action}",
        };
    }
}