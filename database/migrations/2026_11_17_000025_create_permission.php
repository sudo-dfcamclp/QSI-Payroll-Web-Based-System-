<?php
// database/migrations/2026_12_13_000000_create_permission_table.php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('permission', function (Blueprint $table) {
            $table->id();                                  // bigint unsigned AI
            $table->unsignedBigInteger('user_id');         // matches users.user_id
            $table->string('name');                        // varchar(255)

            $table->timestamps();                          // created_at, updated_at

            $table->foreign('user_id')
                  ->references('user_id')
                  ->on('users')
                  ->cascadeOnDelete()
                  ->cascadeOnUpdate();

            $table->unique(['user_id', 'name']);
            $table->index('name');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('permission');
    }
};