<?php

namespace App\Services\Dashboard;

class AdminDashboardService
{
    public function getData($user): array
    {
        return [
            'welcome' => [
                'user_name' => $user?->name ?? 'User',
                'greeting'  => 'Welcome',
                'message'   => 'Admin dashboard — coming soon.',
                'date'      => now()->format('l, F j, Y'),
            ],
        ];
    }
}