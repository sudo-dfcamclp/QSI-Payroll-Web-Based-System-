<?php
namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\ClientMaster;
use App\Models\EmployeeBasicRate;
use App\Models\EmployeeMaster;
use App\Models\EmploymentHistory;
use App\Services\Dashboard\PayrollDashboardService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class EmployeeMasterController extends Controller
{
    private const EMPLOYMENT_STATUSES = [
        'A' => 'A - Absorb by Client',
        'B' => 'B - Project Based',
        'C' => 'C - Contractual',
        'P' => 'P - Probationary',
        'R' => 'R - Regular',
        'T' => 'T - Terminated',
        'W' => 'W - AWOL',
        'X' => 'X - Resigned',
        'Y' => 'Y - Early EOC',
        'Z' => 'Z - End of Contract',
    ];

    private const INACTIVE_EMPLOYMENT_STATUSES = ['T', 'W', 'X', 'Y', 'Z'];

    public function employmentStatuses()
    {
        $data = [];
        foreach (self::EMPLOYMENT_STATUSES as $code => $label) {
            $data[] = [
                'code' => $code,
                'label' => $label,
                'is_active' => !in_array($code, self::INACTIVE_EMPLOYMENT_STATUSES, true),
            ];
        }
        return response()->json(['data' => $data]);
    }

    public function search(Request $request)
    {
        $search = trim((string) $request->input('q', ''));
        $sort = $request->input('sort', 'name');
        $direction = strtolower($request->input('direction', 'asc'));
        $status = strtolower($request->input('status', 'active'));
        $allowedSorts = ['name', 'latest', 'oldest', 'letter'];
        if (!in_array($sort, $allowedSorts, true)) $sort = 'name';
        if (!in_array($direction, ['asc', 'desc'], true)) $direction = 'asc';
        if (!in_array($status, ['active', 'archive'], true)) $status = 'active';

        $tokens = preg_split('/\s+/', $search, -1, PREG_SPLIT_NO_EMPTY);

        $employees = EmployeeMaster::with('client')
            ->where('status', $status)
            ->when(!empty($tokens), function ($query) use ($tokens) {
                foreach ($tokens as $token) {
                    $query->where(function ($query) use ($token) {
                        $query->where('emp_id', 'like', "%{$token}%")
                            ->orWhere('employee_num', 'like', "%{$token}%")
                            ->orWhere('first_name', 'like', "%{$token}%")
                            ->orWhere('last_name', 'like', "%{$token}%")
                            ->orWhere('middle_name', 'like', "%{$token}%")
                            ->orWhere('nickname', 'like', "%{$token}%")
                            ->orWhere('suffix_name', 'like', "%{$token}%")
                            ->orWhere('badge_no', 'like', "%{$token}%")
                            ->orWhere('contact_no', 'like', "%{$token}%")
                            ->orWhere('phone', 'like', "%{$token}%")
                            ->orWhere('account_no', 'like', "%{$token}%")
                            ->orWhere('employment_status', 'like', "%{$token}%")
                            ->orWhere('position', 'like', "%{$token}%")
                            ->orWhere('sss_no', 'like', "%{$token}%")
                            ->orWhere('philhealth_no', 'like', "%{$token}%")
                            ->orWhere('pagibig_no', 'like', "%{$token}%")
                            ->orWhere('tin_no', 'like', "%{$token}%")
                            ->orWhereHas('client', function ($clientQuery) use ($token) {
                                $clientQuery->where('client_name', 'like', "%{$token}%");
                            });
                    });
                }
            });

        if ($sort === 'latest') {
            $employees->orderByDesc('date_hired')->orderByDesc('emp_id');
        } elseif ($sort === 'oldest') {
            $employees->orderBy('date_hired', 'asc')->orderBy('emp_id', 'asc');
        } elseif ($sort === 'letter') {
            $employees->orderBy('last_name', $direction)->orderBy('first_name', $direction)->orderBy('middle_name', $direction)->orderBy('suffix_name', $direction)->orderBy('emp_id', 'asc');
        } else {
            $employees->orderBy('last_name', 'asc')->orderBy('first_name', 'asc')->orderBy('middle_name', 'asc')->orderBy('suffix_name', 'asc')->orderBy('emp_id', 'asc');
        }

        $employees = $employees->paginate(20);

        $employees->getCollection()->transform(function ($employee) {
            return [
                'emp_id' => $employee->emp_id,
                'employee_num' => $employee->employee_num,
                'first_name' => $employee->first_name,
                'middle_name' => $employee->middle_name,
                'last_name' => $employee->last_name,
                'suffix_name' => $employee->suffix_name,
                'nickname' => $employee->nickname,
                'client_id' => $employee->client_id,
                'client_name' => $employee->client?->client_name,
                'badge_no' => $employee->badge_no,
                'contact_no' => $employee->contact_no,
                'employment_status' => $employee->employment_status,
                'status' => $employee->status,
                'date_hired' => $employee->date_hired,
                'date_resigned' => $employee->date_resigned,
            ];
        });

        return response()->json([
            'data' => $employees->items(),
            'pagination' => [
                'current_page' => $employees->currentPage(),
                'last_page' => $employees->lastPage(),
                'per_page' => $employees->perPage(),
                'total' => $employees->total(),
                'from' => $employees->firstItem(),
                'to' => $employees->lastItem(),
            ],
        ]);
    }

    public function archive($emp_id)
    {
        $employee = EmployeeMaster::findOrFail($emp_id);
        $newStatus = $employee->status === 'archive' ? 'active' : 'archive';
        $employee->update(['status' => $newStatus]);
        return response()->json([
            'success' => true,
            'status' => $newStatus,
            'message' => $newStatus === 'archive' ? 'Employee archived successfully.' : 'Employee recovered successfully.',
        ]);
    }

    public function togglePayrollEnrollment(Request $request, $emp_id)
    {
        $validated = $request->validate([
            'employee_status' => ['required', 'integer', 'in:0,1'],
        ]);

        $employee = EmployeeMaster::findOrFail($emp_id);
        $newStatus = (int) $validated['employee_status'];

        $employmentStatus = strtoupper(trim((string) ($employee->employment_status ?? '')));
        if (
            $newStatus === 1
            && ($employmentStatus === '' || in_array($employmentStatus, self::INACTIVE_EMPLOYMENT_STATUSES, true))
        ) {
            throw ValidationException::withMessages([
                'employee_status' => 'Cannot enroll employee in payroll while employment status is inactive (T, W, X, Y, Z) or unset.',
            ]);
        }

        $latestRate = $employee->basicRates()->latest('rate_id')->first();
        if (!$latestRate) {
            throw ValidationException::withMessages([
                'employee_status' => 'Employee has no basic rate record yet. Please add a rate first.',
            ]);
        }

        $oldStatus = $employee->basicRates()->where('employee_status', 1)->exists() ? 1 : 0;

        DB::transaction(function () use ($employee, $latestRate, $oldStatus, $newStatus) {
            EmployeeBasicRate::where('emp_id', $employee->emp_id)
                ->update(['employee_status' => 0]);

            if ($newStatus === 1) {
                $latestRate->update(['employee_status' => 1]);
            }

            if ($oldStatus !== $newStatus) {
                $name = trim(($employee->first_name ?? '') . ' ' . ($employee->last_name ?? ''));
                $label = $newStatus === 1 ? 'Enrolled' : 'Unenrolled';

                AuditLog::record(
                    action: 'updated',
                    model: 'EmployeeBasicRate',
                    modelId: $latestRate->rate_id,
                    description: "Employee '{$name}' payroll status changed to {$label}",
                    oldValues: ['employee_status' => $oldStatus],
                    newValues: ['employee_status' => $newStatus],
                );
            }
        });

        PayrollDashboardService::invalidatePendingEmployeesCache();

        return response()->json([
            'success' => true,
            'employee_status' => $newStatus,
            'message' => $newStatus === 1
                ? 'Employee enrolled in payroll.'
                : 'Employee unenrolled from payroll.',
        ]);
    }

    public function clients(Request $request)
    {
        $search = trim((string) $request->input('q', ''));
        $clients = ClientMaster::query()->with('payrollConfig')->select(['client_id', 'client_name'])->where('status', 'active')->when($search !== '', function ($query) use ($search) {
            $query->where('client_name', 'like', "%{$search}%");
        })->orderBy('client_name')->limit(20)->get();

        $clients->transform(function ($client) {
            $config = $client->payrollConfig;
            return [
                'client_id' => $client->client_id,
                'client_name' => $client->client_name,
                'payroll_config' => $config ? [
                    'hours_per_day' => $config->hours_per_day,
                    'working_days_per_month' => $config->working_days_per_month,
                    'working_days_per_year' => $config->working_days_per_year,
                ] : null,
            ];
        });

        return response()->json(['data' => $clients]);
    }

    public function show($emp_id)
    {
        $employee = EmployeeMaster::with(['client', 'basicRates'])->findOrFail($emp_id);
        return response()->json(['data' => $this->formatEmployee($employee)]);
    }

    public function employmentHistory(Request $request, $emp_id)
    {
        EmployeeMaster::findOrFail($emp_id);

        $perPage = max(1, min(10, (int) $request->input('per_page', 10)));

        $histories = EmploymentHistory::query()
            ->with([
                'client:client_id,client_name',
                'entryBy:user_id,username,email',
            ])
            ->where('emp_id', $emp_id)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($perPage);

        $histories->getCollection()->transform(function (EmploymentHistory $history) {
            return [
                'id'                   => $history->id,
                'emp_id'               => $history->emp_id,
                'client_id'            => $history->client_id,
                'client_name'          => $history->client_name ?: ($history->client?->client_name ?? '—'),
                'position'             => $history->position,
                'start_contract'       => $history->start_contract?->format('Y-m-d'),
                'end_contract'         => $history->end_contract?->format('Y-m-d'),
                'entry_by'             => $history->entry_by,
                'entry_by_name'        => $history->entryBy?->username
                    ?? $history->entryBy?->email
                    ?? ($history->entry_by ? "User #{$history->entry_by}" : '—'),
                'created_at'           => $history->created_at?->toIso8601String(),
                'created_at_formatted' => $history->created_at?->format('M d, Y h:i A'),
            ];
        });

        return response()->json([
            'success' => true,
            'data'    => $histories->items(),
            'pagination' => [
                'current_page' => $histories->currentPage(),
                'last_page'    => $histories->lastPage(),
                'per_page'     => $histories->perPage(),
                'total'        => $histories->total(),
                'from'         => $histories->firstItem() ?? 0,
                'to'           => $histories->lastItem() ?? 0,
            ],
        ]);
    }

    public function store(Request $request)
    {
        $validated = $this->validateEmployee($request);
        $validated['status'] = $validated['status'] ?? 'active';
        $rate = $this->computeRates($this->validateRate($request), $validated['client_id'] ?? null);

        // 🔑 I-unset muna para hindi ma-overwrite ng null
        unset($validated['profile_photo']);

        if ($request->hasFile('profile_photo')) {
            $validated['profile_photo'] = $request->file('profile_photo')->store('employee-profile', 'public');
        }

        $statusCode = strtoupper(trim((string) ($validated['employment_status'] ?? '')));
        $rate['employee_status'] = ($statusCode === '' || !in_array($statusCode, self::INACTIVE_EMPLOYMENT_STATUSES, true))
            ? 1
            : 0;
        $rate['effective_date'] = $rate['effective_date'] ?? now()->toDateString();

        $employee = DB::transaction(function () use ($validated, $rate) {
            $employee = EmployeeMaster::create($validated);
            $rate['emp_id'] = $employee->emp_id;
            EmployeeBasicRate::create($rate);

            if ($employee->client_id) {
                $clientName = ClientMaster::where('client_id', $employee->client_id)->value('client_name') ?? '';
                EmploymentHistory::create([
                    'emp_id'         => $employee->emp_id,
                    'client_id'      => $employee->client_id,
                    'client_name'    => $clientName,
                    'position'       => $employee->position,
                    'start_contract' => $employee->start_contract,
                    'end_contract'   => $employee->end_contract,
                    'entry_by'       => Auth::id(),
                ]);
            }

            return $employee;
        });

        PayrollDashboardService::invalidatePendingEmployeesCache();

        $employee->load(['client', 'basicRates']);
        return response()->json(['message' => 'Employee created successfully.', 'data' => $this->formatEmployee($employee)], 201);
    }

    public function update(Request $request, $emp_id)
    {
        $employee = EmployeeMaster::findOrFail($emp_id);
        $validated = $this->validateEmployee($request);
        $rate = $this->computeRates($this->validateRate($request), $validated['client_id'] ?? null);

        // 🔑 I-unset muna para hindi ma-overwrite ng null ang existing path
        unset($validated['profile_photo']);

        if ($request->hasFile('profile_photo')) {
            if ($employee->profile_photo) {
                Storage::disk('public')->delete($employee->profile_photo);
            }
            $validated['profile_photo'] = $request->file('profile_photo')->store('employee-profile', 'public');
        }

        $previousClientId = $employee->client_id;
        $previousPosition = $employee->position;
        $previousStart = $employee->start_contract?->format('Y-m-d');
        $previousEnd = $employee->end_contract?->format('Y-m-d');

        DB::transaction(function () use ($employee, $validated, $rate, $previousClientId, $previousPosition, $previousStart, $previousEnd) {
            $employee->update($validated);
            $employeeRate = $employee->basicRates()->latest('rate_id')->first();
            if ($employeeRate) {
                $employeeRate->update($rate);
            } else {
                $rate['emp_id'] = $employee->emp_id;
                EmployeeBasicRate::create($rate);
            }

            $newStart = $employee->start_contract?->format('Y-m-d');
            $newEnd = $employee->end_contract?->format('Y-m-d');
            $historyChanged = (string) $previousClientId !== (string) $employee->client_id
                || (string) $previousPosition !== (string) $employee->position
                || (string) $previousStart !== (string) $newStart
                || (string) $previousEnd !== (string) $newEnd;

            if ($historyChanged && $employee->client_id) {
                $clientName = ClientMaster::where('client_id', $employee->client_id)->value('client_name') ?? '';
                EmploymentHistory::create([
                    'emp_id'         => $employee->emp_id,
                    'client_id'      => $employee->client_id,
                    'client_name'    => $clientName,
                    'position'       => $employee->position,
                    'start_contract' => $employee->start_contract,
                    'end_contract'   => $employee->end_contract,
                    'entry_by'       => Auth::id(),
                ]);
            }
        });

        $employee->refresh();
        $employee->load(['client', 'basicRates']);
        return response()->json(['message' => 'Employee updated successfully.', 'data' => $this->formatEmployee($employee)]);
    }

    private function formatEmployee(EmployeeMaster $employee): array
    {
        $data = $employee->toArray();
        $rate = $employee->basicRates()->latest('rate_id')->first();
        $data['rate_basis'] = $rate?->rate_basis;
        $data['hourly_rate'] = $rate?->hourly_rate;
        $data['daily_rate'] = $rate?->daily_rate;
        $data['monthly_rate'] = $rate?->monthly_rate;
        $data['employee_status'] = $employee->basicRates()->where('employee_status', 1)->exists() ? 1 : 0;
        $data['effective_date'] = $rate?->effective_date?->format('Y-m-d');
        $data['end_date'] = $rate?->end_date?->format('Y-m-d');

        $config = $employee->client_id ? DB::table('client_payroll_config')->where('client_id', $employee->client_id)->first() : null;
        $data['payroll_config'] = $config ? [
            'hours_per_day' => $config->hours_per_day,
            'working_days_per_month' => $config->working_days_per_month,
            'working_days_per_year' => $config->working_days_per_year,
        ] : null;

        $photoPath = $employee->profile_photo ? ltrim($employee->profile_photo, '/') : '';
        $data['profile_photo_url'] = ($photoPath !== '' && Storage::disk('public')->exists($photoPath))
            ? asset('storage/' . $photoPath)
            : null;
        $data['client_name'] = $employee->client?->client_name;
        $data['status'] = $employee->status ?? 'active';

        $statusCode = strtoupper(trim((string) ($employee->employment_status ?? '')));
        $data['employment_status_label'] = self::EMPLOYMENT_STATUSES[$statusCode] ?? $statusCode;

        return $data;
    }

    private function computeRates(array $rate, $clientId): array
    {
        $basis = $rate['rate_basis'] ?? '';

        if ($basis === '') {
            throw ValidationException::withMessages(['rate_basis' => 'Please select a rate basis.']);
        }

        if (!$clientId) {
            throw ValidationException::withMessages(['client_id' => 'Assign a client with payroll config before entering a rate.']);
        }

        $config = DB::table('client_payroll_config')->where('client_id', $clientId)->first();

        if (!$config) {
            throw ValidationException::withMessages(['client_id' => 'Assign a client with payroll config before entering a rate.']);
        }

        $hoursPerDay = (float) $config->hours_per_day;
        $workingDaysPerMonth = (float) $config->working_days_per_month;
        $workingDaysPerYear = (float) $config->working_days_per_year;

        if ($hoursPerDay <= 0 || $workingDaysPerMonth <= 0 || $workingDaysPerYear <= 0) {
            throw ValidationException::withMessages(['client_id' => 'The selected client payroll configuration has invalid working hours or working days.']);
        }

        $hourlyRate = $rate['hourly_rate'] !== '' ? (float) $rate['hourly_rate'] : null;
        $dailyRate = $rate['daily_rate'] !== '' ? (float) $rate['daily_rate'] : null;
        $monthlyRate = $rate['monthly_rate'] !== '' ? (float) $rate['monthly_rate'] : null;

        switch (strtolower($basis)) {
            case 'hourly':
                if ($hourlyRate === null || $hourlyRate <= 0) {
                    throw ValidationException::withMessages(['hourly_rate' => 'Please enter a valid hourly rate.']);
                }
                $dailyRate = $hourlyRate * $hoursPerDay;
                $monthlyRate = $hourlyRate * $hoursPerDay * $workingDaysPerMonth;
                break;

            case 'daily':
                if ($dailyRate === null || $dailyRate <= 0) {
                    throw ValidationException::withMessages(['daily_rate' => 'Please enter a valid daily rate.']);
                }
                $hourlyRate = $dailyRate / $hoursPerDay;
                $monthlyRate = $dailyRate * $workingDaysPerMonth;
                break;

            case 'monthly':
                if ($monthlyRate === null || $monthlyRate <= 0) {
                    throw ValidationException::withMessages(['monthly_rate' => 'Please enter a valid monthly rate.']);
                }
                $dailyRate = ($monthlyRate * 12) / $workingDaysPerYear;
                $hourlyRate = $dailyRate / $hoursPerDay;
                break;

            default:
                throw ValidationException::withMessages(['rate_basis' => 'Invalid rate basis.']);
        }

        $rate['hourly_rate'] = round($hourlyRate, 2);
        $rate['daily_rate'] = round($dailyRate, 2);
        $rate['monthly_rate'] = round($monthlyRate, 2);
        return $rate;
    }

    private function validateEmployee(Request $request)
    {
        return $request->validate([
            'client_id' => ['nullable', 'integer', 'exists:client_master,client_id'],
            'status' => ['nullable', 'string', 'in:active,archive'],
            'contact_no' => ['nullable', 'string', 'max:50'],
            'badge_no' => ['nullable', 'string', 'max:50'],
            'nickname' => ['nullable', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'first_name' => ['required', 'string', 'max:100'],
            'middle_name' => ['nullable', 'string', 'max:100'],
            'suffix_name' => ['nullable', 'string', 'max:50'],
            'birth_date' => ['nullable', 'date'],
            'birth_place' => ['nullable', 'string', 'max:255'],
            'citizenship' => ['nullable', 'string', 'max:100'],
            'gender' => ['nullable', 'string', 'max:50'],
            'civil_status' => ['nullable', 'string', 'max:50'],
            'weight' => ['nullable', 'numeric'],
            'height' => ['nullable', 'numeric'],
            'religion' => ['nullable', 'string', 'max:100'],
            'house_no' => ['nullable', 'string', 'max:50'],
            'street' => ['nullable', 'string', 'max:150'],
            'barangay' => ['nullable', 'string', 'max:150'],
            'district' => ['nullable', 'string', 'max:150'],
            'city' => ['nullable', 'string', 'max:150'],
            'town' => ['nullable', 'string', 'max:150'],
            'contact' => ['nullable', 'string', 'max:100'],
            'phone' => ['nullable', 'string', 'max:50'],
            'primary_education' => ['nullable', 'string', 'max:255'],
            'secondary_education' => ['nullable', 'string', 'max:255'],
            'college' => ['nullable', 'string', 'max:255'],
            'degree' => ['nullable', 'string', 'max:255'],
            'major' => ['nullable', 'string', 'max:255'],
            'post_grad' => ['nullable', 'string', 'max:255'],
            'course' => ['nullable', 'string', 'max:255'],
            'sss_no' => ['nullable', 'string', 'max:50'],
            'philhealth_no' => ['nullable', 'string', 'max:50'],
            'pagibig_no' => ['nullable', 'string', 'max:50'],
            'tin_no' => ['nullable', 'string', 'max:50'],
            'employment_status' => ['nullable', 'string', 'max:10', Rule::in(array_keys(self::EMPLOYMENT_STATUSES))],
            'remarks' => ['nullable', 'string'],
            'position' => ['nullable', 'string', 'max:150'],
            'branch' => ['nullable', 'string', 'max:150'],
            'department' => ['nullable', 'string', 'max:150'],
            'date_hired' => ['nullable', 'date'],
            'date_resigned' => ['nullable', 'date'],
            'start_contract' => ['nullable', 'date'],
            'end_contract' => ['nullable', 'date'],
            'month_no' => ['nullable', 'integer'],
            'date_reg' => ['nullable', 'date'],
            'date_prob' => ['nullable', 'date'],
            'insurance_no' => ['nullable', 'string', 'max:100'],
            'agency_fee' => ['nullable', 'numeric'],
            'account_no' => ['nullable', 'string', 'max:100'],
            'expanded_tax' => ['nullable', 'numeric'],
            'allowance' => ['nullable', 'numeric'],
            'profile_photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ]);
    }

    private function validateRate(Request $request)
    {
        return $request->validate([
            'rate_basis' => ['required', 'string', 'in:Daily,Monthly,Hourly'],
            'hourly_rate' => ['nullable', 'numeric', 'min:0'],
            'daily_rate' => ['nullable', 'numeric', 'min:0'],
            'monthly_rate' => ['nullable', 'numeric', 'min:0'],
        ]);
    }
}