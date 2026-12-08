<?php

namespace App\Http\Controllers;

use App\Models\ClientMaster;
use App\Models\EmployeeMaster;
use App\Models\PayrollPeriod;
use App\Services\Payroll\DtrSummaryReportService;
use Illuminate\Http\Request;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class DtrSummaryReportController extends Controller
{
    /**
     * GET /reports/dtr-summary/options?client_id=
     * - walang client_id: listahan ng aktibong client lang
     * - may client_id: kasama ang mga period at employment status ng client
     */
    public function options(Request $request)
    {
        $clients = ClientMaster::query()
            ->where('status', 'active')
            ->orderBy('client_name')
            ->get(['client_id', 'client_name']);

        $data = ['clients' => $clients, 'periods' => [], 'statuses' => []];

        if ($request->filled('client_id')) {
            $clientId = (int) $request->input('client_id');

            $data['periods'] = PayrollPeriod::query()
                ->where('client_id', $clientId)
                ->orderByDesc('start_date')
                ->limit(36)
                ->get(['period_id', 'start_date', 'end_date', 'cutoff_no', 'status'])
                ->map(fn ($p) => [
                    'period_id' => $p->period_id,
                    'label'     => $p->start_date->format('m/d/Y') . ' - ' . $p->end_date->format('m/d/Y')
                        . ($p->isClosed() ? ' Closed' : ' Open'),
                    'cutoff_no' => $p->cutoff_no,
                ]);

            $data['statuses'] = EmployeeMaster::query()
                ->where('client_id', $clientId)
                ->whereNotNull('employment_status')
                ->where('employment_status', '!=', '')
                ->distinct()
                ->orderBy('employment_status')
                ->pluck('employment_status');
        }

        return response()->json(['success' => true, 'data' => $data]);
    }

    /**
     * POST /reports/dtr-summary
     * body: client_id, period_id, statuses[] (optional; walang laman = lahat)
     */
    public function generate(Request $request, DtrSummaryReportService $service)
    {
        $validated = $request->validate([
            'client_id'  => 'required|integer|exists:client_master,client_id',
            'period_id'  => 'required|integer|exists:payroll_period,period_id',
            'statuses'   => 'nullable|array',
            'statuses.*' => 'string|max:100',
        ]);

        try {
            $spreadsheet = $service->generateSpreadsheet(
                (int) $validated['client_id'],
                (int) $validated['period_id'],
                $validated['statuses'] ?? []
            );
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Client or payroll period not found (or the period does not belong to the client).',
            ], 404);
        } catch (\Throwable $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }

        $client = ClientMaster::find($validated['client_id']);
        $period = PayrollPeriod::find($validated['period_id']);
        $safeName = preg_replace('/[^A-Za-z0-9_-]+/', '_', (string) $client->client_name);
        $filename = "DTR_Summary_{$safeName}_" . $period->start_date->format('Ymd') . '-' . $period->end_date->format('Ymd') . '.xlsx';

        return response()->streamDownload(function () use ($spreadsheet) {
            (new Xlsx($spreadsheet))->save('php://output');
            $spreadsheet->disconnectWorksheets();
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }
}
