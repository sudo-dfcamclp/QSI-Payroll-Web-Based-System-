<?php

namespace App\Http\Controllers;

use App\Models\EmployeeMaster;
use App\Models\ClientMaster;
use App\Services\Payroll\EmployeeBatchImportService;
use App\Services\Payroll\EmployeeBatchExportService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Throwable;

class EmployeeBatchController extends Controller
{
    // =========================================================
    // GET /api/employee-batch/clients — ACTIVE ONLY
    // =========================================================
    public function getClients(Request $request)
    {
        try {
            $clients = ClientMaster::select('client_id', 'client_name')
                ->where('status', 'active')                     // 🆕
                ->orderBy('client_name')
                ->get();

            return response()->json([
                'success' => true,
                'clients' => $clients,
            ]);
        } catch (Throwable $e) {
            report($e);
            return response()->json(['success' => false, 'message' => 'Unable to load clients.'], 500);
        }
    }

    // =========================================================
    // GET /api/employee-batch/employees — ACTIVE CLIENTS ONLY
    // =========================================================
    public function getEmployees(Request $request)
    {
        try {
            $query = EmployeeMaster::query()
                ->with(['client:client_id,client_name', 'basicRates' => function ($q) {
                    $q->where('employee_status', 1)->latest('effective_date')->limit(1);
                }])
                ->where('status', 'active')
                ->whereNotIn('employment_status', ['T', 'W', 'X', 'Y', 'Z'])
                ->whereHas('client', function ($q) {               // 🆕
                    $q->where('status', 'active');
                });

            if ($request->filled('search')) {
                $search = trim($request->search);
                $query->where(function ($q) use ($search) {
                    $q->where('first_name', 'like', "%{$search}%")
                      ->orWhere('last_name', 'like', "%{$search}%")
                      ->orWhere('employee_num', 'like', "%{$search}%");
                });
            }

            if ($request->filled('client_id') && $request->client_id !== 'all') {
                $query->where('client_id', $request->client_id);
            }

            $page = max(1, (int) $request->input('page', 1));
            $perPage = max(1, min(100, (int) $request->input('per_page', 10)));

            $total = $query->count();
            $employees = $query->orderBy('last_name')->orderBy('first_name')
                ->skip(($page - 1) * $perPage)->take($perPage)
                ->get()
                ->map(function ($emp) {
                    return [
                        'emp_id'       => $emp->emp_id,
                        'employee_num' => $emp->employee_num,
                        'first_name'   => $emp->first_name,
                        'middle_name'  => $emp->middle_name,
                        'last_name'    => $emp->last_name,
                        'suffix_name'  => $emp->suffix_name,
                        'client'       => $emp->client,
                        'client_name'  => $emp->client?->client_name,
                        'basic_rates'  => $emp->basicRates,
                        'employment_status' => $emp->employment_status,
                    ];
                });

            return response()->json([
                'success'    => true,
                'employees'  => $employees,
                'pagination' => [
                    'current_page' => $page,
                    'last_page'    => (int) ceil($total / $perPage),
                    'total'        => $total,
                    'per_page'     => $perPage,
                    'from'         => $total ? (($page - 1) * $perPage) + 1 : 0,
                    'to'           => $total ? min($page * $perPage, $total) : 0,
                ],
            ]);
        } catch (Throwable $e) {
            report($e);
            return response()->json(['success' => false, 'message' => 'Unable to load employees.'], 500);
        }
    }

    // =========================================================
    // POST /api/employee-batch/review — ACTIVE CLIENTS ONLY
    // =========================================================
    public function getReviewEmployees(Request $request)
    {
        try {
            $ids = $request->input('ids', []);
            $page = max(1, (int) $request->input('page', 1));
            $perPage = 20;

            $query = EmployeeMaster::with(['client:client_id,client_name', 'basicRates' => function ($q) {
                $q->where('employee_status', 1)->latest('effective_date')->limit(1);
            }])
            ->whereIn('emp_id', $ids)
            ->whereHas('client', function ($q) {               // 🆕
                $q->where('status', 'active');
            })
            ->orderBy('last_name')->orderBy('first_name');

            $total = $query->count();
            $employees = $query->skip(($page - 1) * $perPage)->take($perPage)->get();

            return response()->json([
                'success'    => true,
                'employees'  => $employees,
                'pagination' => [
                    'current_page' => $page,
                    'last_page'    => (int) ceil($total / $perPage),
                    'total'        => $total,
                ],
            ]);
        } catch (Throwable $e) {
            report($e);
            return response()->json(['success' => false, 'message' => 'Unable to load review employees.'], 500);
        }
    }

    // =========================================================
    // POST /api/employee-batch/export
    // =========================================================
    public function export(Request $request, EmployeeBatchExportService $exportService)
    {
        try {
            $ids = array_map('intval', $request->input('ids', []));
            $columns = $request->input('columns', []);

            $spreadsheet = $exportService->generateSpreadsheet($ids, $columns);

            $filename = 'employee-information-' . now()->format('Ymd-His') . '.xlsx';
            $temp = tempnam(sys_get_temp_dir(), 'emp_export_');
            (new Xlsx($spreadsheet))->save($temp);

            return response()->download($temp, $filename, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ])->deleteFileAfterSend(true);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            report($e);
            return response()->json(['success' => false, 'message' => 'Export failed: ' . $e->getMessage()], 500);
        }
    }

    // =========================================================
    // POST /api/employee-batch/import — REJECT ARCHIVED CLIENTS
    // =========================================================
    public function import(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'file' => ['required', 'file', 'mimes:xlsx,xls,csv', 'max:10240'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Please upload a valid Excel or CSV file (max 10MB).',
                'errors'  => $validator->errors(),
            ], 422);
        }

        try {
            $file = $request->file('file');
            $spreadsheet = IOFactory::load($file->getRealPath());
            $sheet = $spreadsheet->getActiveSheet();
            $rows = $sheet->toArray(null, true, true, true);

            if (empty($rows)) {
                return response()->json(['success' => false, 'message' => 'The file is empty.'], 422);
            }

            // Find header row
            $headerRowIndex = null;
            $headerMap = [];

            foreach ($rows as $idx => $row) {
                $normalized = array_map(fn($v) => strtolower(trim((string) $v)), array_values($row));
                if (in_array('client id', $normalized) || in_array('first name', $normalized)) {
                    $headerRowIndex = $idx;
                    $headerMap = $normalized;
                    break;
                }
            }

            if ($headerRowIndex === null) {
                return response()->json([
                    'success' => false,
                    'message' => 'Header row not found. Please use the downloaded template.',
                ], 422);
            }

            $headerKeyMap = [
                'client id'          => 'client_id',
                'client name'        => 'client_name',
                'employee number'    => 'employee_num',
                'last name'          => 'last_name',
                'first name'         => 'first_name',
                'middle name'        => 'middle_name',
                'suffix'             => 'suffix_name',
                'nickname'           => 'nickname',
                'birth date'         => 'birth_date',
                'birth place'        => 'birth_place',
                'citizenship'        => 'citizenship',
                'gender'             => 'gender',
                'civil status'       => 'civil_status',
                'religion'           => 'religion',
                'house number'       => 'house_no',
                'street'             => 'street',
                'barangay'           => 'barangay',
                'district'           => 'district',
                'city'               => 'city',
                'town'               => 'town',
                'contact'            => 'contact',
                'phone'              => 'phone',
                'sss number'         => 'sss_no',
                'philhealth number'  => 'philhealth_no',
                'pag-ibig number'    => 'pagibig_no',
                'tin number'         => 'tin_no',
                'employment status'  => 'employment_status',
                'position'           => 'position',
                'branch'             => 'branch',
                'department'         => 'department',
                'start contract'     => 'start_contract',
                'end contract'       => 'end_contract',
                'date hired'         => 'date_hired',
                'rate basis'         => 'rate_basis',
                'daily rate'         => 'daily_rate',
                'monthly rate'       => 'monthly_rate',
                'hourly rate'        => 'hourly_rate',
                'account number'     => 'account_no',
                'agency'             => 'agency',
                'agency fee'         => 'agency_fee',
                'remarks'            => 'remarks',
            ];

            $columnIndexToKey = [];
            foreach ($headerMap as $colIndex => $label) {
                $clean = trim(str_replace('*', '', $label));
                if (isset($headerKeyMap[$clean])) {
                    $columnIndexToKey[$colIndex] = $headerKeyMap[$clean];
                }
            }

            $colLetters = [];
            foreach (array_keys($columnIndexToKey) as $idx) {
                $colLetters[$idx] = chr(65 + $idx);
            }

            $imported = 0;
            $skipped  = 0;
            $errors   = [];

            DB::beginTransaction();

            foreach ($rows as $rowIndex => $row) {
                if ($rowIndex <= $headerRowIndex) continue;

                if (empty(array_filter(array_values($row), fn($v) => $v !== null && $v !== ''))) {
                    continue;
                }

                $record = [];
                foreach ($columnIndexToKey as $colIdx => $key) {
                    $letter = $colLetters[$colIdx];
                    $record[$key] = $row[$letter] ?? null;
                }

                $clientId   = isset($record['client_id']) ? trim((string) $record['client_id']) : '';
                $firstName  = isset($record['first_name']) ? trim((string) $record['first_name']) : '';
                $lastName   = isset($record['last_name']) ? trim((string) $record['last_name']) : '';

                if ($firstName === '' || $lastName === '') {
                    $skipped++;
                    $errors[] = "Row " . ($rowIndex + 1) . ": Missing First Name or Last Name.";
                    continue;
                }

                if ($clientId === '') {
                    $skipped++;
                    $errors[] = "Row " . ($rowIndex + 1) . ": Missing Client ID.";
                    continue;
                }

                // 🆕 Client must exist AND be active
                $client = ClientMaster::find($clientId);
                if (!$client) {
                    $skipped++;
                    $errors[] = "Row " . ($rowIndex + 1) . ": Client ID {$clientId} not found.";
                    continue;
                }
                if ($client->status !== 'active') {
                    $skipped++;
                    $errors[] = "Row " . ($rowIndex + 1) . ": Client #{$clientId} ({$client->client_name}) is archived. Cannot import.";
                    continue;
                }

                // Duplicate check
                $employeeNum = isset($record['employee_num']) ? trim((string) $record['employee_num']) : '';
                if ($employeeNum !== '' && EmployeeMaster::where('employee_num', $employeeNum)->exists()) {
                    $skipped++;
                    $errors[] = "Row " . ($rowIndex + 1) . ": Employee #{$employeeNum} already exists.";
                    continue;
                }

                $payload = [
                    'client_id'         => $clientId,
                    'employee_num'      => $employeeNum ?: null,
                    'last_name'         => $lastName,
                    'first_name'        => $firstName,
                    'middle_name'       => $record['middle_name'] ?? null,
                    'suffix_name'       => $record['suffix_name'] ?? null,
                    'nickname'          => $record['nickname'] ?? null,
                    'birth_date'        => $record['birth_date'] ?? null,
                    'birth_place'       => $record['birth_place'] ?? null,
                    'citizenship'       => $record['citizenship'] ?? null,
                    'gender'            => $record['gender'] ?? null,
                    'civil_status'      => $record['civil_status'] ?? null,
                    'religion'          => $record['religion'] ?? null,
                    'house_no'          => $record['house_no'] ?? null,
                    'street'            => $record['street'] ?? null,
                    'barangay'          => $record['barangay'] ?? null,
                    'district'          => $record['district'] ?? null,
                    'city'              => $record['city'] ?? null,
                    'town'              => $record['town'] ?? null,
                    'contact'           => $record['contact'] ?? null,
                    'phone'             => $record['phone'] ?? null,
                    'sss_no'            => $record['sss_no'] ?? null,
                    'philhealth_no'     => $record['philhealth_no'] ?? null,
                    'pagibig_no'        => $record['pagibig_no'] ?? null,
                    'tin_no'            => $record['tin_no'] ?? null,
                    'employment_status' => $record['employment_status'] ?? 'C',
                    'position'          => $record['position'] ?? null,
                    'branch'            => $record['branch'] ?? null,
                    'department'        => $record['department'] ?? null,
                    'start_contract'    => $record['start_contract'] ?? null,
                    'end_contract'      => $record['end_contract'] ?? null,
                    'date_hired'        => $record['date_hired'] ?? null,
                    'rate_basis'        => $record['rate_basis'] ?? null,
                    'account_no'        => $record['account_no'] ?? null,
                    'agency'            => $record['agency'] ?? null,
                    'agency_fee'        => $record['agency_fee'] ?? null,
                    'remarks'           => $record['remarks'] ?? null,
                    'status'            => 'active',
                ];

                $payload = array_filter($payload, fn($v) => $v !== null && $v !== '');

                try {
                    $employee = EmployeeMaster::create($payload);

                    if (
                        !empty($record['rate_basis']) ||
                        !empty($record['daily_rate']) ||
                        !empty($record['monthly_rate']) ||
                        !empty($record['hourly_rate'])
                    ) {
                        $employee->basicRates()->create([
                            'rate_basis'      => $record['rate_basis'] ?? 'Daily',
                            'daily_rate'      => $record['daily_rate'] ?? null,
                            'monthly_rate'    => $record['monthly_rate'] ?? null,
                            'hourly_rate'     => $record['hourly_rate'] ?? null,
                            'effective_date'  => now()->format('Y-m-d'),
                            'employee_status' => 1,
                        ]);
                    }

                    $imported++;
                } catch (Throwable $e) {
                    $skipped++;
                    $errors[] = "Row " . ($rowIndex + 1) . ": " . $e->getMessage();
                }
            }

            DB::commit();

            return response()->json([
                'success'  => true,
                'message'  => "Import finished. Imported: {$imported}, Skipped: {$skipped}.",
                'imported' => $imported,
                'skipped'  => $skipped,
                'errors'   => array_slice($errors, 0, 50),
            ]);

        } catch (Throwable $e) {
            DB::rollBack();
            report($e);
            return response()->json(['success' => false, 'message' => 'Import failed: ' . $e->getMessage()], 500);
        }
    }

    // =========================================================
    // GET /api/employee-batch/import/template — ACTIVE CLIENTS ONLY
    // =========================================================
    public function template(Request $request, EmployeeBatchImportService $importService)
    {
        try {
            $clientIds = [];
            $rawClientIds = $request->input('client_ids');

            if (is_array($rawClientIds)) {
                $clientIds = array_map('intval', $rawClientIds);
            } elseif (is_string($rawClientIds) && $rawClientIds !== '') {
                $clientIds = array_map('intval', explode(',', $rawClientIds));
            }

            $clientIds = array_values(array_filter($clientIds, fn($id) => $id > 0));

            // 🆕 Reject if any selected client is archived
            if (!empty($clientIds)) {
                $archived = ClientMaster::whereIn('client_id', $clientIds)
                    ->where('status', '!=', 'active')
                    ->pluck('client_name', 'client_id');

                if ($archived->isNotEmpty()) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Cannot include archived client(s): ' .
                            $archived->values()->implode(', '),
                    ], 422);
                }
            }

            $spreadsheet = $importService->generateTemplate($clientIds);

            $filename = 'employee-import-template-' . now()->format('Ymd-His') . '.xlsx';
            if (!empty($clientIds)) {
                $clientNames = ClientMaster::whereIn('client_id', $clientIds)
                    ->pluck('client_name')
                    ->map(fn($n) => preg_replace('/[^A-Za-z0-9]+/', '_', $n))
                    ->implode('-');
                if ($clientNames) {
                    $filename = 'employee-import-' . substr($clientNames, 0, 60) . '-' . now()->format('Ymd-His') . '.xlsx';
                }
            }

            $temp = tempnam(sys_get_temp_dir(), 'emp_template_');
            (new Xlsx($spreadsheet))->save($temp);

            return response()->download($temp, $filename, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ])->deleteFileAfterSend(true);

        } catch (Throwable $e) {
            report($e);
            return response()->json(['success' => false, 'message' => 'Template failed: ' . $e->getMessage()], 500);
        }
    }
}