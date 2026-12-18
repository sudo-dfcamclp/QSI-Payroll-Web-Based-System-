<?php

namespace App\Services\Dashboard;

class AdminDashboardService
{
    public function getData($user, array $welcome = []): array
    {
        return [
            'welcome' => $welcome,
        ];
    }
}