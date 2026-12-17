<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EmployeePayroll extends Model
{
    use Auditable;

    protected $table = 'employee_payroll';

    protected $primaryKey = 'payroll_id';

    protected $fillable = [
        'period_id',
        'client_id',
        'emp_id',
        'legacy_client_id',
        'employee_num',
        'control_no',

        // ============================================================
        // SNAPSHOT — captured at payroll save time
        // ============================================================
        'daily_rate_snapshot',
        'hourly_rate_snapshot',
        'monthly_rate_snapshot',
        'employee_name_snapshot',
        'tax_status_snapshot',
        'sss_no_snapshot',
        'philhealth_no_snapshot',
        'pagibig_no_snapshot',
        'tin_no_snapshot',
        'account_no_snapshot',

        'days_present',
        'basic_pay',
        'ot_hrs',
        'ot_pay',
        'excess_ot_hrs',
        'excess_ot_pay',
        'night_diff_ot',
        'night_diff_pay',
        'rest_day_ot_hrs',
        'rest_day_ot_pay',
        'sunday_ot',
        'sunday_ot_pay',
        'sp_hol_days',
        'sp_hol_pay',
        'sp_hol_ot_hrs',
        'sp_hol_ot_pay',
        'excess_sp_hol_ot_hrs',
        'excess_sp_hol_ot_pay',
        'leg_hol_days',
        'leg_hol_pay',
        'leg_hol_ot_hrs',
        'leg_hol_ot_pay',
        'excess_leg_hol_ot_hrs',
        'excess_leg_hol_ot_pay',
        'excess_sun_leg_ot_hrs',
        'excess_sun_leg_ot_pay',

        // ============================================================
        // Night differential / premium combinations (hours + pay)
        // ============================================================
        'leg_hol_nd_hrs',
        'leg_hol_nd_pay',
        'sp_hol_nd_hrs',
        'sp_hol_nd_pay',
        'rest_day_nd_ot_hrs',
        'rest_day_nd_ot_pay',
        'rest_day_nd_hrs',
        'rest_day_nd_pay',
        'nd_ot_hrs',
        'nd_ot_pay',
        'sp_hol_rest_day_nd_hrs',
        'sp_hol_rest_day_nd_pay',
        'leg_hol_rest_day_nd_hrs',
        'leg_hol_rest_day_nd_pay',
        'sp_hol_nd_ot_hrs',
        'sp_hol_nd_ot_pay',

        'ot_no_prem_hrs',
        'ot_no_prem_pay',
        'vl_days',
        'vl_pay',
        'sl_days',
        'sl_pay',

        'sil_pay',
        'commission_pay',

        'salary_adj',
        'incentive_pay',
        'incentive_remarks',
        'ecola_pay',
        'm13_rate',
        'm13_pay',
        'allowance',
        'load_allow',
        'meal_allow',
        'transpo_allow',
        'gross_pay',
        'days_absent',
        'absent_ded',
        'tardy_hrs',
        'tardy_ded',
        'over_under_pay',
        'vale_iou',
        'sss_ee',
        'sss_er',
        'ecc_er',
        'philhealth_ee',
        'philhealth_er',
        'pagibig_ee',
        'pagibig_er',
        'wtax',
        'total_ded',
        'net_pay',
        'deduct_sss',
        'deduct_pagibig',
        'deduct_philhealth',
        'deduct_meal',
        'deduct_vale',
        'deduct_tax',
        'excess_sun_sp_hrs',
        'excess_sun_sp_pay',
        'pay_flag_1',
        'pay_flag_2',
        'pay_text_1',
        'pay_text_2',
        'payroll_status',
        'entry_by',
        'entry_date',
    ];

    protected $casts = [
        'days_present' => 'decimal:2',
        'ot_hrs' => 'decimal:2',
        'excess_ot_hrs' => 'decimal:2',
        'night_diff_ot' => 'decimal:2',
        'rest_day_ot_hrs' => 'decimal:2',
        'sunday_ot' => 'decimal:2',
        'sp_hol_days' => 'decimal:2',
        'sp_hol_ot_hrs' => 'decimal:2',
        'excess_sp_hol_ot_hrs' => 'decimal:2',
        'leg_hol_days' => 'decimal:2',
        'leg_hol_ot_hrs' => 'decimal:2',
        'excess_leg_hol_ot_hrs' => 'decimal:2',
        'excess_sun_leg_ot_hrs' => 'decimal:2',
        'ot_no_prem_hrs' => 'decimal:2',
        'vl_days' => 'decimal:2',
        'sl_days' => 'decimal:2',
        'days_absent' => 'decimal:2',
        'tardy_hrs' => 'decimal:2',
        'excess_sun_sp_hrs' => 'decimal:2',

        // Night differential / premium combinations (hours)
        'leg_hol_nd_hrs' => 'decimal:2',
        'sp_hol_nd_hrs' => 'decimal:2',
        'rest_day_nd_ot_hrs' => 'decimal:2',
        'rest_day_nd_hrs' => 'decimal:2',
        'nd_ot_hrs' => 'decimal:2',
        'sp_hol_rest_day_nd_hrs' => 'decimal:2',
        'leg_hol_rest_day_nd_hrs' => 'decimal:2',
        'sp_hol_nd_ot_hrs' => 'decimal:2',

        'basic_pay' => 'decimal:2',
        'ot_pay' => 'decimal:2',
        'excess_ot_pay' => 'decimal:2',
        'night_diff_pay' => 'decimal:2',
        'rest_day_ot_pay' => 'decimal:2',
        'sunday_ot_pay' => 'decimal:2',
        'sp_hol_pay' => 'decimal:2',
        'sp_hol_ot_pay' => 'decimal:2',
        'excess_sp_hol_ot_pay' => 'decimal:2',
        'leg_hol_pay' => 'decimal:2',
        'leg_hol_ot_pay' => 'decimal:2',
        'excess_leg_hol_ot_pay' => 'decimal:2',
        'excess_sun_leg_ot_pay' => 'decimal:2',
        'excess_sun_sp_pay' => 'decimal:2',

        // Night differential / premium combinations (pay)
        'leg_hol_nd_pay' => 'decimal:2',
        'sp_hol_nd_pay' => 'decimal:2',
        'rest_day_nd_ot_pay' => 'decimal:2',
        'rest_day_nd_pay' => 'decimal:2',
        'nd_ot_pay' => 'decimal:2',
        'sp_hol_rest_day_nd_pay' => 'decimal:2',
        'leg_hol_rest_day_nd_pay' => 'decimal:2',
        'sp_hol_nd_ot_pay' => 'decimal:2',

        'ot_no_prem_pay' => 'decimal:2',
        'vl_pay' => 'decimal:2',
        'sl_pay' => 'decimal:2',
        'sil_pay' => 'decimal:2',
        'commission_pay' => 'decimal:2',

        'salary_adj' => 'decimal:2',
        'incentive_pay' => 'decimal:2',
        'ecola_pay' => 'decimal:2',
        'm13_rate' => 'decimal:2',
        'm13_pay' => 'decimal:2',
        'allowance' => 'decimal:2',
        'load_allow' => 'decimal:2',
        'meal_allow' => 'decimal:2',
        'transpo_allow' => 'decimal:2',
        'gross_pay' => 'decimal:2',

        'absent_ded' => 'decimal:2',
        'tardy_ded' => 'decimal:2',
        'over_under_pay' => 'decimal:2',
        'vale_iou' => 'decimal:2',
        'sss_ee' => 'decimal:2',
        'sss_er' => 'decimal:2',
        'ecc_er' => 'decimal:2',
        'philhealth_ee' => 'decimal:2',
        'philhealth_er' => 'decimal:2',
        'pagibig_ee' => 'decimal:2',
        'pagibig_er' => 'decimal:2',
        'wtax' => 'decimal:2',
        'total_ded' => 'decimal:2',
        'net_pay' => 'decimal:2',

        'daily_rate_snapshot' => 'decimal:2',
        'hourly_rate_snapshot' => 'decimal:2',
        'monthly_rate_snapshot' => 'decimal:2',

        'deduct_sss' => 'boolean',
        'deduct_pagibig' => 'boolean',
        'deduct_philhealth' => 'boolean',
        'deduct_meal' => 'boolean',
        'deduct_vale' => 'boolean',
        'deduct_tax' => 'boolean',

        'pay_flag_1' => 'boolean',
        'pay_flag_2' => 'boolean',

        'payroll_status' => 'string',
        'entry_date' => 'datetime',
    ];

    public function isPending(): bool
    {
        return $this->payroll_status === 'pending';
    }

    public function isDone(): bool
    {
        return $this->payroll_status === 'done';
    }

    public function isLegacy(): bool
    {
        return $this->payroll_status === null;
    }

    public function scopePending($query)
    {
        return $query->where('payroll_status', 'pending');
    }

    public function scopeDone($query)
    {
        return $query->where('payroll_status', 'done');
    }

    public function scopeLegacy($query)
    {
        return $query->whereNull('payroll_status');
    }

    public function period(): BelongsTo
    {
        return $this->belongsTo(
            PayrollPeriod::class,
            'period_id',
            'period_id'
        );
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(
            ClientMaster::class,
            'client_id',
            'client_id'
        );
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(
            EmployeeMaster::class,
            'emp_id',
            'emp_id'
        );
    }

    public function deductionSnapshots(): HasMany
    {
        return $this->hasMany(
            EmployeePayrollDeduction::class,
            'employee_payroll_id',
            'payroll_id'
        );
    }

    /**
     * ✅ Custom audit description
     */
    protected static function auditDescription(string $action, $model): string
    {
        $name = $model->employee_name_snapshot ?? "Employee #{$model->emp_id}";
        $netPay = $model->net_pay ?? 'N/A';
        $status = $model->payroll_status ?? 'pending';
        $period = $model->period?->start_date?->format('M d') ?? '';
        $periodEnd = $model->period?->end_date?->format('M d, Y') ?? '';

        return match ($action) {
            'created' => "Payroll for '{$name}' created (Net: ₱{$netPay}, {$status}, {$period}–{$periodEnd})",
            'updated' => "Payroll for '{$name}' updated (Net: ₱{$netPay}, {$status})",
            'deleted' => "Payroll for '{$name}' deleted (Net: ₱{$netPay})",
            default   => "Payroll for '{$name}' — {$action}",
        };
    }
}