<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmployeePayrollDeduction extends Model
{
    protected $table = 'employee_payroll_deductions';

    protected $fillable = [
        'employee_payroll_id',
        'employee_deduction_id',
        'deduction_type_id',
        'amount',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
    ];

    public function payroll(): BelongsTo
    {
        return $this->belongsTo(EmployeePayroll::class, 'employee_payroll_id', 'payroll_id');
    }

    public function employeeDeduction(): BelongsTo
    {
        return $this->belongsTo(EmployeeDeductions::class, 'employee_deduction_id', 'id');
    }

    public function deductionType(): BelongsTo
    {
        return $this->belongsTo(DeductionTypes::class, 'deduction_type_id', 'id')->withTrashed();
    }
}