<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employee_payroll_deductions', function (Blueprint $table) {
            $table->id();

            // FK sa employee_payroll (isang cutoff row)
            $table->unsignedBigInteger('employee_payroll_id');

            // FK sa employee_deductions (ang schedule na binayaran)
            $table->unsignedBigInteger('employee_deduction_id');

            // Denormalized para mabilis ang report (iwas join)
            $table->unsignedBigInteger('deduction_type_id');

            // ACTUAL amount na na-deduct sa cutoff na ito
            $table->decimal('amount', 12, 2);

            $table->timestamps();

            $table->index('employee_payroll_id');
            $table->index('deduction_type_id');

            // Isang cutoff + isang schedule = isang payment lang
            $table->unique(
                ['employee_payroll_id', 'employee_deduction_id'],
                'uniq_payroll_ded'
            );

            // Optional pero recommended: FK constraints
            $table->foreign('employee_payroll_id')
                ->references('payroll_id')
                ->on('employee_payroll')
                ->onDelete('cascade');

            $table->foreign('employee_deduction_id')
                ->references('id')
                ->on('employee_deductions')
                ->onDelete('cascade');

            $table->foreign('deduction_type_id')
                ->references('id')
                ->on('deduction_types')
                ->onDelete('restrict');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employee_payroll_deductions');
    }
};