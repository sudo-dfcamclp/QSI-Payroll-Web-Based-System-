<?php

namespace App\Http\Controllers;

use App\Models\EmployeePayroll;
use App\Models\PayrollPeriod;
use App\Models\ClientMaster;
use App\Services\Payroll\PayslipService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;

class PayrollPayslipController extends Controller
{
    public function __construct(private PayslipService $payslipService) {}

    /**
     * Batch payslip: all employees in a cutoff, one PDF.
     */
    public function batch(Request $request)
    {
        $validated = $request->validate([
            'client_id' => ['required', 'integer'],
            'period_id' => ['required', 'integer'],
        ]);

        $payrolls = EmployeePayroll::with([
            'employee',
            'period',
            'deductionSnapshots.deductionType',
        ])
            ->where('client_id', $validated['client_id'])
            ->where('period_id', $validated['period_id'])
            ->where('payroll_status', 'done')
            ->orderBy('employee_name_snapshot')
            ->get();

        if ($payrolls->isEmpty()) {
            return response()->json([
                'success' => false,
                'message' => 'No completed payroll records found for this client and period.',
            ], 404);
        }

        $client = ClientMaster::findOrFail($validated['client_id']);
        $period = PayrollPeriod::findOrFail($validated['period_id']);

        $payslips = $payrolls->map(fn($p) => $this->payslipService->build($p));

        $pdf = Pdf::loadView('payslips.batch', [
            'client' => $client,
            'period' => $period,
            'payslips' => $payslips,
        ])->setPaper('a4', 'portrait');

        return $pdf->download("payslips-{$validated['client_id']}-{$validated['period_id']}.pdf");
    }

    /**
     * Single payslip preview (JSON or PDF).
     */
    public function single(EmployeePayroll $payroll, Request $request)
    {
        $payroll->load(['employee', 'period', 'deductionSnapshots.deductionType']);

        if ($request->boolean('download')) {
            $payslip = $this->payslipService->build($payroll);

            $pdf = Pdf::loadView('payslips.single', [
                'payslip' => $payslip,
            ])->setPaper('a4', 'portrait');

            return $pdf->download("payslip-{$payroll->payroll_id}.pdf");
        }

        return response()->json([
            'success' => true,
            'payslip' => $this->payslipService->build($payroll),
        ]);
    }
}