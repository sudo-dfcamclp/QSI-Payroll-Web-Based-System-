<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\ClientMaster;
use App\Models\DeductionTypes;
use App\Models\EmployeeDeductions;
use App\Models\EmployeeMaster;
use App\Models\EmployeePayrollDeduction;
use App\Services\Payroll\LoanAmortService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

class EmployeeDeductionController extends Controller
{
    private const EXCLUDED_EMPLOYMENT_STATUSES = ['T', 'W', 'X', 'Y', 'Z'];
    private const ACTIVE_EMPLOYEE_STATUS = 1;
    private const PER_PAGE = 15;

    // =========================================================
    // 0. Client list
    // =========================================================
    public function clients(Request $request)
    {
        try {
            $page   = max(1, (int) $request->input('page', 1));
            $search = trim((string) $request->input('search', ''));

            $query = ClientMaster::query()
                ->select(['client_id', 'client_name'])
                ->where('status', 'active')
                ->when($search !== '', function ($q) use ($search) {
                    $q->where('client_name', 'like', '%' . $search . '%');
                })
                ->orderBy('client_name');

            $total   = (clone $query)->count();
            $clients = $query
                ->skip(($page - 1) * self::PER_PAGE)
                ->take(self::PER_PAGE)
                ->get();

            $lastPage = $total > 0 ? (int) ceil($total / self::PER_PAGE) : 1;
            $from     = $total > 0 ? (($page - 1) * self::PER_PAGE) + 1 : 0;
            $to       = $total > 0 ? min($page * self::PER_PAGE, $total) : 0;

            return response()->json([
                'success' => true,
                'data'    => $clients,
                'meta'    => [
                    'current_page' => $page,
                    'last_page'    => $lastPage,
                    'per_page'     => self::PER_PAGE,
                    'total'        => $total,
                    'from'         => $from,
                    'to'           => $to,
                ],
            ]);
        } catch (Throwable $e) {
            report($e);
            return response()->json([
                'success' => false,
                'message' => 'Unable to load clients. Error: ' . $e->getMessage(),
            ], 500);
        }
    }

    // =========================================================
    // 1. Deduction types (Para sa Dropdown)
    //    May is_mandatory_loan flag (galing sa deduction_types table)
    //    para sa Loan Amort UI.
    // =========================================================
    public function types()
    {
        try {
            $types = DeductionTypes::where('status', true)
                ->select('id', 'title', 'is_mandatory_loan')
                ->orderBy('title')
                ->get()
                ->map(fn ($type) => [
                    'id'                => $type->id,
                    'title'             => $type->title,
                    'is_mandatory_loan' => (bool) $type->is_mandatory_loan,
                ]);

            return response()->json([
                'success' => true,
                'data'    => $types,
            ]);
        } catch (Throwable $e) {
            report($e);
            return response()->json(['success' => false, 'message' => 'Unable to load deduction types.'], 500);
        }
    }

    // =========================================================
    // 1.5 Employees by client
    // =========================================================
    public function employeesByClient(Request $request, $client_id)
    {
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'page'   => ['nullable', 'integer', 'min:1'],
        ]);

        try {
            $page   = max(1, (int) ($validated['page'] ?? 1));
            $search = trim((string) ($validated['search'] ?? ''));

            $query = EmployeeMaster::query()
                ->select([
                    'employee_master.emp_id',
                    'employee_master.employee_num',
                    'employee_master.first_name',
                    'employee_master.middle_name',
                    'employee_master.last_name',
                    'employee_master.employment_status',
                    'employee_master.status',
                    'employee_master.client_id',
                ])
                ->where('employee_master.client_id', $client_id)
                ->whereNotIn('employee_master.employment_status', self::EXCLUDED_EMPLOYMENT_STATUSES)
                ->whereExists(function ($sub) {
                    $sub->select(DB::raw(1))
                        ->from('employee_basic_rate')
                        ->whereColumn('employee_basic_rate.emp_id', 'employee_master.emp_id')
                        ->where('employee_basic_rate.employee_status', self::ACTIVE_EMPLOYEE_STATUS)
                        ->whereRaw('employee_basic_rate.rate_id = (
                            SELECT MAX(rate_id)
                            FROM employee_basic_rate AS ebr2
                            WHERE ebr2.emp_id = employee_basic_rate.emp_id
                        )');
                });

            if ($search !== '') {
                $query->where(function ($q) use ($search) {
                    $q->where('employee_master.first_name', 'like', "%{$search}%")
                      ->orWhere('employee_master.last_name', 'like', "%{$search}%")
                      ->orWhere('employee_master.middle_name', 'like', "%{$search}%")
                      ->orWhere('employee_master.employee_num', 'like', "%{$search}%");
                });
            }

            $query->orderBy('employee_master.last_name', 'asc')
                  ->orderBy('employee_master.first_name', 'asc');

            $total = (clone $query)->count();
            $rows  = $query
                ->skip(($page - 1) * self::PER_PAGE)
                ->take(self::PER_PAGE)
                ->get();

            $employees = $rows->map(function ($emp) {
                return [
                    'emp_id'            => $emp->emp_id,
                    'full_name'         => trim("{$emp->last_name}, {$emp->first_name} {$emp->middle_name}"),
                ];
            });

            $lastPage = $total > 0 ? (int) ceil($total / self::PER_PAGE) : 1;
            $from     = $total > 0 ? (($page - 1) * self::PER_PAGE) + 1 : 0;
            $to       = $total > 0 ? min($page * self::PER_PAGE, $total) : 0;

            return response()->json([
                'success' => true,
                'data'    => $employees,
                'meta'    => [
                    'current_page' => $page,
                    'last_page'    => $lastPage,
                    'per_page'     => self::PER_PAGE,
                    'total'        => $total,
                    'from'         => $from,
                    'to'           => $to,
                ],
            ]);
        } catch (Throwable $e) {
            report($e);
            return response()->json([
                'success' => false,
                'message' => 'Unable to load employees. Error: ' . $e->getMessage(),
            ], 500);
        }
    }

    // =========================================================
    // 1.7 Global employee search (walang client filter)
    // =========================================================
    public function searchEmployees(Request $request)
    {
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'page'   => ['nullable', 'integer', 'min:1'],
        ]);

        try {
            $page   = max(1, (int) ($validated['page'] ?? 1));
            $search = trim((string) ($validated['search'] ?? ''));

            // Kung walang search, huwag magbalik ng kahit ano
            if ($search === '') {
                return response()->json([
                    'success' => true,
                    'data'    => [],
                    'meta'    => [
                        'current_page' => 1,
                        'last_page'    => 1,
                        'per_page'     => self::PER_PAGE,
                        'total'        => 0,
                        'from'         => 0,
                        'to'           => 0,
                    ],
                ]);
            }

            $query = EmployeeMaster::query()
                ->select([
                    'employee_master.emp_id',
                    'employee_master.employee_num',
                    'employee_master.first_name',
                    'employee_master.middle_name',
                    'employee_master.last_name',
                    'employee_master.employment_status',
                    'employee_master.status',
                    'employee_master.client_id',
                ])
                ->with(['client:client_id,client_name'])
                ->whereNotIn('employee_master.employment_status', self::EXCLUDED_EMPLOYMENT_STATUSES)
                ->whereExists(function ($sub) {
                    $sub->select(DB::raw(1))
                        ->from('employee_basic_rate')
                        ->whereColumn('employee_basic_rate.emp_id', 'employee_master.emp_id')
                        ->where('employee_basic_rate.employee_status', self::ACTIVE_EMPLOYEE_STATUS)
                        ->whereRaw('employee_basic_rate.rate_id = (
                            SELECT MAX(rate_id)
                            FROM employee_basic_rate AS ebr2
                            WHERE ebr2.emp_id = employee_basic_rate.emp_id
                        )');
                })
                ->where(function ($q) use ($search) {
                    $q->where('employee_master.first_name', 'like', "%{$search}%")
                      ->orWhere('employee_master.last_name', 'like', "%{$search}%")
                      ->orWhere('employee_master.middle_name', 'like', "%{$search}%")
                      ->orWhere('employee_master.employee_num', 'like', "%{$search}%");
                })
                ->orderBy('employee_master.last_name', 'asc')
                ->orderBy('employee_master.first_name', 'asc');

            $total = (clone $query)->count();
            $rows  = $query
                ->skip(($page - 1) * self::PER_PAGE)
                ->take(self::PER_PAGE)
                ->get();

            $employees = $rows->map(function ($emp) {
                return [
                    'emp_id'      => $emp->emp_id,
                    'full_name'   => trim("{$emp->last_name}, {$emp->first_name} {$emp->middle_name}"),
                    'client_id'   => $emp->client_id,
                    'client_name' => $emp->client?->client_name,
                ];
            });

            $lastPage = $total > 0 ? (int) ceil($total / self::PER_PAGE) : 1;
            $from     = $total > 0 ? (($page - 1) * self::PER_PAGE) + 1 : 0;
            $to       = $total > 0 ? min($page * self::PER_PAGE, $total) : 0;

            return response()->json([
                'success' => true,
                'data'    => $employees,
                'meta'    => [
                    'current_page' => $page,
                    'last_page'    => $lastPage,
                    'per_page'     => self::PER_PAGE,
                    'total'        => $total,
                    'from'         => $from,
                    'to'           => $to,
                ],
            ]);
        } catch (Throwable $e) {
            report($e);
            return response()->json([
                'success' => false,
                'message' => 'Unable to search employees. Error: ' . $e->getMessage(),
            ], 500);
        }
    }

    // =========================================================
    // 1.6 Employee details
    // =========================================================
    public function showEmployee($emp_id)
    {
        try {
            $employee = EmployeeMaster::with([
                'client',
                'basicRates' => fn($q) => $q->latest('rate_id')->limit(1),
            ])->findOrFail($emp_id);

            $rate = $employee->basicRates->first();

            return response()->json([
                'success' => true,
                'data' => [
                    'emp_id'            => $employee->emp_id,
                    'employee_num'      => $employee->employee_num,
                    'full_name'         => trim("{$employee->last_name}, {$employee->first_name} {$employee->middle_name}"),
                    'start_contract'    => $employee->start_contract?->format('Y-m-d'),
                    'end_contract'      => $employee->end_contract?->format('Y-m-d'),
                    'employment_status' => $employee->employment_status,
                    'month_no'          => $employee->month_no,
                    'rate_basis'        => $rate?->rate_basis,
                    'monthly_rate'      => $rate?->monthly_rate,
                    'daily_rate'        => $rate?->daily_rate,
                    'hourly_rate'       => $rate?->hourly_rate,
                    'client_name'       => $employee->client?->client_name,
                ],
            ]);
        } catch (Throwable $e) {
            report($e);
            return response()->json(['success' => false, 'message' => 'Employee not found.'], 404);
        }
    }

    // =========================================================
    // 2. Deductions by employee
    // =========================================================
    public function index(Request $request)
    {
        $validated = $request->validate([
            'emp_id' => ['required', 'integer'],
        ]);

        try {
            // Kailangan i-load ang deductionType relation para makuha ang title sa JS sorting
            $deductions = EmployeeDeductions::with('deductionType')
                ->where('emp_id', $validated['emp_id'])
                ->orderByDesc('created_at')
                ->get();

            return response()->json([
                'success' => true,
                'data'    => $deductions,
                'count'   => $deductions->count(),
            ]);
        } catch (Throwable $e) {
            report($e);
            return response()->json(['success' => false, 'message' => 'Unable to load employee deductions.'], 500);
        }
    }

    // =========================================================
    // 3. Create deduction
    //    Kung is_mandatory_loan ang deduction type:
    //      payment = loan_amort / repayment_frequency (server-computed)
    //    Iba pang types: payment galing sa input gaya ng dati.
    // =========================================================
    public function store(Request $request, LoanAmortService $loanAmortService)
    {
        $validated = $request->validate([
            'emp_id'              => ['required', 'integer'],
            'client_id'           => ['required', 'integer'],
            'deduction_type_id'   => ['required', 'integer', Rule::exists('deduction_types', 'id')->whereNull('deleted_at')],
            'payment'             => ['nullable', 'numeric', 'min:0'],
            'is_manual_payment'   => ['nullable', 'boolean'],
            'loan_amort'          => ['nullable', 'numeric', 'min:0.01'],
            'repayment_frequency' => ['nullable', 'integer', Rule::in(array_keys(LoanAmortService::FREQUENCIES))],
            'total_amount'        => ['required', 'numeric', 'min:0'],
            'start_date'          => ['required', 'date'],
            'end_date'            => ['nullable', 'date', 'after_or_equal:start_date'],
        ]);

        $type = DeductionTypes::findOrFail($validated['deduction_type_id']);
        $isManualPayment = (bool) ($validated['is_manual_payment'] ?? false);

        if ($type->is_mandatory_loan) {
            if ($isManualPayment) {
                if (!isset($validated['payment'])) {
                    throw ValidationException::withMessages([
                        'payment' => 'Partial Payment is required when manual override is enabled.',
                    ]);
                }

                $loanAmort = isset($validated['loan_amort']) ? round((float) $validated['loan_amort'], 2) : null;
                $frequency = isset($validated['repayment_frequency']) ? (int) $validated['repayment_frequency'] : null;
                $payment   = $loanAmortService->resolvePayment(
                    $loanAmort,
                    $frequency,
                    true,
                    (float) $validated['payment']
                );
            } else {
                $errors = [];

                if (!isset($validated['loan_amort'])) {
                    $errors['loan_amort'] = 'Loan Amort is required.';
                }

                if (!isset($validated['repayment_frequency'])) {
                    $errors['repayment_frequency'] = 'Repayment Frequency is required.';
                }

                if ($errors) {
                    throw ValidationException::withMessages($errors);
                }

                $loanAmort = round((float) $validated['loan_amort'], 2);
                $frequency = (int) $validated['repayment_frequency'];
                $payment   = $loanAmortService->resolvePayment($loanAmort, $frequency, false);
            }
        } else {
            if (!isset($validated['payment'])) {
                throw ValidationException::withMessages([
                    'payment' => 'Partial Payment is required.',
                ]);
            }

            $loanAmort = null;
            $frequency = null;
            $payment   = $validated['payment'];
        }

        try {
            DB::beginTransaction();

            $deduction = EmployeeDeductions::create([
                'emp_id'              => $validated['emp_id'],
                'client_id'           => $validated['client_id'],
                'deduction_type_id'   => $validated['deduction_type_id'],
                'payment'             => $payment,
                'loan_amort'          => $loanAmort,
                'repayment_frequency' => $frequency,
                'total_amount'        => $validated['total_amount'],
                'balance'             => $validated['total_amount'],
                'start_date'          => $validated['start_date'],
                'end_date'            => $validated['end_date'] ?? null,
                'status'              => 0,
                'entry_by'            => auth()->id() ?? 1,
            ]);

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Deduction added successfully.',
                'data'    => $deduction->fresh('deductionType'),
            ]);
        } catch (ValidationException $e) {
            DB::rollBack();
            throw $e;
        } catch (Throwable $e) {
            DB::rollBack();
            report($e);
            return response()->json([
                'success' => false,
                'message' => 'Unable to add deduction. Error: ' . $e->getMessage(),
            ], 500);
        }
    }

    // =========================================================
    // 4. Update deduction
    // =========================================================
    public function update(Request $request, $id)
    {
        $validated = $request->validate([
            'payment'      => ['sometimes', 'numeric', 'min:0'],
            'total_amount' => ['sometimes', 'numeric', 'min:0'],
            'start_date'   => ['sometimes', 'date'],
            'end_date'     => ['sometimes', 'nullable', 'date'],
            'status'       => ['sometimes', 'required', 'boolean'],
        ]);

        try {
            DB::beginTransaction();

            $deduction = EmployeeDeductions::findOrFail($id);

            // Update only the fields included in the request.
            foreach ($validated as $field => $value) {
                $deduction->{$field} = $value;
            }

            $deduction->save();

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Deduction updated successfully.',
                'data'    => $deduction->fresh(),
            ]);

        } catch (ValidationException $e) {
            DB::rollBack();
            throw $e;

        } catch (Throwable $e) {
            DB::rollBack();
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Unable to update deduction.',
            ], 500);
        }
    }

    // =========================================================
    // 5. Delete deduction
    // =========================================================
    public function destroy($id)
    {
        try {
            DB::beginTransaction();

            $deduction = EmployeeDeductions::findOrFail($id);
            $deduction->delete();

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Deduction deleted successfully.',
            ]);
        } catch (Throwable $e) {
            DB::rollBack();
            report($e);
            return response()->json([
                'success' => false,
                'message' => 'Unable to delete deduction. Error: ' . $e->getMessage(),
            ], 500);
        }
    }

    // =========================================================
    // 6. Payment history (source of truth: employee_payroll_deductions)
    // =========================================================
    public function payments(Request $request)
    {
        $validated = $request->validate([
            'employee_deduction_id' => ['required', 'integer', 'exists:employee_deductions,id'],
            'page'                  => ['nullable', 'integer', 'min:1'],
            'per_page'              => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        try {
            $deductionId = (int) $validated['employee_deduction_id'];
            $page        = max(1, (int) ($validated['page'] ?? 1));
            $perPage     = max(1, min(50, (int) ($validated['per_page'] ?? 10)));

            $baseQuery = EmployeePayrollDeduction::query()
                ->from('employee_payroll_deductions as epd')
                ->leftJoin('employee_payroll as ep', 'ep.payroll_id', '=', 'epd.employee_payroll_id')
                ->leftJoin('payroll_period as pp', 'pp.period_id', '=', 'ep.period_id')
                ->leftJoin('deduction_types as dt', 'dt.id', '=', 'epd.deduction_type_id')
                ->leftJoin('users as u', 'u.user_id', '=', 'ep.entry_by')
                ->where('epd.employee_deduction_id', $deductionId);

            $total     = (clone $baseQuery)->count();
            $totalPaid = round((float) (clone $baseQuery)->sum('epd.amount'), 2);

            $payments = (clone $baseQuery)
                ->select([
                    'epd.id',
                    'epd.employee_payroll_id',
                    'epd.employee_deduction_id',
                    'epd.deduction_type_id',
                    'dt.title as deduction_type_title',
                    'epd.amount',
                    'pp.start_date',
                    'pp.end_date',
                    'ep.entry_by',
                    DB::raw('COALESCE(u.username, u.email) as entry_by_name'),
                    'epd.created_at',
                ])
                ->orderByDesc('pp.start_date')
                ->orderByDesc('epd.id')
                ->skip(($page - 1) * $perPage)
                ->take($perPage)
                ->get()
                ->map(fn ($row) => [
                    'id'                   => (int) $row->id,
                    'employee_payroll_id'  => (int) $row->employee_payroll_id,
                    'employee_deduction_id'=> (int) $row->employee_deduction_id,
                    'deduction_type_id'    => (int) $row->deduction_type_id,
                    'deduction_type_title' => $row->deduction_type_title ?? 'Other Deduction',
                    'amount'               => round((float) $row->amount, 2),
                    'start_date'           => $row->start_date ? substr((string) $row->start_date, 0, 10) : null,
                    'end_date'             => $row->end_date ? substr((string) $row->end_date, 0, 10) : null,
                    'entry_by'             => $row->entry_by ? (int) $row->entry_by : null,
                    'entry_by_name'        => $row->entry_by_name ?: ($row->entry_by ? "User #{$row->entry_by}" : '—'),
                    'created_at'           => $row->created_at?->toIso8601String(),
                ]);

            $lastPage = $total > 0 ? (int) ceil($total / $perPage) : 1;
            $from     = $total > 0 ? (($page - 1) * $perPage) + 1 : 0;
            $to       = $total > 0 ? min($page * $perPage, $total) : 0;

            return response()->json([
                'success'    => true,
                'data'       => $payments,
                'count'      => $total,
                'total_paid' => $totalPaid,
                'meta'       => [
                    'current_page' => $page,
                    'last_page'    => $lastPage,
                    'per_page'     => $perPage,
                    'total'        => $total,
                    'from'         => $from,
                    'to'           => $to,
                ],
            ]);
        } catch (Throwable $e) {
            report($e);
            return response()->json(['success' => false, 'message' => 'Unable to load payments.'], 500);
        }
    }
}