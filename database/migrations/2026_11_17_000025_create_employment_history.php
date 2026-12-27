<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employment_history', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('emp_id');
            $table->unsignedBigInteger('client_id');
            $table->string('client_name');
            $table->string('position')->nullable()->after('client_name');
            $table->date('start_contract')->nullable();
            $table->date('end_contract')->nullable();
            $table->timestamps();

            $table->index('emp_id');
            $table->index('client_id');

            $table->foreign('emp_id')
                ->references('emp_id')
                ->on('employee_master')
                ->onDelete('cascade')
                ->onUpdate('cascade');

            $table->foreign('client_id')
                ->references('client_id')
                ->on('client_master')
                ->onDelete('restrict')
                ->onUpdate('cascade');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employment_history');
    }
};