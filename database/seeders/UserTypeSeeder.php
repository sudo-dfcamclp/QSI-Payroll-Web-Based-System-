<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class UserTypeSeeder extends Seeder
{
    public function run(): void
    {
        $types = [
            ['id' => 1, 'name' => 'Admin'],
            ['id' => 2, 'name' => 'Super Admin'],
            ['id' => 3, 'name' => 'Payroll Staff'],
            ['id' => 4, 'name' => 'HR Staff'],
            ['id' => 5, 'name' => 'Viewer'],
        ];

        foreach ($types as $type) {
            DB::table('user_types')->updateOrInsert(
                ['id' => $type['id']],
                ['name' => $type['name'], 'updated_at' => now(), 'created_at' => now()]
            );
        }
    }
}