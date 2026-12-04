<!-- Payroll Transaction -->
<div id="employeePayrollModule" class="container mx-auto px-3 sm:px-4 md:px-6 lg:px-8 py-4 sm:py-6 lg:py-10 max-w-7xl">
<div id="employeePayrollBreadcrumbTrail" class="hidden items-center gap-2 mb-4 text-sm">
    <button type="button" id="employeeBreadcrumbClient" class="font-medium text-gray-600 dark:text-gray-300 hover:text-green-600 dark:hover:text-green-400 transition-colors cursor-pointer"></button>
    <i class="fa-solid fa-angle-right text-xs text-gray-400"></i>
    <span id="employeeBreadcrumbCutoff" class="hidden items-center gap-2 font-medium text-gray-600 dark:text-gray-300 hover:text-green-600 dark:hover:text-green-400 transition-colors cursor-pointer">Cutoff</span>
    <span id="employeeBreadcrumbPayroll" class="hidden items-center gap-2">
        <i class="fa-solid fa-angle-right text-xs text-gray-400"></i>
        <span class="font-semibold text-gray-800 dark:text-gray-100">Payroll</span>
    </span>
</div>

    <!-- Client List -->
    <div id="payrollClientListView">
        <div class="mb-4">
            <div class="relative">
                <i class="fa-solid fa-magnifying-glass absolute left-5 top-1/2 -translate-y-1/2 text-gray-400 dark:text-gray-300 text-sm"></i>
                <input type="text" id="payrollClientSearch" placeholder="Search company..." class="w-full pl-10 pr-4 py-2.5 bg-gray-50 dark:bg-gray-600 border border-gray-200 dark:border-gray-500 rounded-lg text-sm text-gray-700 dark:text-gray-100 cursor-text focus:outline-none focus:ring-2 focus:ring-green-100 dark:focus:ring-green-900/30 focus:border-green-400">
            </div>
        </div>
        <div class="grid grid-cols-[100px_minmax(0,1fr)_auto] items-center gap-2 px-1 sm:px-5 py-3 text-[11px] font-medium text-gray-500 dark:text-gray-300 uppercase tracking-wide">
            <div>Client ID</div>
            <div>Client Name</div>
            <div class="flex justify-end">
                <button type="button" id="payrollClientSortButton" aria-expanded="false" aria-label="Sort and filter clients" class="inline-flex items-center justify-center gap-2 px-2 py-1.5 rounded-lg text-gray-500 dark:text-gray-300 hover:text-gray-700 dark:hover:text-gray-100 hover:bg-gray-100 dark:hover:bg-gray-700 transition-colors cursor-pointer">
                    <span class="text-xs font-semibold uppercase">Sort</span>
                    <i class="fa-solid fa-arrow-down-a-z text-lg"></i>
                </button>
            </div>
        </div>
        <div id="payrollClientList" class="space-y-2">
            <div id="payrollClientLoading" class="px-5 py-10 text-center text-sm text-gray-500 dark:text-gray-400">
                <i class="fa-solid fa-spinner fa-spin mr-2"></i>Loading clients...
            </div>
        </div>
        <div id="payrollClientPagination" class="mt-4"></div>
    </div>

    <!-- Cutoff List -->
    <div id="payrollCutoffListView" class="hidden">
        <div class="mb-4">
            <button type="button" id="employeeBackButton" class="inline-flex items-center text-sm font-medium text-gray-600 dark:text-gray-300 hover:text-green-600 dark:hover:text-green-400 transition-colors cursor-pointer">
                <i class="fa-solid fa-arrow-left mr-2"></i>Back to Client List
            </button>
        </div>
        <div class="mb-4">
            <div class="mb-4 flex items-center gap-3">
                <div class="relative min-w-0 flex-1">
                    <i class="fa-solid fa-magnifying-glass absolute left-5 top-1/2 -translate-y-1/2 text-gray-400 dark:text-gray-300 text-sm"></i>
                    <input type="text" id="payrollCutoffSearch" placeholder="Search cutoff..." class="w-full h-11 pl-11 pr-4 bg-gray-50 dark:bg-gray-700 border border-gray-200 dark:border-gray-600 rounded-lg text-sm text-gray-700 dark:text-gray-200 placeholder-gray-400 dark:placeholder-gray-400 focus:outline-none focus:ring-2 focus:ring-green-500/20 focus:border-green-500 dark:focus:border-green-500 transition-colors">
                </div>
                <button type="button" id="payrollAddCutoffButton" class="inline-flex h-11 shrink-0 items-center justify-center gap-2 rounded-lg bg-green-600 px-4 text-sm font-semibold text-white transition-colors hover:bg-green-700 cursor-pointer">
                    <i class="fa-solid fa-plus"></i>
                    <span>Add Cutoff</span>
                </button>
            </div>
        </div>
        <div class="grid grid-cols-[minmax(0,1fr)_180px_24px] items-center px-1 sm:px-5 py-3 text-[11px] font-medium text-gray-500 dark:text-gray-300 uppercase tracking-wide">
            <div>Cutoff Period</div>
            <div>Pay Date</div>
            <div></div>
        </div>
        <div id="payrollCutoffList" class="space-y-2">
            <div class="px-5 py-10 text-center text-sm text-gray-500 dark:text-gray-400">
                Select a client to load payroll cutoffs.
            </div>
        </div>
    </div>

    <!-- Payroll Form -->
    <div id="payrollTransactionView" class="hidden" data-employees-url="{{ route('payroll.employees') }}" data-compute-url="{{ route('payroll.compute.preview') }}" data-payroll-retrieval-url="{{ route('payroll.saved') }}" data-save-url="{{ route('payroll.save') }}" data-report-url="{{ url('/api/payroll/report/export') }}" data-payslip-url="{{ url('/api/employee-payroll/payslips/batch') }}">
        <div class="mb-5 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div class="flex items-center">
                <button type="button" id="payrollBackToCutoffButton" class="inline-flex items-center text-sm font-medium text-gray-600 dark:text-gray-300 hover:text-green-600 dark:hover:text-green-400 transition-colors cursor-pointer">
                    <i class="fa-solid fa-arrow-left mr-2"></i>Back to Cutoff List
                </button>
            </div>
            <div class="flex flex-col gap-2 sm:flex-row sm:flex-wrap">
                <button type="button" id="payrollRefreshButton" class="w-full sm:w-auto justify-center inline-flex items-center gap-2 rounded-lg border border-gray-200 px-3 py-2 text-sm text-gray-600 transition hover:bg-gray-50 dark:border-gray-700 dark:text-gray-300 dark:hover:bg-gray-800 cursor-pointer">
                    <i class="fa-solid fa-rotate"></i>Refresh
                </button>
            </div>
        </div>

        <div class="grid grid-cols-1 gap-5 xl:grid-cols-[minmax(0,1fr)_300px]">
            <div class="min-w-0 space-y-5 order-2 xl:order-1">
{{-- =====================================================================
     Earnings: walang collapse. Sub-title lang bawat group.
     Balanse: 15 inputs sa kaliwa, 15 sa kanan, tig-3 group bawat column.

     Row format:
     [input id, label, type, preview id, preview key, (optional) full label tooltip]
     type: days | hours | money | adjust
     ===================================================================== --}}
@php
    $fieldTypes = [
        'days'   => ['class' => 'payroll-number', 'min' => 0,        'max' => 31,      'suffix' => 'days', 'prefix' => false],
        'hours'  => ['class' => 'payroll-number', 'min' => 0,        'max' => 744,     'suffix' => 'hrs',  'prefix' => false],
        'money'  => ['class' => 'payroll-money',  'min' => 0,        'max' => 1000000, 'suffix' => '₱',    'prefix' => true],
        'adjust' => ['class' => 'payroll-money',  'min' => -1000000, 'max' => 1000000, 'suffix' => '₱',    'prefix' => true],
    ];

    $earningsColumns = [
        // ───────────── LEFT COLUMN (15 inputs) ─────────────
        [
            [
                'title' => 'Regular & Night Differential',
                'subtitle' => 'Days worked, overtime, and night shift',
                'icon' => 'fa-clock',
                'rows' => [
                    ['payrollDaysWorked',             'Days Worked',    'days',  'previewDaysWorked',        'basic_pay'],
                    ['payrollRegularHours',           'Regular OT',     'hours', 'previewRegularOT',         'regular_ot_pay', 'Regular OT (Hours)'],
                    ['payrollNightDiffHours',         'Night Diff.',    'hours', 'previewNightDiff',         'night_diff_pay', 'Night Diff. (Hours)'],
                    ['payrollNightDiffOvertimeHours', 'Night Diff. OT', 'hours', 'previewNightDiffOvertime', 'nd_ot_pay',      'Night Diff. OT (Hours)'],
                ],
            ],
            [
                'title' => 'Rest Day',
                'subtitle' => 'Rest day, overtime, and night differential',
                'icon' => 'fa-bed',
                'rows' => [
                    ['payrollRestDayHours',                  'Rest Day',       'hours', 'previewRestDay',                  'rest_day_pay',       'Rest Day (Hours)'],
                    ['payrollRestDayOtHours',                'Rest Day OT',    'hours', 'previewRestDayOT',                'rest_day_ot_pay',    'Rest Day OT (Hours)'],
                    ['payrollRestDayNightDiffHours',         'Rest Day ND',    'hours', 'previewRestDayNightDiff',         'rest_day_nd_pay',    'Rest Day ND (Hours)'],
                    ['payrollRestDayNightDiffOvertimeHours', 'Rest Day ND OT', 'hours', 'previewRestDayNightDiffOvertime', 'rest_day_nd_ot_pay', 'Rest Day ND OT (Hours)'],
                ],
            ],
            [
                'title' => 'Special Holiday',
                'subtitle' => 'Holiday, OT, ND, and rest day combinations',
                'icon' => 'fa-star',
                'rows' => [
                    ['payrollSpecialHolidayHours',                  'Special Holiday',    'hours', 'previewSpecialHoliday',                 'special_holiday_pay',       'Special Holiday (Hours)'],
                    ['payrollSpecialHolidayOtHours',                'Special Holiday OT', 'hours', 'previewSpecialHolidayOT',               'special_holiday_ot_pay',    'Special Holiday OT (Hours)'],
                    ['payrollSpecialHolidayNightDiffHours',         'Special Holiday ND', 'hours', 'previewSpecialHolidayNightDiff',        'sp_hol_nd_pay',             'Special Holiday ND (Hours)'],
                    ['payrollSpecialHolidayNightDiffOvertimeHours', 'SH ND OT',           'hours', 'previewSpecialHolidayNightDiffOvertime','sp_hol_nd_ot_pay',          'Special Holiday ND OT (Hours)'],
                    ['payrollSpecialHolidayRestDayHours',           'SH + Rest Day',      'hours', 'previewSpecialHolidayRestDay',          'excess_ot_pay',             'Special Holiday + Rest Day'],
                    ['payrollSpecialHolidayRestDayOtHours',         'SH + Rest Day OT',   'hours', 'previewSpecialHolidayRestDayOT',        'excess_sun_special_ot_pay', 'Special Holiday + Rest Day OT'],
                    ['payrollSpecialHolidayRestDayNightDiffHours',  'SH + Rest Day ND',   'hours', 'previewSpecialHolidayRestDayNightDiff', 'sp_hol_rest_day_nd_pay',    'Special Holiday + Rest Day ND'],
                ],
            ],
        ],

        // ───────────── RIGHT COLUMN (15 inputs) ─────────────
        [
            [
                'title' => 'Legal Holiday',
                'subtitle' => 'Holiday, OT, ND, and rest day combinations',
                'icon' => 'fa-flag',
                'rows' => [
                    ['payrollLegalHolidayHours',                 'Legal Holiday',    'hours', 'previewLegalHoliday',                 'regular_holiday_pay',     'Legal Holiday (Hours)'],
                    ['payrollLegalHolidayOtHours',               'Legal Holiday OT', 'hours', 'previewLegalHolidayOT',               'regular_holiday_ot_pay',  'Legal Holiday OT (Hours)'],
                    ['payrollLegalHolidayNightDiffHours',        'Legal Holiday ND', 'hours', 'previewLegalHolidayNightDiff',        'leg_hol_nd_pay',          'Legal Holiday ND (Hours)'],
                    ['payrollLegalHolidayRestDayHours',          'LH + Rest Day',    'hours', 'previewLegalHolidayRestDay',          'excess_legal_hol_ot_pay', 'Legal Holiday + Rest Day'],
                    ['payrollLegalHolidayRestDayOtHours',        'LH + Rest Day OT', 'hours', 'previewLegalHolidayRestDayOT',        'excess_sun_legal_ot_pay', 'Legal Holiday + Rest Day OT'],
                    ['payrollLegalHolidayRestDayNightDiffHours', 'LH + Rest Day ND', 'hours', 'previewLegalHolidayRestDayNightDiff', 'leg_hol_rest_day_nd_pay', 'Legal Holiday + Rest Day ND'],
                ],
            ],
            [
                'title' => 'Allowances',
                'subtitle' => 'Fixed, load, meal, and transportation',
                'icon' => 'fa-coins',
                'rows' => [
                    ['payrollFixedAllowance',   'Fixed Allowance',       'money', 'previewFixedAllowance',   'allowance'],
                    ['payrollLoadAllowance',    'Load Allowance (L)',    'money', 'previewLoadAllowance',    'load_allow'],
                    ['payrollMealAllowance',    'Meal Allowance (M)',    'money', 'previewMealAllowance',    'meal_allow'],
                    ['payrollTranspoAllowance', 'Transpo Allowance (T)', 'money', 'previewTranspoAllowance', 'transpo_allow'],
                ],
            ],
            [
                'title' => 'Other Pay',
                'subtitle' => 'Adjustments and encoded amounts',
                'icon' => 'fa-hand-holding-dollar',
                'rows' => [
                    ['payrollAdjustment',      'Adjustment',             'adjust', 'previewAdjustment', 'salary_adjustment'],
                    ['payrollIncentive',       'Incentive / Remittance', 'money',  'previewIncentive',  'incentive_pay'],
                    ['payrollThirteenthMonth', '13th Month Pay',         'money',  'preview13thMonth',  'thirteenth_month_pay'],
                    ['payrollCommission',      'Commission',             'money',  'previewCommission', 'commission_pay'],
                    ['payrollSil',             'SIL',                    'money',  'previewSil',        'sil_pay', 'SIL (Service Incentive Leave)'],
                ],
            ],
        ],
    ];
@endphp

<!-- Employee Details (collapsible) -->
<details id="payrollEmployeeDetailsCard" open class="group rounded-xl border border-gray-200 bg-white shadow-sm dark:border-gray-700 dark:bg-gray-800">
    <summary class="flex cursor-pointer list-none items-center gap-3 rounded-xl p-4 select-none [&::-webkit-details-marker]:hidden">
        <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-green-50 text-green-600 dark:bg-green-900/30 dark:text-green-400">
            <i class="fa-solid fa-address-card text-lg"></i>
        </div>
        <div class="min-w-0 flex-1">
            <h3 class="font-semibold text-gray-900 dark:text-white">Employee Details</h3>
            <p class="mt-0.5 truncate text-xs text-gray-500 dark:text-gray-400">
                <span id="payrollEmployeeDetailsLabel">Payroll and contract information</span>
            </p>
        </div>
        <i class="fa-solid fa-chevron-down text-xs text-gray-400 transition-transform duration-200 group-open:rotate-180"></i>
    </summary>

    <div class="border-t border-gray-100 p-4 dark:border-gray-700">
        <dl class="grid grid-cols-1 gap-3 sm:grid-cols-2">
            <div class="flex min-w-0 items-start gap-2 rounded-lg bg-gray-50 p-3 dark:bg-gray-900/60">
                <i class="fa-solid fa-user mt-0.5 text-sm text-green-600 dark:text-green-400"></i>
                <div class="min-w-0 flex-1">
                    <dt class="text-xs text-gray-500 dark:text-gray-400">Employee Name</dt>
                    <dd id="payrollSidebarEmployee" class="mt-1 break-words text-sm font-semibold text-gray-900 dark:text-white">Select an employee</dd>
                </div>
            </div>
            <div class="flex min-w-0 items-start gap-2 rounded-lg bg-gray-50 p-3 dark:bg-gray-900/60">
                <i class="fa-solid fa-file-contract mt-0.5 text-sm text-gray-500 dark:text-gray-400"></i>
                <div class="min-w-0 flex-1">
                    <dt class="text-xs text-gray-500 dark:text-gray-400">Contract Period</dt>
                    <dd id="payrollSidebarContractPeriod" class="mt-1 break-words text-sm font-medium text-gray-800 dark:text-gray-200">—</dd>
                </div>
            </div>
            <div class="flex min-w-0 items-start gap-2 rounded-lg bg-gray-50 p-3 dark:bg-gray-900/60">
                <i class="fa-solid fa-circle-check mt-0.5 text-sm text-gray-500 dark:text-gray-400"></i>
                <div class="min-w-0 flex-1">
                    <dt class="mb-1 text-xs text-gray-500 dark:text-gray-400">Payroll Status</dt>
                    <dd>
                        <span id="payrollStatus" class="inline-flex items-center gap-1.5 rounded-full bg-gray-100 px-2.5 py-1 text-xs font-semibold text-gray-600 dark:bg-gray-700 dark:text-gray-300">
                            <span class="h-1.5 w-1.5 rounded-full bg-gray-400"></span>
                            Draft
                        </span>
                    </dd>
                </div>
            </div>
            <div class="flex min-w-0 items-start gap-2 rounded-lg bg-gray-50 p-3 dark:bg-gray-900/60">
                <i class="fa-solid fa-user-pen mt-0.5 text-sm text-gray-500 dark:text-gray-400"></i>
                <div class="min-w-0 flex-1">
                    <dt class="text-xs text-gray-500 dark:text-gray-400">Added By</dt>
                    <dd id="payrollSidebarAddedBy" class="mt-1 break-words text-sm font-medium text-gray-800 dark:text-gray-200">—</dd>
                </div>
            </div>
        </dl>
    </div>
</details>

<!-- Earnings -->
<section class="rounded-xl border border-gray-200 bg-white p-4 sm:p-5 shadow-sm dark:border-gray-700 dark:bg-gray-800">
    <div class="mb-5 flex items-center gap-3 border-b border-gray-100 pb-4 dark:border-gray-700">
        <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-green-50 text-green-600 dark:bg-green-900/30 dark:text-green-400">
            <i class="fa-solid fa-wallet text-lg"></i>
        </div>
        <div>
            <h3 class="font-semibold text-gray-900 dark:text-white">Earnings</h3>
            <p class="mt-0.5 text-xs text-gray-500 dark:text-gray-400">
                Working hours, holiday premiums, allowances, and adjustments
            </p>
        </div>
    </div>

    <div class="grid grid-cols-1 items-start gap-x-6 gap-y-5 lg:grid-cols-2">
        @foreach ($earningsColumns as $groups)
            <div class="min-w-0 space-y-5">
                @foreach ($groups as $group)
                    <div data-payroll-group>
                        {{-- Sub-title --}}
                        <div class="mb-3 flex items-center gap-2.5 border-b border-gray-100 pb-2 dark:border-gray-700">
                            <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-md bg-green-50 text-green-600 dark:bg-green-900/30 dark:text-green-400">
                                <i class="fa-solid {{ $group['icon'] }} text-xs"></i>
                            </span>
                            <div class="min-w-0 flex-1">
                                <h4 class="truncate text-sm font-semibold text-gray-900 dark:text-white">{{ $group['title'] }}</h4>
                                <p class="truncate text-xs text-gray-500 dark:text-gray-400">{{ $group['subtitle'] }}</p>
                            </div>
                            <span data-group-badge class="shrink-0 rounded-full bg-gray-100 px-2 py-0.5 text-[11px] font-medium text-gray-500 dark:bg-gray-700 dark:text-gray-400">Empty</span>
                        </div>

                        {{-- Rows --}}
                        <div class="space-y-2.5">
                            @foreach ($group['rows'] as $row)
                                @php
                                    [$inputId, $label, $type, $previewId, $previewKey] = $row;
                                    $tooltip = $row[5] ?? $label;
                                    $f = $fieldTypes[$type];
                                @endphp
                                <div class="grid grid-cols-[minmax(0,1fr)_96px_112px] items-center gap-2">
                                    <label for="{{ $inputId }}" title="{{ $tooltip }}" class="min-w-0 truncate text-sm text-gray-600 dark:text-gray-300">{{ $label }}</label>

                                    <div class="relative min-w-0">
                                        <input id="{{ $inputId }}" type="number" min="{{ $f['min'] }}" max="{{ $f['max'] }}" step="0.01" value="0"
                                            class="{{ $f['class'] }} w-full min-w-0 rounded-lg border border-gray-200 bg-white py-2 text-right text-sm dark:border-gray-700 dark:bg-gray-900 dark:text-gray-200 {{ $f['prefix'] ? 'pl-6 pr-2' : 'pl-2 pr-9' }} [appearance:textfield] [&::-webkit-inner-spin-button]:appearance-none [&::-webkit-outer-spin-button]:appearance-none">
                                        <span class="pointer-events-none absolute inset-y-0 flex items-center text-[10px] text-gray-400 dark:text-gray-500 {{ $f['prefix'] ? 'left-2' : 'right-2' }}">{{ $f['suffix'] }}</span>
                                    </div>

                                    <div id="{{ $previewId }}" data-preview-key="{{ $previewKey }}"
                                        class="payroll-preview min-w-0 whitespace-nowrap rounded-lg border border-gray-200 bg-gray-50 px-2 py-2 text-right text-xs font-semibold text-gray-400 dark:border-gray-700 dark:bg-gray-900/40 dark:text-gray-500">₱0.00</div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </div>
        @endforeach
    </div>
</section>

            <!-- Deductions -->
            <section class="rounded-xl border border-gray-200 bg-white p-4 sm:p-5 dark:border-gray-700 dark:bg-gray-800">
                <div class="mb-4 flex items-center gap-3">
                    <div class="flex h-10 w-10 items-center justify-center rounded-lg bg-red-50 text-red-600 dark:bg-red-900/30 dark:text-red-400">
                        <i class="fa-solid fa-file-invoice-dollar"></i>
                    </div>
                    <div>
                        <h3 class="font-semibold text-gray-900 dark:text-white">Deductions</h3>
                        <p class="text-xs text-gray-500 dark:text-gray-400">Attendance, contributions, and tax deductions</p>
                    </div>
                </div>

                <div class="grid grid-cols-1 gap-8 lg:grid-cols-2">
                    <div class="space-y-3 lg:border-r lg:border-gray-200 lg:pr-8 dark:lg:border-gray-700">
                        <div>
                            <h4 class="text-sm font-semibold text-gray-900 dark:text-white">Attendance Deductions</h4>
                            <p class="text-xs text-gray-500 dark:text-gray-400">Absences and tardiness</p>
                        </div>
                        <div class="space-y-3">

                            <div class="grid grid-cols-[minmax(0,1fr)_90px_115px] items-center gap-2">
                                <label for="payrollDaysAbsent" class="text-sm text-gray-600 dark:text-gray-300">Days Absent</label>
                                <input id="payrollDaysAbsent" type="number" min="0" max="31" step="0.01" value="0"
                                    class="payroll-number w-full rounded-lg border border-gray-200 bg-white px-3 py-2 text-right text-sm dark:border-gray-700 dark:bg-gray-900 dark:text-gray-200">
                                <div id="previewDaysAbsent" class="rounded-lg bg-red-50 px-3 py-2 text-right text-sm font-medium text-red-600 dark:bg-red-900/20 dark:text-red-400">₱0.00</div>
                            </div>

                            <div class="grid grid-cols-[minmax(0,1fr)_90px_115px] items-center gap-2">
                                <label for="payrollLateHours" class="text-sm text-gray-600 dark:text-gray-300">Late Hours</label>
                                <input id="payrollLateHours" type="number" min="0" max="744" step="0.01" value="0"
                                    class="payroll-number w-full rounded-lg border border-gray-200 bg-white px-3 py-2 text-right text-sm dark:border-gray-700 dark:bg-gray-900 dark:text-gray-200">
                                <div id="previewLateHours" class="rounded-lg bg-red-50 px-3 py-2 text-right text-sm font-medium text-red-600 dark:bg-red-900/20 dark:text-red-400">₱0.00</div>
                            </div>
                        </div>
                    </div>

                    <div class="space-y-3">
                        <div>
                            <h4 class="text-sm font-semibold text-gray-900 dark:text-white">Government Contributions</h4>
                            <p class="text-xs text-gray-500 dark:text-gray-400">Employee and employer shares</p>
                        </div>
                        <div class="space-y-3">

                            <div class="grid grid-cols-[minmax(0,1fr)_90px_90px] items-center gap-2">
                                <label class="flex items-center gap-2 text-sm text-gray-600 dark:text-gray-300">
                                    <input type="checkbox" id="switchSss" class="w-4 h-4 text-green-600 rounded cursor-pointer">
                                    SSS
                                </label>
                                <input id="payrollSss" type="number" min="0" max="100000" step="0.01" value="0" title="SSS Employee Share"
                                    class="payroll-money w-full rounded-lg border border-gray-200 bg-white px-2 py-2 text-right text-sm dark:border-gray-700 dark:bg-gray-900 dark:text-gray-200 transition-colors">
                                <input id="payrollSssEmployer" type="number" min="0" max="100000" step="0.01" value="0" title="SSS Employer Share"
                                    class="payroll-money w-full rounded-lg border border-gray-200 bg-white px-2 py-2 text-right text-sm dark:border-gray-700 dark:bg-gray-900 dark:text-gray-200 transition-colors">
                            </div>

                            <div class="grid grid-cols-[minmax(0,1fr)_90px_90px] items-center gap-2">
                                <label class="flex items-center gap-2 text-sm text-gray-600 dark:text-gray-300">
                                    <input type="checkbox" id="switchPagibig" class="w-4 h-4 text-green-600 rounded cursor-pointer">
                                    Pag-IBIG
                                </label>
                                <input id="payrollPagibig" type="number" min="0" max="100000" step="0.01" value="0" title="Pag-IBIG Employee Share"
                                    class="payroll-money w-full rounded-lg border border-gray-200 bg-white px-2 py-2 text-right text-sm dark:border-gray-700 dark:bg-gray-900 dark:text-gray-200 transition-colors">
                                <input id="payrollPagibigEmployer" type="number" min="0" max="100000" step="0.01" value="0" title="Pag-IBIG Employer Share"
                                    class="payroll-money w-full rounded-lg border border-gray-200 bg-white px-2 py-2 text-right text-sm dark:border-gray-700 dark:bg-gray-900 dark:text-gray-200 transition-colors">
                            </div>

                            <div class="grid grid-cols-[minmax(0,1fr)_90px_90px] items-center gap-2">
                                <label class="flex items-center gap-2 text-sm text-gray-600 dark:text-gray-300">
                                    <input type="checkbox" id="switchPhilhealth" class="w-4 h-4 text-green-600 rounded cursor-pointer">
                                    PhilHealth
                                </label>
                                <input id="payrollPhilhealth" type="number" min="0" max="100000" step="0.01" value="0" title="PhilHealth Employee Share"
                                    class="payroll-money w-full rounded-lg border border-gray-200 bg-white px-2 py-2 text-right text-sm dark:border-gray-700 dark:bg-gray-900 dark:text-gray-200 transition-colors">
                                <input id="payrollPhilhealthEmployer" type="number" min="0" max="100000" step="0.01" value="0" title="PhilHealth Employer Share"
                                    class="payroll-money w-full rounded-lg border border-gray-200 bg-white px-2 py-2 text-right text-sm dark:border-gray-700 dark:bg-gray-900 dark:text-gray-200 transition-colors">
                            </div>
                        </div>

                        <div class="grid grid-cols-[minmax(0,1fr)_90px_90px] gap-2">
                            <span></span>
                            <span class="text-center text-[10px] text-gray-400">Employee</span>
                            <span class="text-center text-[10px] text-gray-400">Employer</span>
                        </div>
                    </div>
                </div>

                <div class="mt-5 grid grid-cols-[minmax(0,1fr)_120px] items-center gap-3 border-t border-gray-200 pt-4 dark:border-gray-700">
                    <label for="payrollWithholdingTax" class="text-sm font-medium text-gray-600 dark:text-gray-300">Withholding Tax</label>
                    <input id="payrollWithholdingTax" type="number" min="0" max="1000000" step="0.01" value="0"
                        class="payroll-money w-full rounded-lg border border-gray-200 bg-white px-3 py-2 text-right text-sm dark:border-gray-700 dark:bg-gray-900 dark:text-gray-200 transition-colors">
                </div>
            </section>

            <!-- Other Deductions -->
            <section class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm sm:p-5 dark:border-gray-700 dark:bg-gray-800">
                <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
                    <div class="flex items-center gap-3">
                        <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-orange-50 text-orange-600 dark:bg-orange-900/30 dark:text-orange-400">
                            <i class="fa-solid fa-list-check"></i>
                        </div>
                        <div>
                            <h3 class="font-semibold text-gray-900 dark:text-white">Other Deductions</h3>
                            <p class="text-xs text-gray-500 dark:text-gray-400">Additional employee deductions and adjustments</p>
                        </div>
                    </div>
                    <button type="button" id="payrollAddDeductionButton"
                        class="inline-flex items-center gap-2 rounded-lg bg-green-600 px-4 py-2 text-xs font-semibold text-white shadow-sm transition hover:bg-green-700 focus:outline-none focus:ring-2 focus:ring-green-500 focus:ring-offset-2 dark:focus:ring-offset-gray-800 cursor-pointer">
                        <i class="fa-solid fa-plus"></i>
                        Add Deduction
                    </button>
                </div>

                <div class="payroll-deduction-scroll-wrapper max-h-64 overflow-y-auto overflow-x-hidden rounded-md scrollbar-thin scrollbar-thumb-gray-300 scrollbar-track-gray-100 dark:scrollbar-thumb-gray-600 dark:scrollbar-track-gray-800">
                    <table class="w-full text-left text-sm">
                        <thead class="sticky top-0 z-10 bg-gray-50 text-xs uppercase tracking-wide text-gray-500 dark:bg-gray-900 dark:text-gray-100">
                            <tr>
                                <th class="px-4 py-3 font-semibold">Deduction Type</th>
                                <th class="px-4 py-3 text-right font-semibold">Amount</th>
                                <th class="w-12 px-3 py-3 text-center font-semibold">Action</th>
                            </tr>
                        </thead>
                        <tbody id="payrollOtherDeductions" class="divide-y divide-gray-100 dark:divide-gray-700">
                            <tr id="payrollNoDeductions">
                                <td colspan="3" class="px-4 py-10 text-center">
                                    <div class="flex flex-col items-center gap-2">
                                        <div class="flex h-10 w-10 items-center justify-center rounded-full bg-gray-100 text-gray-400 dark:bg-gray-700">
                                            <i class="fa-solid fa-receipt text-lg"></i>
                                        </div>
                                        <span class="text-sm font-medium text-gray-500 dark:text-gray-400">No additional deductions</span>
                                        <span class="text-xs text-gray-400 dark:text-gray-500">Click "Add Deduction" to add an item</span>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>

            <!-- Payroll Summary -->
            <section class="rounded-xl border border-gray-200 bg-white p-4 sm:p-5 dark:border-gray-700 dark:bg-gray-800">
                <div class="mb-4 flex items-center justify-between gap-2">
                    <div class="text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400">Payroll Summary</div>
                    <div class="flex items-center gap-1.5 text-xs text-green-600 dark:text-green-400">
                        <span class="h-2 w-2 rounded-full bg-green-500"></span>
                        Realtime Computation
                    </div>
                </div>
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                    <div>
                        <div class="text-xs text-gray-500 dark:text-gray-400">Gross Pay</div>
                        <div id="payrollSummaryGross" class="mt-1 text-xl font-bold text-gray-900 dark:text-white">₱0.00</div>
                    </div>
                    <div>
                        <div class="text-xs text-gray-500 dark:text-gray-400">Total Deductions</div>
                        <div id="payrollSummaryDeductions" class="mt-1 text-xl font-bold text-red-600 dark:text-red-400">₱0.00</div>
                    </div>
                    <div>
                        <div class="text-xs text-gray-500 dark:text-gray-400">Net Pay</div>
                        <div id="payrollNetPay" class="mt-1 text-2xl font-bold text-green-600 dark:text-green-400">₱0.00</div>
                    </div>
                </div>
            </section>

            <div class="flex flex-col gap-3 sm:flex-row sm:justify-between mt-4 mb-8">
                <div class="flex flex-col gap-3 sm:flex-row">
                    <button type="button" id="payrollGeneratePayslipButton" class="w-full sm:w-auto justify-center inline-flex items-center gap-2 rounded-lg border border-gray-200 bg-white px-4 py-2.5 text-sm font-medium text-gray-600 shadow-sm transition hover:bg-gray-100 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-300 dark:hover:bg-gray-700 cursor-pointer">
                        <i class="fa-solid fa-file-pdf text-red-600"></i>Generate Pay Slip
                    </button>
                    <button type="button" id="payrollGenerateReportButton" class="w-full sm:w-auto justify-center inline-flex items-center gap-2 rounded-lg border border-gray-200 bg-white px-4 py-2.5 text-sm font-medium text-gray-600 shadow-sm transition hover:bg-gray-100 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-300 dark:hover:bg-gray-700 cursor-pointer">
                        <i class="fa-solid fa-file-excel text-green-600"></i>Generate Report
                    </button>
                </div>
                <div class="flex flex-col gap-3 sm:flex-row">
                    <button type="button" id="payrollSaveButton" class="w-full sm:w-auto justify-center inline-flex items-center gap-2 rounded-lg bg-green-600 px-6 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-green-700 focus:outline-none focus:ring-2 focus:ring-green-500 focus:ring-offset-2 dark:focus:ring-offset-gray-900 cursor-pointer">
                        <i class="fa-solid fa-floppy-disk"></i>Save Payroll
                    </button>
                </div>
            </div>
        </div>

        <!-- COLUMN 2: EMPLOYEE SIDEBAR -->
        <aside class="space-y-5 xl:sticky xl:top-18 xl:self-start order-1 xl:order-2">
            <section class="flex max-h-175 min-h-0 flex-col rounded-xl border border-gray-200 bg-white p-4 dark:border-gray-700 dark:bg-gray-800">
                <div class="mb-4 flex shrink-0 items-center justify-between">
                    <div>
                        <h3 class="font-semibold text-gray-900 dark:text-white">Employees</h3>
                        <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">Manage payroll employees</p>
                    </div>
                    <div class="flex h-9 w-9 items-center justify-center rounded-lg bg-green-50 text-green-600 dark:bg-green-900/30 dark:text-green-400">
                        <i class="fa-solid fa-users"></i>
                    </div>
                </div>
                <div class="mb-4 grid shrink-0 grid-cols-2 gap-1 rounded-lg bg-gray-100 p-1 dark:bg-gray-900" role="tablist" aria-label="Employee payroll status">
                    <button type="button" id="payrollPendingTab" role="tab" aria-selected="true" aria-controls="payrollPendingPanel" class="payroll-employee-tab inline-flex min-w-0 cursor-pointer items-center justify-center gap-1.5 rounded-md bg-white px-2 py-2.5 text-sm font-semibold text-green-700 shadow-sm transition-colors dark:bg-gray-700 dark:text-green-400">
                        <i class="fa-solid fa-clock text-xs"></i>
                        <span>Pending</span>
                        <span id="payrollPendingCount" class="rounded-full bg-green-100 px-1.5 py-0.5 text-xs font-semibold text-green-700 dark:bg-green-900/50 dark:text-green-300">0</span>
                    </button>
                    <button type="button" id="payrollDoneTab" role="tab" aria-selected="false" aria-controls="payrollDonePanel" class="payroll-employee-tab inline-flex min-w-0 cursor-pointer items-center justify-center gap-1.5 rounded-md px-2 py-2.5 text-sm font-medium text-gray-500 transition-colors hover:text-gray-700 dark:text-gray-400 dark:hover:text-gray-200">
                        <i class="fa-solid fa-circle-check text-xs"></i>
                        <span>Done</span>
                        <span id="payrollDoneCount" class="rounded-full bg-gray-200 px-1.5 py-0.5 text-xs font-semibold text-gray-600 dark:bg-gray-700 dark:text-gray-300">0</span>
                    </button>
                </div>
                <div id="payrollPendingPanel" role="tabpanel" aria-labelledby="payrollPendingTab" class="flex min-h-0 flex-1 flex-col">
                    <div class="relative mb-3 shrink-0">
                        <i class="fa-solid fa-magnifying-glass absolute left-3 top-1/2 -translate-y-1/2 text-xs text-gray-400"></i>
                        <input id="payrollEmployeeSearch" type="text" placeholder="Search employee..." autocomplete="off" class="w-full rounded-lg border border-gray-200 bg-gray-50 py-2 pl-9 pr-3 text-sm text-gray-700 outline-none transition-colors focus:border-green-500 focus:ring-2 focus:ring-green-500/20 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-200">
                    </div>
                    <div id="payrollPendingEmployees" class="min-h-0 flex-1 space-y-1 overflow-y-auto overscroll-contain scrollbar-thin scrollbar-thumb-gray-300 scrollbar-track-gray-100 dark:scrollbar-thumb-gray-600 dark:scrollbar-track-gray-800">
                        <div class="py-8 text-center text-xs text-gray-400">No employees loaded</div>
                    </div>
                </div>
                <div id="payrollDonePanel" role="tabpanel" aria-labelledby="payrollDoneTab" class="hidden min-h-0 flex-1 flex-col">
                    <div class="relative mb-3 shrink-0">
                        <i class="fa-solid fa-magnifying-glass absolute left-3 top-1/2 -translate-y-1/2 text-xs text-gray-400"></i>
                        <input id="payrollDoneSearch" type="text" placeholder="Search completed payroll..." autocomplete="off" class="w-full rounded-lg border border-gray-200 bg-gray-50 py-2 pl-9 pr-3 text-sm text-gray-700 outline-none transition-colors focus:border-green-500 focus:ring-2 focus:ring-green-500/20 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-200">
                    </div>
                    <div id="payrollDoneEmployees" class="min-h-0 flex-1 space-y-1 overflow-y-auto overscroll-contain scrollbar-thin scrollbar-thumb-gray-300 scrollbar-track-gray-100 dark:scrollbar-thumb-gray-600 dark:scrollbar-track-gray-800">
                        <div class="py-8 text-center text-xs text-gray-400">No completed payroll</div>
                    </div>
                </div>
            </section>
        </aside>
    </div>
    </div>
    </div>