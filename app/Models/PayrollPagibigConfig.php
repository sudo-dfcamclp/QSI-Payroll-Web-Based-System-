<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PayrollPagibigConfig extends Model
{
    protected $table = 'pagibig_config';

    protected $fillable = [
        'min_wage', 'max_wage', 'pagibig_ee', 'pagibig_er',
        'pagibig_total', 'pagibig_max', 'mfs',
        'effective_date', 'end_date', 'is_active', 'created_by',
    ];

    protected $casts = [
        'min_wage'       => 'decimal:2',
        'max_wage'       => 'decimal:2',
        'pagibig_ee'     => 'decimal:4',   // porsyento (0.0100 = 1%)
        'pagibig_er'     => 'decimal:4',   // porsyento (0.0200 = 2%)
        'pagibig_total'  => 'decimal:4',   // porsyento (0.0300 = 3%)
        'pagibig_max'    => 'decimal:2',
        'mfs'            => 'decimal:2',   // Maximum Fund Salary ceiling
        'effective_date' => 'date',
        'end_date'       => 'date',
        'is_active'      => 'boolean',
        'created_by'     => 'integer',
    ];
}