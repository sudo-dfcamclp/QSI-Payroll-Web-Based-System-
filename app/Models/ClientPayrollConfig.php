<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;

class ClientPayrollConfig extends Model
{
    use Auditable;

    protected $table = 'client_payroll_config';

    protected $primaryKey = 'config_id';

    protected $fillable = [
        'client_id',
        'payroll_frequency',
        'working_days_per_cutoff',
        'working_days_per_year',
        'working_days_per_month',
        'hours_per_day',
        'include_13th_month_pay',
        'add_13th_month_to_gross_pay',
        'agency_fee_basis',
        'agency_rate',
        'client_charge_per_day',
        'tardiness_rate',
        'late_charge_per_minute',

        // ===== Base OT / Premium rates =====
        'regular_overtime_rate',
        'rest_day_rate',
        'rest_day_overtime_rate',
        'special_holiday_rate',
        'legal_holiday_rate',
        'night_differential_rate',
        'special_holiday_overtime_rate',
        'special_holiday_rest_day_rate',
        'special_holiday_rest_day_overtime_rate',
        'legal_holiday_overtime_rate',
        'legal_holiday_rest_day_rate',
        'legal_holiday_rest_day_overtime_rate',

        // ===== NEW: OT without premium =====
        'ot_without_premium_rate',

        // ===== NEW: 8 Night Differential / Premium combos =====
        'nd_legal_holiday_rate',
        'nd_special_holiday_rate',
        'nd_rest_day_ot_rate',
        'nd_rest_day_rate',
        'nd_overtime_rate',
        'nd_special_rest_day_rate',
        'nd_legal_rest_day_rate',
        'nd_special_holiday_ot_rate',

        // ===== Statutory / Tax =====
        'withhold_tax',
        'use_fixed_rate_for_tax',
        'withhold_sss',
        'half_sss_monthly_basis',
        'sss_add_on',
        'sss_basis_basic_pay',
        'sss_deduction_schedule',
        'withhold_philhealth',
        'philhealth_add_on',
        'philhealth_deduction_schedule',
        'withhold_pagibig',
        'pagibig_deduction_schedule',
        'exclude_sss_pagibig_from_tax',

        // ===== Billing / Admin =====
        'admin_fee',
        'vat',
        'vat_reference',
        'billing_schedule',
        'billing_template',
        'meal_on_bill',
        'vale_on_bill',
        'severance_pay',
        'cutoff_period',
        'pickup_dtr',
        'salary_release',

        // ===== Legacy ECOLA =====
        'ecola_allowance_payment',
        'ecola_taxable',
        'ecola_on_rest_days',
        'ecola_on_holidays',
    ];

    protected $casts = [
        'client_id' => 'integer',
        'working_days_per_cutoff' => 'decimal:2',
        'working_days_per_year' => 'decimal:2',
        'working_days_per_month' => 'decimal:2',
        'hours_per_day' => 'decimal:2',
        'include_13th_month_pay' => 'boolean',
        'add_13th_month_to_gross_pay' => 'boolean',
        'agency_rate' => 'decimal:4',
        'client_charge_per_day' => 'decimal:2',
        'tardiness_rate' => 'decimal:4',
        'late_charge_per_minute' => 'decimal:2',

        // ===== Base OT / Premium =====
        'regular_overtime_rate' => 'decimal:4',
        'rest_day_rate' => 'decimal:4',
        'rest_day_overtime_rate' => 'decimal:4',
        'special_holiday_rate' => 'decimal:4',
        'legal_holiday_rate' => 'decimal:4',
        'night_differential_rate' => 'decimal:4',
        'special_holiday_overtime_rate' => 'decimal:4',
        'special_holiday_rest_day_rate' => 'decimal:4',
        'special_holiday_rest_day_overtime_rate' => 'decimal:4',
        'legal_holiday_overtime_rate' => 'decimal:4',
        'legal_holiday_rest_day_rate' => 'decimal:4',
        'legal_holiday_rest_day_overtime_rate' => 'decimal:4',

        // ===== NEW: OT without premium =====
        'ot_without_premium_rate' => 'decimal:2',

        // ===== NEW: 8 ND combos =====
        'nd_legal_holiday_rate' => 'decimal:4',
        'nd_special_holiday_rate' => 'decimal:4',
        'nd_rest_day_ot_rate' => 'decimal:4',
        'nd_rest_day_rate' => 'decimal:4',
        'nd_overtime_rate' => 'decimal:4',
        'nd_special_rest_day_rate' => 'decimal:4',
        'nd_legal_rest_day_rate' => 'decimal:4',
        'nd_special_holiday_ot_rate' => 'decimal:4',

        // ===== Statutory / Tax =====
        'withhold_tax' => 'boolean',
        'use_fixed_rate_for_tax' => 'boolean',
        'withhold_sss' => 'boolean',
        'half_sss_monthly_basis' => 'boolean',
        'sss_add_on' => 'decimal:2',
        'sss_basis_basic_pay' => 'boolean',
        'withhold_philhealth' => 'boolean',
        'philhealth_add_on' => 'decimal:2',
        'withhold_pagibig' => 'boolean',
        'exclude_sss_pagibig_from_tax' => 'boolean',

        // ===== Billing / Admin =====
        'admin_fee' => 'decimal:2',
        'vat' => 'decimal:4',
        'meal_on_bill' => 'boolean',
        'vale_on_bill' => 'boolean',
        'severance_pay' => 'boolean',

        // ===== Legacy ECOLA =====
        'ecola_allowance_payment' => 'decimal:2',
        'ecola_taxable' => 'boolean',
        'ecola_on_rest_days' => 'boolean',
        'ecola_on_holidays' => 'boolean',
    ];

    public function client()
    {
        return $this->belongsTo(ClientMaster::class, 'client_id', 'client_id');
    }

    protected static function auditDescription(string $action, $model): string
    {
        $clientName = $model->client?->client_name ?? "Client #{$model->client_id}";
        $days = $model->working_days_per_month ?? 'N/A';
        $hours = $model->hours_per_day ?? 'N/A';

        return match ($action) {
            'created' => "Payroll config for '{$clientName}' was created ({$days} days/month, {$hours} hrs/day)",
            'updated' => "Payroll config for '{$clientName}' was updated ({$days} days/month, {$hours} hrs/day)",
            'deleted' => "Payroll config for '{$clientName}' was deleted",
            default   => "Payroll config for '{$clientName}' — {$action}",
        };
    }
}