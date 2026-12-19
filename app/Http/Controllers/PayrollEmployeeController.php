<?php

namespace App\Http\Controllers;

use App\Models\ClientMaster;
use App\Models\PayrollPeriod;
use App\Services\Payroll\CutoffEmployeeService;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

class PayrollEmployeeController extends Controller
{
    public function __construct(
        private CutoffEmployeeService $cutoffEmployees
    ) {}

    public function getEmployeesWithBasicRates(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'client_id' => ['required', 'integer', 'min:1'],
            'period_id' => ['required', 'integer', 'min:1'],
            'search' => ['nullable', 'string', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        // 1. Find client.
        $client = ClientMaster::query()
            ->where('client_id', $validated['client_id'])
            ->first();

        if (!$client) {
            return response()->json([
                'success' => false,
                'message' => 'Client not found.',
            ], 404);
        }

        // 2. Validate selected cutoff belongs to the client.
        $period = PayrollPeriod::query()
            ->where('period_id', $validated['period_id'])
            ->where(function ($query) use ($client) {
                $query->where('client_id', $client->client_id);

                if (trim((string) ($client->legacy_client_id ?? '')) !== '') {
                    $query->orWhere(function ($legacyQuery) use ($client) {
                        $legacyQuery
                            ->whereNull('client_id')
                            ->where(
                                'legacy_client_id',
                                $client->legacy_client_id
                            );
                    });
                }
            })
            ->first();

        if (!$period) {
            return response()->json([
                'success' => false,
                'message' => 'Cutoff not found for the selected client.',
            ], 404);
        }

        // 3. Eligibility + Pending / Done rules live in one place.
        $result = $this->cutoffEmployees->classify($client, $period, [
            'search' => trim((string) ($validated['search'] ?? '')),
            'page' => (int) ($validated['page'] ?? 1),
            'per_page' => (int) ($validated['per_page'] ?? 50),
        ]);

        $pending = $result['pending']->values();
        $done = $result['done']->values();

        // 4. Return response.
        return response()->json([
            'success' => true,
            'pending' => $pending,
            'done' => $done,
            'pending_count' => $pending->count(),
            'done_count' => $done->count(),
            'total_count' => $pending->count() + $done->count(),
            'pagination' => $result['pagination'] ?? null,
            'period_status' => (int) $period->status,
            'is_closed' => $period->isClosed(),
        ]);
    }
}