<?php

namespace App\Services\Dashboard;

use App\Models\ClientMaster;
use App\Models\EmployeeMaster;
use Throwable;

class PayrollDashboardService
{
    public function getData($user, array $welcome = []): array
    {
        return [
            'welcome'         => $welcome,
            'total_employees' => EmployeeMaster::where('status', 'active')->count(),
            'total_clients'   => ClientMaster::where('status', 'active')->count(),
            'recent_hires'    => $this->recentHires(5),
            'audit_logs'      => [],
        ];
    }

    private function recentHires(int $limit = 5): array
    {
        try {
            return EmployeeMaster::with('client:client_id,client_name')
                ->where('status', 'active')
                ->orderByDesc('date_hired')
                ->limit($limit)
                ->get()
                ->map(fn($emp) => [
                    'emp_id'       => $emp->emp_id,
                    'employee_num' => $emp->employee_num,
                    'full_name'    => trim($emp->first_name . ' ' . $emp->last_name),
                    'client_name'  => $emp->client?->client_name,
                    'date_hired'   => $emp->date_hired,
                ])
                ->toArray();
        } catch (Throwable $e) {
            return [];
        }
    }
}