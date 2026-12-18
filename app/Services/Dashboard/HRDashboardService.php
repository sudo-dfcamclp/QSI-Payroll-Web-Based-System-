<?php

namespace App\Services\Dashboard;

class HRDashboardService
{
    public function getData($user, array $welcome = []): array
    {
        return [
            'welcome' => $welcome,
        ];
    }
}