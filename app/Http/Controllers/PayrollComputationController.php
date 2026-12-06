<?php

namespace App\Http\Controllers;

use App\Models\ClientMaster;
use App\Models\EmployeePayroll;
use App\Models\PayrollPeriod;
use App\Services\Payroll\PayrollComputationService;
use App\Services\Payroll\OtherDeductionService;
use App\Services\Payroll\PayrollSaveService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

class PayrollComputationController extends Controller
{
    // Initialize payroll computation service.
    public function __construct(
        private PayrollComputationService $payrollComputationService,
        private OtherDeductionService $otherDeductionService,
        private PayrollSaveService $payrollSaveService
    ) {}

    /**
     * Single source of truth for payroll input validation.
     *
     * Used by BOTH preview() and save(). Laravel's validate() returns only keys
     * that have a rule, so any input missing here is silently stripped before it
     * reaches PayrollComputationService (it then normalizes to 0 and the form
     * input resets to 0 after the debounced preview).
     *
     * When adding a new payroll input: add its rule HERE, once.
     */
    private function payrollRules(): array
    {
        return [
            'client_id' => ['required', 'integer'],
            'period_id' => ['required', 'integer'],
            'emp_id' => ['required', 'integer'],
            'inputs' => ['nullable', 'array'],

            'inputs.days_present' => ['nullable', 'numeric', 'min:0'],
            'inputs.days_absent' => ['nullable', 'numeric', 'min:0'],
            'inputs.hours_worked' => ['nullable', 'numeric', 'min:0'],
            'inputs.tardy_hrs' => ['nullable', 'numeric', 'min:0'],
            'inputs.ot_hrs' => ['nullable', 'numeric', 'min:0'],
            'inputs.excess_ot_hrs' => ['nullable', 'numeric', 'min:0'],
            'inputs.night_diff_ot' => ['nullable', 'numeric', 'min:0'],
            'inputs.rest_day_ot_hrs' => ['nullable', 'numeric', 'min:0'],
            'inputs.sunday_ot' => ['nullable', 'numeric', 'min:0'],
            'inputs.ot_no_prem_hrs' => ['nullable', 'numeric', 'min:0'],
            'inputs.sp_hol_hrs' => ['nullable', 'numeric', 'min:0'],
            'inputs.sp_hol_ot_hrs' => ['nullable', 'numeric', 'min:0'],
            'inputs.excess_sp_hol_ot_hrs' => ['nullable', 'numeric', 'min:0'],
            'inputs.excess_sun_sp_ot_hrs' => ['nullable', 'numeric', 'min:0'],
            'inputs.leg_hol_hrs' => ['nullable', 'numeric', 'min:0'],
            'inputs.leg_hol_ot_hrs' => ['nullable', 'numeric', 'min:0'],
            'inputs.excess_leg_hol_ot_hrs' => ['nullable', 'numeric', 'min:0'],
            'inputs.excess_sun_leg_ot_hrs' => ['nullable', 'numeric', 'min:0'],

            // Night differential / premium combinations (8)
            'inputs.leg_hol_nd_hrs' => ['nullable', 'numeric', 'min:0'],           // LH ND
            'inputs.sp_hol_nd_hrs' => ['nullable', 'numeric', 'min:0'],            // SH ND
            'inputs.rest_day_nd_ot_hrs' => ['nullable', 'numeric', 'min:0'],       // WDO ND OT
            'inputs.rest_day_nd_hrs' => ['nullable', 'numeric', 'min:0'],          // WDO ND
            'inputs.nd_ot_hrs' => ['nullable', 'numeric', 'min:0'],                // ND OT
            'inputs.sp_hol_rest_day_nd_hrs' => ['nullable', 'numeric', 'min:0'],   // SH WDO ND
            'inputs.leg_hol_rest_day_nd_hrs' => ['nullable', 'numeric', 'min:0'],  // LH WDO ND
            'inputs.sp_hol_nd_ot_hrs' => ['nullable', 'numeric', 'min:0'],         // SH NDOT

            'inputs.salary_adj' => ['nullable', 'numeric'],
            'inputs.incentive_pay' => ['nullable', 'numeric'],
            'inputs.thirteenth_month_pay' => ['nullable', 'numeric', 'min:0'],

            // ✅ SIL and Commission (encode only, no formula)
            'inputs.sil_pay' => ['nullable', 'numeric', 'min:0'],
            'inputs.commission_pay' => ['nullable', 'numeric', 'min:0'],

            'inputs.allowance' => ['nullable', 'numeric', 'min:0'],
            'inputs.load_allow' => ['nullable', 'numeric', 'min:0'],
            'inputs.meal_allow' => ['nullable', 'numeric', 'min:0'],
            'inputs.transpo_allow' => ['nullable', 'numeric', 'min:0'],
            'inputs.sss_ee' => ['nullable', 'numeric', 'min:0'],
            'inputs.sss_er' => ['nullable', 'numeric', 'min:0'],
            'inputs.pagibig_ee' => ['nullable', 'numeric', 'min:0'],
            'inputs.pagibig_er' => ['nullable', 'numeric', 'min:0'],
            'inputs.philhealth_ee' => ['nullable', 'numeric', 'min:0'],
            'inputs.philhealth_er' => ['nullable', 'numeric', 'min:0'],

            'inputs.other_deductions' => ['nullable', 'array'],
            'inputs.other_deductions.*.id' => ['nullable', 'integer', 'min:1'],
            'inputs.other_deductions.*.type' => ['nullable', 'string', 'max:255'],
            'inputs.other_deductions.*.amount' => ['required', 'numeric', 'min:0'],

            'inputs.deduct_sss' => ['nullable', 'boolean'],
            'inputs.deduct_pagibig' => ['nullable', 'boolean'],
            'inputs.deduct_philhealth' => ['nullable', 'boolean'],

            // Withholding tax: checked = auto (tax_config), unchecked = manual encode
            'inputs.deduct_tax' => ['nullable', 'boolean'],
            'inputs.wtax' => ['nullable', 'numeric', 'min:0'],
        ];
    }

    /**
     * Throw a validation error if the cutoff is already closed.
     * Lookup by period_id (primary key) para gumana rin sa legacy periods.
     */
    private function ensurePeriodOpen(int $periodId): void
    {
        $period = PayrollPeriod::query()
            ->where('period_id', $periodId)
            ->firstOrFail();

        if ($period->isClosed()) {
            throw ValidationException::withMessages([
                'period_id' => 'Closed na ang cutoff na ito. Hindi na pwedeng i-edit.',
            ]);
        }
    }

    /**
     * Find the period by primary key and verify it belongs to the client.
     * Supports legacy periods (client_id = NULL, matched via legacy_client_id).
     *
     * @throws ModelNotFoundException
     */
    private function findPeriodForClient(int $periodId, int $clientId): PayrollPeriod
    {
        $period = PayrollPeriod::query()
            ->where('period_id', $periodId)
            ->firstOrFail();

        if ($period->client_id !== null && (int) $period->client_id === $clientId) {
            return $period;
        }

        if ($period->client_id === null) {
            $client = ClientMaster::query()
                ->where('client_id', $clientId)
                ->first();

            $legacyId = trim((string) ($client?->legacy_client_id ?? ''));

            if (
                $legacyId !== ''
                && trim((string) $period->legacy_client_id) === $legacyId
            ) {
                return $period;
            }
        }

        throw new ModelNotFoundException();
    }

    // Validate inputs and return payroll preview.
    public function preview(Request $request)
    {
        $validated = $request->validate($this->payrollRules());

        try {
            $result = $this->payrollComputationService->compute($validated);

            // Sa closed cutoff, pwede pa ring mag-view/preview,
            // pero hindi na magsusulat sa employee_payroll_settings.
            $period = PayrollPeriod::query()
                ->where('period_id', $validated['period_id'])
                ->first();

            if (!$period || !$period->isClosed()) {
                $deductSss = array_key_exists('deduct_sss', $validated['inputs'] ?? [])
                    ? $validated['inputs']['deduct_sss'] : true;

                $deductPagibig = array_key_exists('deduct_pagibig', $validated['inputs'] ?? [])
                    ? $validated['inputs']['deduct_pagibig'] : true;

                $deductPhilhealth = array_key_exists('deduct_philhealth', $validated['inputs'] ?? [])
                    ? $validated['inputs']['deduct_philhealth'] : true;

                $deductTax = array_key_exists('deduct_tax', $validated['inputs'] ?? [])
                    ? $validated['inputs']['deduct_tax'] : true;

                DB::table('employee_payroll_settings')->updateOrInsert(
                    [
                        'emp_id' => $validated['emp_id'],
                        'period_id' => $validated['period_id'],
                        'client_id' => $validated['client_id'],
                    ],
                    [
                        'deduct_sss' => (bool) $deductSss,
                        'deduct_pagibig' => (bool) $deductPagibig,
                        'deduct_philhealth' => (bool) $deductPhilhealth,
                        'deduct_tax' => (bool) $deductTax,
                        'updated_at' => now(),
                        'created_at' => now(),
                    ]
                );
            }

            return response()->json([
                'success' => true,
                'message' => 'Payroll computation completed.',
                'data' => $result,
                'is_closed' => (bool) $period?->isClosed(),
            ]);
        } catch (ValidationException $e) {
            throw $e;
        } catch (Throwable $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Unable to compute payroll. Error: ' . $e->getMessage(),
            ], 500);
        }
    }

    // Retrieve saved payroll earnings, absent, and tardiness.
    public function getSavedPayroll(Request $request)
    {
        $validated = $request->validate([
            'client_id' => ['required', 'integer'],
            'period_id' => ['required', 'integer'],
            'emp_id' => ['required', 'integer'],
        ]);

        try {
            $payroll = EmployeePayroll::query()
                ->where('client_id', $validated['client_id'])
                ->where('period_id', $validated['period_id'])
                ->where('emp_id', $validated['emp_id'])
                ->orderByDesc('payroll_id')
                ->first();

            if (!$payroll) {
                return response()->json([
                    'success' => false,
                    'message' => 'No saved payroll record found for this employee.',
                ], 404);
            }

            // Period lookup by primary key + ownership check (kasama ang legacy).
            $period = $this->findPeriodForClient(
                (int) $validated['period_id'],
                (int) $validated['client_id']
            );

            // CHANGED: ipasa ang payroll_id para maibalik (virtual) sa balance
            // ang nabawas na ng payroll na ito.
            $otherDeductions = $this->otherDeductionService->getForPayroll(
                (int) $validated['emp_id'],
                (int) $validated['client_id'],
                $period->start_date->toDateString(),
                $period->end_date->toDateString(),
                (int) $payroll->payroll_id
            );

            return response()->json([
                'success' => true,
                'message' => 'Saved payroll retrieved successfully.',
                'other_deductions' => $otherDeductions,

                // Para ma-disable ng UI ang inputs/save kapag closed ang cutoff.
                'period_status' => (int) $period->status,
                'is_closed' => $period->isClosed(),

                'data' => [
                    // Raw saved values needed to restore payroll form inputs.
                    'payroll' => $payroll->only([
                        'days_present',
                        'basic_pay',

                        // Switches + contributions + tax (para ma-restore ang Done records)
                        'deduct_sss',
                        'deduct_pagibig',
                        'deduct_philhealth',
                        'deduct_tax',
                        'sss_ee',
                        'sss_er',
                        'pagibig_ee',
                        'pagibig_er',
                        'philhealth_ee',
                        'philhealth_er',
                        'wtax',

                        'ot_hrs',
                        'ot_pay',
                        'excess_ot_hrs',
                        'excess_ot_pay',

                        'night_diff_ot',
                        'night_diff_pay',

                        'rest_day_ot_hrs',
                        'rest_day_ot_pay',
                        'sunday_ot',
                        'sunday_ot_pay',

                        'sp_hol_days',
                        'sp_hol_pay',
                        'sp_hol_ot_hrs',
                        'sp_hol_ot_pay',
                        'excess_sp_hol_ot_hrs',
                        'excess_sp_hol_ot_pay',
                        'excess_sun_sp_hrs',
                        'excess_sun_sp_pay',

                        'leg_hol_days',
                        'leg_hol_pay',
                        'leg_hol_ot_hrs',
                        'leg_hol_ot_pay',
                        'excess_leg_hol_ot_hrs',
                        'excess_leg_hol_ot_pay',
                        'excess_sun_leg_ot_hrs',
                        'excess_sun_leg_ot_pay',

                        // Night differential / premium combinations (restore hours + pay)
                        'leg_hol_nd_hrs',
                        'leg_hol_nd_pay',
                        'sp_hol_nd_hrs',
                        'sp_hol_nd_pay',
                        'rest_day_nd_ot_hrs',
                        'rest_day_nd_ot_pay',
                        'rest_day_nd_hrs',
                        'rest_day_nd_pay',
                        'nd_ot_hrs',
                        'nd_ot_pay',
                        'sp_hol_rest_day_nd_hrs',
                        'sp_hol_rest_day_nd_pay',
                        'leg_hol_rest_day_nd_hrs',
                        'leg_hol_rest_day_nd_pay',
                        'sp_hol_nd_ot_hrs',
                        'sp_hol_nd_ot_pay',

                        'ot_no_prem_hrs',
                        'ot_no_prem_pay',

                        'vl_days',
                        'vl_pay',
                        'sl_days',
                        'sl_pay',

                        'salary_adj',
                        'incentive_pay',
                        'incentive_remarks',

                        // ✅ SIL and Commission
                        'sil_pay',
                        'commission_pay',

                        'ecola_pay',
                        'm13_rate',
                        'm13_pay',

                        'allowance',
                        'load_allow',
                        'meal_allow',
                        'transpo_allow',

                        'gross_pay',

                        'days_absent',
                        'absent_ded',
                        'tardy_hrs',
                        'tardy_ded',
                    ]),

                    // Earnings aliases used by the payroll preview.
                    'earnings' => [
                        'basic_pay' => $payroll->basic_pay,

                        'regular_ot_pay' => $payroll->ot_pay,
                        'night_diff_pay' => $payroll->night_diff_pay,

                        'rest_day_ot_pay' => $payroll->rest_day_ot_pay,
                        'sunday_ot_pay' => $payroll->sunday_ot_pay,

                        'special_holiday_pay' => $payroll->sp_hol_pay,
                        'special_holiday_ot_pay' => $payroll->sp_hol_ot_pay,

                        'excess_ot_pay' => $payroll->excess_ot_pay,
                        'excess_sun_special_ot_pay' => $payroll->excess_sun_sp_pay,

                        'regular_holiday_pay' => $payroll->leg_hol_pay,
                        'regular_holiday_ot_pay' => $payroll->leg_hol_ot_pay,

                        'excess_legal_hol_ot_pay' => $payroll->excess_leg_hol_ot_pay,
                        'excess_sun_legal_ot_pay' => $payroll->excess_sun_leg_ot_pay,

                        // Night differential / premium combinations
                        'leg_hol_nd_pay' => $payroll->leg_hol_nd_pay,
                        'sp_hol_nd_pay' => $payroll->sp_hol_nd_pay,
                        'rest_day_nd_ot_pay' => $payroll->rest_day_nd_ot_pay,
                        'rest_day_nd_pay' => $payroll->rest_day_nd_pay,
                        'nd_ot_pay' => $payroll->nd_ot_pay,
                        'sp_hol_rest_day_nd_pay' => $payroll->sp_hol_rest_day_nd_pay,
                        'leg_hol_rest_day_nd_pay' => $payroll->leg_hol_rest_day_nd_pay,
                        'sp_hol_nd_ot_pay' => $payroll->sp_hol_nd_ot_pay,

                        'sick_leave_pay' => $payroll->sl_pay,
                        'vacation_leave_pay' => $payroll->vl_pay,

                        'allowance' => $payroll->allowance,
                        'load_allow' => $payroll->load_allow,
                        'meal_allow' => $payroll->meal_allow,
                        'transpo_allow' => $payroll->transpo_allow,

                        'salary_adjustment' => $payroll->salary_adj,
                        'incentive_pay' => $payroll->incentive_pay,

                        // ✅ SIL and Commission
                        'sil_pay' => $payroll->sil_pay,
                        'commission_pay' => $payroll->commission_pay,

                        'ecola_pay' => $payroll->ecola_pay,
                        'thirteenth_month_pay' => $payroll->m13_pay,
                    ],

                    // Only absent and tardiness deductions for this test.
                    'deductions' => [
                        'absent_ded' => $payroll->absent_ded,
                        'tardy_ded' => $payroll->tardy_ded,
                    ],

                    // Actual absent and tardiness quantities.
                    'attendance' => [
                        'days_present' => $payroll->days_present,
                        'days_absent' => $payroll->days_absent,
                        'tardy_hrs' => $payroll->tardy_hrs,
                    ],
                ],
            ]);
        } catch (ModelNotFoundException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Cutoff not found for the selected client.',
            ], 404);
        } catch (Throwable $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Unable to retrieve saved payroll. Error: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Save payroll computation and mark as done.
     */
    public function save(Request $request)
    {
        $validated = $request->validate($this->payrollRules());

        // Maagang reject para malinaw ang error message.
        // (Ang totoong proteksyon ay nasa PayrollSaveService, may lock.)
        $this->ensurePeriodOpen((int) $validated['period_id']);

        try {
            $payroll = $this->payrollSaveService->save($validated);

            return response()->json([
                'success' => true,
                'message' => 'Payroll saved and marked as done.',
                'data' => $payroll,
            ]);
        } catch (ValidationException $e) {
            throw $e;
        } catch (ModelNotFoundException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Cutoff not found for the selected client.',
            ], 404);
        } catch (Throwable $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Unable to save payroll. Error: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Reopen payroll (back to pending).
     * Ang closed-cutoff check ay nasa PayrollSaveService::reopen().
     */
    public function reopen(int $payrollId)
    {
        try {
            $payroll = EmployeePayroll::findOrFail($payrollId);
            $this->payrollSaveService->reopen($payroll);

            return response()->json([
                'success' => true,
                'message' => 'Payroll reopened.',
                'data' => $payroll->fresh(),
            ]);
        } catch (ValidationException $e) {
            throw $e;
        } catch (ModelNotFoundException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Payroll or cutoff not found.',
            ], 404);
        } catch (Throwable $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Unable to reopen payroll. Error: ' . $e->getMessage(),
            ], 500);
        }
    }
}