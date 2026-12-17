<?php

namespace App\Services\Dashboard;

class HRDashboardService
{
    public function getData($user): array
    {
        return [
            'welcome' => [
                'user_name' => $user?->name ?? 'User',
                'greeting'  => 'Welcome',
                'message'   => 'HR dashboard — coming soon.',
                'date'      => now()->format('l, F j, Y'),
            ],
        ];
    }
}