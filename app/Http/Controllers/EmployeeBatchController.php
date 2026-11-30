<?php

namespace App\Http\Controllers;

use App\Models\ClientMaster;
use App\Models\EmployeeMaster;
use App\Services\Payroll\EmployeeBatchExportService;
use Illuminate\Http\Request;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class EmployeeBatchController extends Controller
{
    /**
     * Only these employment statuses are eligible.
     */
    private function eligibleEmployeesQuery()
    {
        return EmployeeMaster::query()
            ->whereRaw(
                "UPPER(TRIM(COALESCE(employment_status, ''))) IN (?, ?, ?, ?, ?)",
                ['A', 'B', 'C', 'P', 'R']
            )
            ->whereHas('basicRates', function ($query) {
                $query->where('employee_basic_rate.employee_status', 1);
            });
    }

    /**
     * Get all clients.
     */
    public function getClients()
    {
        $clients = ClientMaster::query()
            ->select(['client_id', 'client_name'])
            ->orderBy('client_name')
            ->get();

        return response()->json([
            'success' => true,
            'clients' => $clients,
        ]);
    }

    /**
     * Step 1: eligible employees with server-side pagination.
     */
    public function getEmployees(Request $request)
    {
        $validated = $request->validate([
            'search'    => ['nullable', 'string', 'max:255'],
            'client_id' => ['nullable'],
            'page'      => ['nullable', 'integer', 'min:1'],
        ]);

        $perPage = 20;
        $page = (int) ($validated['page'] ?? 1);

        $search = trim($validated['search'] ?? '');
        $clientId = $validated['client_id'] ?? 'all';

        $query = $this->eligibleEmployeesQuery()
            ->with([
                'client:client_id,client_name',
                'basicRates' => function ($query) {
                    $query
                        ->where('employee_basic_rate.employee_status', 1)
                        ->orderByDesc('employee_basic_rate.effective_date');
                },
            ]);

        if ($clientId !== 'all' && $clientId !== null && $clientId !== '') {
            $query->where('client_id', $clientId);
        }

        if ($search !== '') {
            $tokens = preg_split('/\s+/', $search, -1, PREG_SPLIT_NO_EMPTY);

            foreach ($tokens as $token) {
                $query->where(function ($nameQuery) use ($token) {
                    $keyword = '%' . $token . '%';

                    $nameQuery
                        ->where('last_name', 'LIKE', $keyword)
                        ->orWhere('first_name', 'LIKE', $keyword)
                        ->orWhere('middle_name', 'LIKE', $keyword)
                        ->orWhere('suffix_name', 'LIKE', $keyword);
                });
            }
        }

        $employees = $query
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->orderBy('emp_id')
            ->paginate($perPage, ['*'], 'page', $page);

        return response()->json([
            'success' => true,
            'employees' => $employees->items(),
            'pagination' => [
                'current_page' => $employees->currentPage(),
                'last_page' => $employees->lastPage(),
                'per_page' => $employees->perPage(),
                'total' => $employees->total(),
                'has_more_pages' => $employees->hasMorePages(),
            ],
        ]);
    }

    /**
     * Step 2: selected employee details for the review grid.
     */
    public function getReviewEmployees(Request $request)
    {
        $validated = $request->validate([
            'ids' => ['required', 'array', 'max:50000'],
            'ids.*' => ['required', 'integer', 'distinct'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $selectedIds = $validated['ids'];
        $page = (int) ($validated['page'] ?? 1);
        $perPage = 20;

        $employees = $this->eligibleEmployeesQuery()
            ->whereIn('emp_id', $selectedIds)
            ->with([
                'client:client_id,client_name',
                'basicRates' => function ($query) {
                    $query
                        ->where('employee_basic_rate.employee_status', 1)
                        ->orderByDesc('employee_basic_rate.effective_date');
                },
            ])
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->orderBy('emp_id')
            ->paginate($perPage, ['*'], 'page', $page);

        $employeeItems = collect($employees->items())
            ->map(function ($employee) {
                $activeRate = $employee->basicRates->first();

                $employee->setAttribute(
                    'client_name',
                    $employee->client->client_name ?? null
                );

                $employee->setAttribute(
                    'active_basic_rate',
                    $activeRate ? $activeRate->toArray() : null
                );

                return $employee;
            });

        return response()->json([
            'success' => true,
            'employees' => $employeeItems->values(),
            'pagination' => [
                'current_page' => $employees->currentPage(),
                'last_page' => $employees->lastPage(),
                'per_page' => $employees->perPage(),
                'total' => $employees->total(),
                'has_more_pages' => $employees->hasMorePages(),
            ],
            'selected_count' => count($selectedIds),
        ]);
    }

    /**
     * Step 3: generate Excel from selected employees + selected columns.
     *
     * Returns a downloadable .xlsx file.
     */
    public function export(Request $request, EmployeeBatchExportService $service)
    {
        $validated = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:50000'],
            'ids.*' => ['required', 'integer', 'distinct'],
            'columns' => ['required', 'array', 'min:1'],
            'columns.*' => ['required', 'string'],
        ]);

        $employeeIds = $validated['ids'];
        $columns = $validated['columns'];

        $spreadsheet = $service->generateSpreadsheet($employeeIds, $columns);

        $filename = 'employee-export-' . now()->format('Ymd-His') . '.xlsx';

        $writer = new Xlsx($spreadsheet);

        return new StreamedResponse(function () use ($writer) {
            $writer->save('php://output');
        }, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
            'Cache-Control' => 'max-age=0',
        ]);
    }
}