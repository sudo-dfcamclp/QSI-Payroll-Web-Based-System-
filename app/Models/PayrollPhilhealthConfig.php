<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PayrollPhilhealthConfig extends Model
{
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
}