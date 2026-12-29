<?php

namespace App\Http\Controllers;

use App\Models\EmployeeMaster;
use App\Models\ClientMaster;
use App\Services\Payroll\EmployeeBatchImportService;
use App\Services\Payroll\EmployeeBatchExportService;
use App\Services\Payroll\EmployeeEligibilityService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Throwable;

class EmployeeBatchController extends Controller
{
    public function __construct(
        private EmployeeEligibilityService $eligibility
    ) {}
    // =========================================================
    // ✅ Dropdown normalization maps — accepts codes, labels, short forms
    // =========================================================

    private const EMPLOYMENT_STATUS_MAP = [
        'a' => 'A', 'b' => 'B', 'c' => 'C', 'p' => 'P', 'r' => 'R',
        't' => 'T', 'w' => 'W', 'x' => 'X', 'y' => 'Y', 'z' => 'Z',
        'a - absorb by client' => 'A',
        'b - project based'    => 'B',
        'c - contractual'      => 'C',
        'p - probationary'     => 'P',
        'r - regular'          => 'R',
        't - terminated'       => 'T',
        'w - awol'             => 'W',
        'x - resigned'         => 'X',
        'y - early eoc'        => 'Y',
        'z - end of contract'  => 'Z',
        'absorb by client'     => 'A',
        'project based'        => 'B',
        'contractual'          => 'C',
        'probationary'         => 'P',
        'regular'              => 'R',
        'terminated'           => 'T',
        'awol'                 => 'W',
        'resigned'             => 'X',
        'early eoc'            => 'Y',
        'end of contract'      => 'Z',
    ];

    private const GENDER_MAP = [
        'male'   => 'male',
        'm'      => 'male',
        'female' => 'female',
        'f'      => 'female',
    ];

    private const CIVIL_STATUS_MAP = [
        'single'   => 'single',
        's'        => 'single',
        'married'  => 'married',
        'm'        => 'married',
        'widowed'  => 'widowed',
        'w'        => 'widowed',
        'divorced' => 'divorced',
        'd'        => 'divorced',
    ];

    private const RATE_BASIS_MAP = [
        'daily'   => 'Daily',
        'd'       => 'Daily',
        'monthly' => 'Monthly',
        'm'       => 'Monthly',
        'hourly'  => 'Hourly',
        'h'       => 'Hourly',
    ];

    // =========================================================
    // GET /api/employee-batch/clients — ACTIVE ONLY
    // =========================================================
    public function getClients(Request $request)
    {
        try {
            $clients = ClientMaster::select('client_id', 'client_name')
                ->where('status', 'active')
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
                    $this->eligibility->applyActiveBasicRateConstraint($q, 'effective_date')->limit(1);
                }]);

            $this->eligibility->applyEligibility($query, [
                'active_record'            => true,
                'active_employment_status' => true,
                'active_client'            => true,
                'payroll_enrolled'         => false,
                'client'                   => ($request->filled('client_id') && $request->client_id !== 'all')
                    ? $request->client_id
                    : null,
                'include_legacy_client'    => false,
            ]);

            if ($request->filled('search')) {
                $search = trim($request->search);
                $query->where(function ($q) use ($search) {
                    $q->where('first_name', 'like', "%{$search}%")
                      ->orWhere('last_name', 'like', "%{$search}%")
                      ->orWhere('employee_num', 'like', "%{$search}%");
                });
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
                $this->eligibility->applyActiveBasicRateConstraint($q, 'effective_date')->limit(1);
            }])
            ->whereIn('emp_id', $ids);

            $this->eligibility->applyActiveClientScope($query)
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
    // POST /api/employee-batch/import — REFUSE IF ANY INVALID
    // =========================================================
    public function import(Request $request, EmployeeBatchImportService $importService)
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

            // Header key map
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
                'agency fee'         => 'agency_fee',
                'remarks'            => 'remarks',
            ];

            // Find header row
            $headerRowIndex = null;
            $headerMap = [];
            $headerRowDebug = [];

            foreach ($rows as $idx => $row) {
                $normalized = array_map(fn($v) => strtolower(trim((string) $v)), array_values($row));

                $matched = 0;
                foreach ($normalized as $label) {
                    $clean = trim(str_replace('*', '', $label));
                    if (isset($headerKeyMap[$clean])) {
                        $matched++;
                    }
                }

                if ($matched >= 2) {
                    $headerRowIndex = $idx;
                    $headerMap = $normalized;
                    break;
                }

                if (count($headerRowDebug) < 5) {
                    $headerRowDebug[] = [
                        'row'    => $idx,
                        'values' => array_slice($normalized, 0, 5),
                    ];
                }
            }

            if ($headerRowIndex === null) {
                return response()->json([
                    'success' => false,
                    'message' => 'Header row not found. Please use the downloaded template.',
                    'debug'   => [
                        'first_rows' => $headerRowDebug,
                        'hint'       => 'Header row must contain at least 2 known labels (e.g., "Client ID", "First Name"). Check if you are using the downloaded template.',
                    ],
                ], 422);
            }

            $columnIndexToKey = [];
            foreach ($headerMap as $colIndex => $label) {
                $clean = trim(str_replace('*', '', $label));
                if (isset($headerKeyMap[$clean])) {
                    $columnIndexToKey[$colIndex] = $headerKeyMap[$clean];
                }
            }

            $colLetters = [];
            foreach (array_keys($columnIndexToKey) as $idx) {
                $colLetters[$idx] = $this->columnIndexToLetter($idx);
            }

            $dateFields = [
                'birth_date'     => 'Birth Date',
                'start_contract' => 'Start Contract',
                'end_contract'   => 'End Contract',
                'date_hired'     => 'Date Hired',
            ];

            // =========================================================
            // ✅ PHASE 1: PRELOAD CLIENTS & EXISTING EMPLOYEE NUMS (2 queries total)
            // =========================================================
            $fileClientIds = [];
            $fileEmployeeNums = [];

            foreach ($rows as $rowIndex => $row) {
                if ($rowIndex <= $headerRowIndex) continue;
                if (empty(array_filter(array_values($row), fn($v) => $v !== null && $v !== ''))) continue;

                foreach ($columnIndexToKey as $colIdx => $key) {
                    if ($key === 'client_id') {
                        $val = trim((string) ($row[$colLetters[$colIdx]] ?? ''));
                        if ($val !== '' && ctype_digit($val)) {
                            $fileClientIds[(int) $val] = (int) $val;
                        }
                    } elseif ($key === 'employee_num') {
                        $val = trim((string) ($row[$colLetters[$colIdx]] ?? ''));
                        if ($val !== '') {
                            $fileEmployeeNums[$val] = $val;
                        }
                    }
                }
            }

            $clientsById = !empty($fileClientIds)
                ? ClientMaster::whereIn('client_id', array_values($fileClientIds))
                    ->get(['client_id', 'client_name', 'status'])
                    ->keyBy('client_id')
                : collect();

            $existingEmployeeNums = !empty($fileEmployeeNums)
                ? EmployeeMaster::whereIn('employee_num', array_values($fileEmployeeNums))
                    ->pluck('employee_num')
                    ->map(fn($v) => trim((string) $v))
                    ->flip()
                    ->all()
                : [];

            $seenEmployeeNumsInFile = [];

            // =========================================================
            // ✅ PHASE 1: VALIDATE ALL ROWS — walang DB write
            // =========================================================
            $validatedRows = [];
            $errors = [];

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

                // Validate dates
                $hasInvalidDate = false;
                $invalidDates   = [];

                foreach ($dateFields as $field => $label) {
                    $rawValue   = $record[$field] ?? null;
                    $normalized = $this->normalizeDate($rawValue);

                    if ($rawValue !== null && trim((string) $rawValue) !== '' && $normalized === null) {
                        $hasInvalidDate = true;
                        $invalidDates[] = "{$label} ('{$rawValue}')";
                    }

                    $record[$field] = $normalized;
                }

                if ($hasInvalidDate) {
                    $errors[] = "Row " . ($rowIndex + 1) . ": Invalid date format for " . implode(', ', $invalidDates) . ". Use MM/DD/YYYY format (e.g., 01/15/2026).";
                    continue;
                }

                // Validate dropdowns
                $hasEnumError = false;

                $record['employment_status'] = $this->normalizeEnum(
                    $record['employment_status'] ?? null,
                    self::EMPLOYMENT_STATUS_MAP,
                    'Employment Status',
                    $rowIndex + 1,
                    $errors,
                    $hasEnumError
                );

                $record['gender'] = $this->normalizeEnum(
                    $record['gender'] ?? null,
                    self::GENDER_MAP,
                    'Gender',
                    $rowIndex + 1,
                    $errors,
                    $hasEnumError
                );

                $record['civil_status'] = $this->normalizeEnum(
                    $record['civil_status'] ?? null,
                    self::CIVIL_STATUS_MAP,
                    'Civil Status',
                    $rowIndex + 1,
                    $errors,
                    $hasEnumError
                );

                $record['rate_basis'] = $this->normalizeEnum(
                    $record['rate_basis'] ?? null,
                    self::RATE_BASIS_MAP,
                    'Rate Basis',
                    $rowIndex + 1,
                    $errors,
                    $hasEnumError
                );

                $branchValue = isset($record['branch']) ? trim((string) $record['branch']) : '';
                if ($branchValue !== '' && mb_strlen($branchValue) > 150) {
                    $errors[] = 'Row ' . ($rowIndex + 1) . ': Branch must not exceed 150 characters.';
                    $hasEnumError = true;
                }
                $record['branch'] = $branchValue !== '' ? $branchValue : null;

                $departmentValue = isset($record['department']) ? trim((string) $record['department']) : '';
                if ($departmentValue !== '' && mb_strlen($departmentValue) > 150) {
                    $errors[] = 'Row ' . ($rowIndex + 1) . ': Department must not exceed 150 characters.';
                    $hasEnumError = true;
                }
                $record['department'] = $departmentValue !== '' ? $departmentValue : null;

                if ($hasEnumError) {
                    continue;
                }

                $clientId   = isset($record['client_id']) ? trim((string) $record['client_id']) : '';
                $firstName  = isset($record['first_name']) ? trim((string) $record['first_name']) : '';
                $lastName   = isset($record['last_name']) ? trim((string) $record['last_name']) : '';

                if ($firstName === '' || $lastName === '') {
                    $errors[] = "Row " . ($rowIndex + 1) . ": Missing First Name or Last Name.";
                    continue;
                }

                if ($clientId === '') {
                    $errors[] = "Row " . ($rowIndex + 1) . ": Missing Client ID.";
                    continue;
                }

                // Client must exist AND be active (from preloaded map)
                $client = ctype_digit($clientId) ? $clientsById->get((int) $clientId) : null;
                if (!$client) {
                    $errors[] = "Row " . ($rowIndex + 1) . ": Client ID {$clientId} not found.";
                    continue;
                }
                if ($client->status !== 'active') {
                    $errors[] = "Row " . ($rowIndex + 1) . ": Client #{$clientId} ({$client->client_name}) is archived. Cannot import.";
                    continue;
                }

                // Duplicate check (DB + within uploaded file)
                $employeeNum = isset($record['employee_num']) ? trim((string) $record['employee_num']) : '';
                if ($employeeNum !== '') {
                    if (!ctype_digit($employeeNum)) {
                        $errors[] = "Row " . ($rowIndex + 1) . ": Employee Number '{$employeeNum}' must be numeric.";
                        continue;
                    }
                    if (isset($existingEmployeeNums[$employeeNum])) {
                        $errors[] = "Row " . ($rowIndex + 1) . ": Employee #{$employeeNum} already exists.";
                        continue;
                    }
                    if (isset($seenEmployeeNumsInFile[$employeeNum])) {
                        $errors[] = "Row " . ($rowIndex + 1) . ": Duplicate Employee #{$employeeNum} in file.";
                        continue;
                    }
                    $seenEmployeeNumsInFile[$employeeNum] = true;
                }

                $phoneVal = isset($record['phone']) ? trim((string) $record['phone']) : '';
                if ($phoneVal !== '' && mb_strlen($phoneVal) > 50) {
                    $errors[] = "Row " . ($rowIndex + 1) . ": Phone must not exceed 50 characters.";
                    continue;
                }

                $payload = [
                    'client_id'         => (int) $clientId,
                    'employee_num'      => $employeeNum !== '' ? (int) $employeeNum : null,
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
                    'phone'             => $phoneVal !== '' ? $phoneVal : null,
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
                    'agency_fee'        => $record['agency_fee'] ?? null,
                    'remarks'           => $record['remarks'] ?? null,
                    'status'            => 'active',
                ];

                $payload = array_filter($payload, fn($v) => $v !== null && $v !== '');

                $validatedRows[] = [
                    'rowIndex'    => $rowIndex,
                    'payload'     => $payload,
                    'record'      => $record,
                    'client_name' => $client->client_name,
                ];
            }

            // =========================================================
            // ✅ PHASE 2: REFUSE ENTIRE IMPORT KUNG MAY ERROR
            // =========================================================
            if (!empty($errors)) {
                return response()->json([
                    'success'  => false,
                    'message'  => count($errors) . ' error(s) found. No records were imported. Please fix the errors and try again.',
                    'imported' => 0,
                    'skipped'  => count($errors),
                    'errors'   => array_slice($errors, 0, 50),
                ], 422);
            }

            // =========================================================
            // ✅ PHASE 3: ALL VALID — 2-STAGE BATCH IMPORT (Employees -> Basic Rates & History)
            // =========================================================
            if (empty($validatedRows)) {
                return response()->json([
                    'success' => false,
                    'message' => 'No valid rows found in the file.',
                ], 422);
            }

            try {
                $imported = $importService->importEmployees($validatedRows, Auth::id());

                return response()->json([
                    'success'  => true,
                    'message'  => "Import complete. Imported: {$imported}.",
                    'imported' => $imported,
                    'skipped'  => 0,
                    'errors'   => [],
                ]);
            } catch (Throwable $e) {
                report($e);
                return response()->json([
                    'success'  => false,
                    'message'  => 'Import failed: ' . $e->getMessage(),
                    'imported' => 0,
                    'skipped'  => count($validatedRows),
                    'errors'   => [],
                ], 500);
            }

        } catch (Throwable $e) {
            report($e);
            return response()->json(['success' => false, 'message' => 'Import failed: ' . $e->getMessage()], 500);
        }
    }

    // =========================================================
    // ✅ Normalize enum value — accepts code, label, short form
    // =========================================================
    private function normalizeEnum(
        $value,
        array $map,
        string $fieldLabel,
        int $rowNumber,
        array &$errors,
        bool &$hasError
    ): ?string {
        if ($value === null || trim((string) $value) === '') {
            return null;
        }

        $key = strtolower(trim((string) $value));

        if (isset($map[$key])) {
            return $map[$key];
        }

        $hasError = true;
        $validValues = array_values(array_unique($map));
        $errors[] = "Row {$rowNumber}: Invalid {$fieldLabel} ('{$value}'). Valid values: " . implode(', ', $validValues) . ".";

        return null;
    }

    // =========================================================
    // Convert numeric column index to letter (handles A-Z, AA, AB, ...)
    // =========================================================
    private function columnIndexToLetter(int $index): string
    {
        $letter = '';
        $index++;
        while ($index > 0) {
            $mod = ($index - 1) % 26;
            $letter = chr(65 + $mod) . $letter;
            $index = intdiv($index - 1, 26);
        }
        return $letter;
    }

    // =========================================================
    // Normalize date to YYYY-MM-DD
    // =========================================================
    private function normalizeDate($value): ?string
    {
        if ($value === null || $value === '') return null;

        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d');
        }

        $str = trim((string) $value);
        if ($str === '') return null;

        if (preg_match('/^(\d{1,2})\/(\d{1,2})\/(\d{4})$/', $str, $m)) {
            $month = (int) $m[1];
            $day   = (int) $m[2];
            $year  = (int) $m[3];
            if (checkdate($month, $day, $year)) {
                return sprintf('%04d-%02d-%02d', $year, $month, $day);
            }
            return null;
        }

        if (preg_match('/^(\d{4})[-\/](\d{1,2})[-\/](\d{1,2})$/', $str, $m)) {
            $year  = (int) $m[1];
            $month = (int) $m[2];
            $day   = (int) $m[3];
            if (checkdate($month, $day, $year)) {
                return sprintf('%04d-%02d-%02d', $year, $month, $day);
            }
            return null;
        }

        if (is_numeric($str) && (float) $str > 25569 && (float) $str < 60000) {
            try {
                $dt = \PhpOffice\PhpSpreadsheet\Shared\Date::excelToDateTimeObject((float) $str);
                return $dt->format('Y-m-d');
            } catch (Throwable $e) {
                return null;
            }
        }

        $ts = strtotime($str);
        if ($ts !== false) {
            return date('Y-m-d', $ts);
        }

        return null;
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

            // Reject if any selected client is archived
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