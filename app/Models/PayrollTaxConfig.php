<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PayrollTaxConfig extends Model
{
    protected $table = 'tax_config';

    protected $fillable = [
        'pay_frequency',   // semi_monthly | monthly | weekly | daily
        'tax_code',        // legacy, nullable (hindi na ginagamit ng bagong table)
        'range_from',      // simula ng bracket
        'range_to',        // NULL = pinakamataas na bracket
        'fixed_tax',       // "additional"
        'rate',            // 0.1500 = 15%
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
        // Y-m-d para walang timezone shift sa JSON (UI date inputs)
        'effective_date' => 'date:Y-m-d',
        'end_date' => 'date:Y-m-d',
        'is_active' => 'boolean',
    ];
}