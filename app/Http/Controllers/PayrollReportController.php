<?php

namespace App\Http\Controllers;

use App\Models\EmployeePayroll;
use App\Services\Payroll\PayrollReportService;
use Illuminate\Http\Request;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PayrollReportController extends Controller
{
    public function export(Request $request, PayrollReportService $service)
    {
        $validated = $request->validate([
            'client_id' => 'required|integer|exists:client_master,client_id',
            'period_id' => 'required|integer|exists:payroll_period,period_id',
        ]);

        $clientId = (int) $validated['client_id'];
        $periodId = (int) $validated['period_id'];

        // Iwas error 500: i-check muna kung may payroll record sa cutoff.
        // (Parehong kondisyon ng PayrollReportService::generateSpreadsheet)
        $hasPayroll = EmployeePayroll::query()
            ->where('client_id', $clientId)
            ->where('period_id', $periodId)
            ->exists();

        if (!$hasPayroll) {
            return response()->json([
                'success' => false,
                'message' => 'No Done Payroll found for this client and cutoff. Save at least one employee payroll first.',
            ], 422);
        }

        try {
            $spreadsheet = $service->generateSpreadsheet($clientId, $periodId);
        } catch (\Throwable $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Unable to generate the payroll report. Please try again or contact your administrator.',
            ], 500);
        }

        return new StreamedResponse(function () use ($spreadsheet) {
            $writer = new Xlsx($spreadsheet);
            $writer->save('php://output');
            $spreadsheet->disconnectWorksheets();
            unset($spreadsheet);
        }, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="payroll_report_' . date('YmdHis') . '.xlsx"',
            'Cache-Control' => 'max-age=0',
        ]);
    }
}