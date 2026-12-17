<?php

namespace App\Services\Dashboard;

class PayrollDashboardService
{
    public function getData($user): array
    {
        return [
            'welcome' => [
                'user_name' => $user?->name ?? 'User',
                'greeting'  => 'Welcome',
                'message'   => 'Payroll dashboard — coming soon.',
                'date'      => now()->format('l, F j, Y'),
            ],
        ];
    }
}