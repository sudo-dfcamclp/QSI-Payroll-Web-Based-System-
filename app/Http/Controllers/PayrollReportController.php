<?php

namespace App\Http\Controllers;

use App\Services\Payroll\PayrollReportService;
use Illuminate\Http\Request;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PayrollReportController extends Controller
{
    public function export(Request $request, PayrollReportService $service)
    {
        $request->validate([
            'client_id' => 'required|integer|exists:client_master,client_id',
            'period_id' => 'required|integer|exists:payroll_period,period_id',
        ]);

        $spreadsheet = $service->generateSpreadsheet(
            (int) $request->client_id,
            (int) $request->period_id
        );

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