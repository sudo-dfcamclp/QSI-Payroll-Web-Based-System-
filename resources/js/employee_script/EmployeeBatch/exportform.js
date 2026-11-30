import { API } from './config.js';
import Swal from 'sweetalert2';

export function createEmployeeBatchExport({ panel, get }) {

    // ==========================================
    // STATE
    // ==========================================

    let clients = [];
    let employees = [];

    let selectedEmployees = new Set();
    let selectedColumns = new Set();

    let selectedClient = 'all';
    let searchTerm = '';

    let currentPage = 1;
    let lastPage = 1;
    let totalEmployees = 0;

    // Step 2 pagination
    let reviewPage = 1;
    let reviewLastPage = 1;
    let reviewTotal = 0;
    let reviewEmployees = [];

    const perPage = 20;

    let searchTimer = null;
    let requestNumber = 0;
    let reviewRequestNumber = 0;
    let isExporting = false;

    // ==========================================
    // EMPLOYEE MASTER COLUMNS
    // ==========================================

    const employeeFields = [
        'client_id', 'legacy_client_id', 'contact_no', 'badge_no', 'nickname',
        'last_name', 'first_name', 'middle_name', 'suffix_name',
        'birth_date', 'birth_place', 'citizenship', 'gender', 'civil_status',
        'weight', 'height', 'religion',
        'house_no', 'street', 'barangay', 'district', 'city', 'town',
        'contact', 'phone',
        'primary_education', 'secondary_education', 'college', 'degree',
        'major', 'post_grad', 'course',
        'sss_no', 'philhealth_no', 'pagibig_no', 'tin_no',
        'employment_status', 'remarks', 'position', 'branch', 'department',
        'date_hired', 'date_resigned', 'start_contract', 'end_contract',
        'month_no', 'date_reg', 'date_prob',
        'insurance_no', 'agency_fee', 'agency', 'account_no',
        'expanded_tax', 'allowance', 'with_ecol',
        'profile_photo', 'status'
    ];

    const extraFields = ['client_name', 'active_basic_rate'];

    const allColumns = [...employeeFields, ...extraFields];

    allColumns.forEach(column => selectedColumns.add(column));

    // ==========================================
    // HELPERS
    // ==========================================

    function escapeHtml(value) {
        return String(value ?? '').replace(/[&<>"']/g, char => ({
            '&': '&amp;',
            '<': '&lt;',
            '>': '&gt;',
            '"': '&quot;',
            "'": '&#039;'
        })[char]);
    }

    function getRoot() {
        return get('employeeExportRoot');
    }

    function formatColumnName(column) {
        return column
            .replace(/_/g, ' ')
            .replace(/\b\w/g, char => char.toUpperCase());
    }

    function formatValue(value) {
        if (value === null || value === undefined || value === '') {
            return '—';
        }

        if (typeof value === 'boolean') {
            return value ? 'Yes' : 'No';
        }

        if (typeof value === 'object') {
            return JSON.stringify(value);
        }

        return String(value);
    }

    function getEmployeeName(employee) {
        return [
            employee.last_name,
            employee.first_name,
            employee.middle_name,
            employee.suffix_name
        ].filter(Boolean).join(', ');
    }

    function getColumnValue(employee, column) {
        if (column === 'client_name') {
            return employee.client_name || employee.client?.client_name || '';
        }

        if (column === 'active_basic_rate') {
            const rate = employee.active_basic_rate;

            if (!rate || typeof rate !== 'object') {
                return '';
            }

            return Object.entries(rate)
                .map(([key, value]) => `${formatColumnName(key)}: ${formatValue(value)}`)
                .join(' | ');
        }

        return employee[column];
    }

    function showLoading(container, message = 'Loading...') {
        if (!container) return;

        container.innerHTML = `
            <div class="py-10 text-center text-sm text-gray-500 dark:text-gray-400">
                ${escapeHtml(message)}
            </div>
        `;
    }

    function getCsrfToken() {
        return document
            .querySelector('meta[name="csrf-token"]')
            ?.getAttribute('content') || '';
    }

    function isDarkMode() {
        return document.documentElement.classList.contains('dark');
    }

    /**
     * SweetAlert2 base options, dark-mode aware.
     * We keep colors in sync with Tailwind's gray palette.
     */
    function swalBaseOptions() {
        const dark = isDarkMode();

        return {
            background: dark ? '#1f2937' : '#ffffff',      // gray-800 / white
            color: dark ? '#f3f4f6' : '#1f2937',           // gray-100 / gray-800
            customClass: {
                popup: 'employee-export-swal',
                title: 'employee-export-swal-title',
                htmlContainer: 'employee-export-swal-html',
                confirmButton: 'employee-export-swal-confirm',
                cancelButton: 'employee-export-swal-cancel'
            },
            buttonsStyling: false
        };
    }

    // ==========================================
    // STEP 1 MARKUP
    // ==========================================

    function render() {
        return `
            <div id="employeeExportRoot" class="w-full min-h-80">
                ${renderStep1()}
            </div>
        `;
    }

    function renderStep1() {
        return `
            <div class="mb-6">
                <h4 class="text-base font-semibold text-gray-800 dark:text-gray-100">
                    Employee Export
                </h4>

                <p class="mt-2 text-sm text-gray-500 dark:text-gray-400">
                    Select employees from different clients to export their records.
                    Only employees with eligible employment status (A, B, C, P, R)
                    and an active basic rate are displayed.
                </p>
            </div>

            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 mb-5">
                <div>
                    <h5 class="text-sm font-semibold text-gray-800 dark:text-gray-100">
                        Step 1 – Select Employees
                    </h5>

                    <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                        Select employees from any client.
                    </p>
                </div>

                <div class="flex items-center gap-2">
                    <span class="text-xs text-gray-500 dark:text-gray-400">
                        Selected:
                    </span>

                    <span id="employeeExportSelectedCount"
                        class="px-3 py-1 rounded-full text-xs font-semibold bg-blue-100 text-blue-700 dark:bg-blue-900/40 dark:text-blue-300">
                        0 Employees
                    </span>
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 mb-4">
                <div>
                    <label for="employeeExportClientFilter"
                        class="block text-xs font-medium text-gray-600 dark:text-gray-300 mb-1.5">
                        Filter by Client
                    </label>

                    <select id="employeeExportClientFilter"
                        class="w-full px-3 py-2.5 text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 text-gray-800 dark:text-gray-100">
                        <option value="all">All Clients</option>
                    </select>
                </div>

                <div>
                    <label for="employeeExportSearch"
                        class="block text-xs font-medium text-gray-600 dark:text-gray-300 mb-1.5">
                        Search Employee
                    </label>

                    <input type="text" id="employeeExportSearch"
                        placeholder="Search employee name..."
                        autocomplete="off"
                        class="w-full px-3 py-2.5 text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 text-gray-800 dark:text-gray-100">
                </div>
            </div>

            <div class="flex items-center justify-between px-3 py-3 border border-gray-200 dark:border-gray-700 rounded-t-lg bg-gray-50 dark:bg-gray-800">
                <label class="flex items-center gap-2 text-sm font-medium text-gray-700 dark:text-gray-200 cursor-pointer">
                    <input type="checkbox" id="employeeExportSelectAll" class="w-4 h-4 rounded">
                    Select All (Current Page)
                </label>

                <span id="employeeExportResultCount" class="text-xs text-gray-500 dark:text-gray-400">
                    Loading employees...
                </span>
            </div>

            <div id="employeeExportEmployeeList"
                class="border-x border-b border-gray-200 dark:border-gray-700 rounded-b-lg divide-y divide-gray-100 dark:divide-gray-700 max-h-[420px] overflow-y-auto">
                <div class="py-10 text-center text-sm text-gray-500">
                    Loading employees...
                </div>
            </div>

            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 mt-4">
                <p id="employeeExportPageInfo" class="text-xs text-gray-500 dark:text-gray-400">
                    Page 1 of 1
                </p>

                <div class="flex items-center gap-2">
                    <button type="button" id="employeeExportPrevious" disabled
                        class="px-4 py-2 text-xs rounded-lg border border-gray-300 dark:border-gray-600 disabled:opacity-40">
                        Previous
                    </button>

                    <button type="button" id="employeeExportNext" disabled
                        class="px-4 py-2 text-xs rounded-lg border border-gray-300 dark:border-gray-600 disabled:opacity-40">
                        Next
                    </button>
                </div>
            </div>

            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 mt-5">
                <p class="text-xs text-gray-500 dark:text-gray-400">
                    Select the employees you want to include in the export.
                </p>

                <button type="button" id="employeeExportContinue" disabled
                    class="px-5 py-2.5 rounded-lg text-sm font-medium text-white bg-blue-600 hover:bg-blue-700 disabled:bg-gray-300 disabled:cursor-not-allowed">
                    Continue to Review
                </button>
            </div>
        `;
    }

    // ==========================================
    // STEP 1 DISPLAY
    // ==========================================

    function updateSelectedCount() {
        const count = get('employeeExportSelectedCount');
        const continueButton = get('employeeExportContinue');

        if (count) {
            count.textContent = `${selectedEmployees.size.toLocaleString()} Employees`;
        }

        if (continueButton) {
            continueButton.disabled = selectedEmployees.size === 0;
        }
    }

    function displayEmployees() {
        const container = get('employeeExportEmployeeList');
        const resultCount = get('employeeExportResultCount');
        const selectAll = get('employeeExportSelectAll');

        if (!container) return;

        if (resultCount) {
            resultCount.textContent = `${totalEmployees.toLocaleString()} Employees Found`;
        }

        if (!employees.length) {
            container.innerHTML = `
                <div class="py-10 text-center text-sm text-gray-500">
                    No eligible employees found.
                </div>
            `;

            if (selectAll) {
                selectAll.checked = false;
                selectAll.indeterminate = false;
            }

            return;
        }

        container.innerHTML = employees.map(employee => {
            const employeeId = String(employee.emp_id);
            const isSelected = selectedEmployees.has(employeeId);
            const fullName = getEmployeeName(employee);

            const clientName =
                employee.client?.client_name ||
                employee.client_name ||
                'Unknown Client';

            const activeRate = Array.isArray(employee.basic_rates)
                ? employee.basic_rates[0]
                : null;

            const rateBasis = activeRate?.rate_basis || '';

            const rateAmount =
                activeRate?.monthly_rate ??
                activeRate?.daily_rate ??
                activeRate?.hourly_rate ??
                null;

            const rateLabel = rateAmount !== null
                ? `${Number(rateAmount).toLocaleString(undefined, {
                    minimumFractionDigits: 2,
                    maximumFractionDigits: 2
                })} (${escapeHtml(rateBasis || 'rate')})`
                : 'No rate details';

            return `
                <label class="flex items-center gap-3 px-3 py-3 hover:bg-gray-50 dark:hover:bg-gray-800/70 cursor-pointer">
                    <input type="checkbox"
                        class="employee-export-checkbox w-4 h-4 rounded"
                        data-employee-id="${escapeHtml(employeeId)}"
                        ${isSelected ? 'checked' : ''}>

                    <div class="flex-1 min-w-0">
                        <p class="text-sm font-medium text-gray-800 dark:text-gray-100 truncate">
                            ${escapeHtml(fullName)}
                        </p>

                        <p class="mt-0.5 text-xs text-gray-500 dark:text-gray-400 truncate">
                            ${escapeHtml(clientName)}
                            &middot;
                            ${rateLabel}
                        </p>
                    </div>

                    <span class="px-2 py-0.5 rounded-full text-[10px] font-semibold bg-emerald-100 text-emerald-700">
                        Eligible
                    </span>
                </label>
            `;
        }).join('');

        if (selectAll) {
            const selectedVisible = employees.filter(employee =>
                selectedEmployees.has(String(employee.emp_id))
            ).length;

            selectAll.checked = selectedVisible === employees.length;
            selectAll.indeterminate =
                selectedVisible > 0 && selectedVisible < employees.length;
        }
    }

    function displayClients() {
        const select = get('employeeExportClientFilter');

        if (!select) return;

        select.innerHTML = `
            <option value="all">All Clients</option>
            ${clients.map(client => `
                <option value="${escapeHtml(client.client_id)}">
                    ${escapeHtml(client.client_name)}
                </option>
            `).join('')}
        `;

        select.value = selectedClient;
    }

    function updatePagination() {
        const pageInfo = get('employeeExportPageInfo');
        const previousButton = get('employeeExportPrevious');
        const nextButton = get('employeeExportNext');

        if (pageInfo) {
            pageInfo.textContent = `Page ${currentPage} of ${lastPage}`;
        }

        if (previousButton) {
            previousButton.disabled = currentPage <= 1;
        }

        if (nextButton) {
            nextButton.disabled = currentPage >= lastPage;
        }
    }

    // ==========================================
    // STEP 1 API
    // ==========================================

    async function loadEmployees() {
        const container = get('employeeExportEmployeeList');

        if (!container) return;

        const thisRequest = ++requestNumber;

        showLoading(container, 'Loading employees...');

        const selectAll = get('employeeExportSelectAll');

        if (selectAll) {
            selectAll.checked = false;
            selectAll.indeterminate = false;
        }

        try {
            const params = new URLSearchParams({
                search: searchTerm,
                client_id: selectedClient,
                page: String(currentPage),
                per_page: String(perPage)
            });

            const response = await fetch(
                `${API.employees}?${params.toString()}`,
                { headers: { Accept: 'application/json' } }
            );

            if (!response.ok) {
                throw new Error(`Failed to load employees. HTTP ${response.status}`);
            }

            const data = await response.json();

            if (thisRequest !== requestNumber) return;

            if (!data.success) {
                throw new Error('Unable to retrieve employees.');
            }

            employees = data.employees || [];

            const pagination = data.pagination || {};

            currentPage = Number(pagination.current_page || 1);
            lastPage = Number(pagination.last_page || 1);
            totalEmployees = Number(pagination.total || 0);

            displayEmployees();
            updatePagination();
            updateSelectedCount();

        } catch (error) {
            if (thisRequest !== requestNumber) return;

            console.error('[Employee Export]', error);

            container.innerHTML = `
                <div class="py-10 text-center text-sm text-red-500">
                    ${escapeHtml(error.message)}
                </div>
            `;

            employees = [];
            totalEmployees = 0;

            updatePagination();
            updateSelectedCount();
        }
    }

    async function loadClients() {
        const response = await fetch(API.clients, {
            headers: { Accept: 'application/json' }
        });

        if (!response.ok) {
            throw new Error(`Failed to load clients. HTTP ${response.status}`);
        }

        const data = await response.json();

        if (!data.success) {
            throw new Error('Unable to retrieve clients.');
        }

        clients = data.clients || [];

        displayClients();
    }

    async function loadData() {
        try {
            await loadClients();
            await loadEmployees();
        } catch (error) {
            console.error('[Employee Export]', error);

            const container = get('employeeExportEmployeeList');

            if (container) {
                container.innerHTML = `
                    <div class="py-10 text-center text-sm text-red-500">
                        ${escapeHtml(error.message)}
                    </div>
                `;
            }
        }
    }

    // ==========================================
    // STEP 2 MARKUP
    // ==========================================

    function renderReview() {
        return `
            <div class="mb-5">
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                    <div>
                        <h4 class="text-base font-semibold text-gray-800 dark:text-gray-100">
                            Step 2 – Review Selected Employees
                        </h4>

                        <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                            Choose which employee information columns to include in Excel.
                        </p>
                    </div>

                    <div class="px-3 py-2 rounded-lg bg-blue-50 dark:bg-blue-900/30">
                        <p class="text-xs text-blue-600 dark:text-blue-300">
                            Total Selected
                        </p>

                        <p id="employeeReviewTotal"
                            class="text-lg font-bold text-blue-700 dark:text-blue-200">
                            ${selectedEmployees.size.toLocaleString()}
                        </p>
                    </div>
                </div>
            </div>

            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 mb-3">
                <div>
                    <p class="text-sm font-semibold text-gray-700 dark:text-gray-200">
                        Export Columns
                    </p>

                    <p class="text-xs text-gray-500 dark:text-gray-400">
                        Check the columns you want to include in Excel.
                    </p>
                </div>

                <div class="flex items-center gap-2">
                    <button type="button" id="employeeReviewSelectAllColumns"
                        class="text-xs px-3 py-2 rounded-lg border border-gray-300 dark:border-gray-600">
                        Select All Columns
                    </button>

                    <button type="button" id="employeeReviewClearColumns"
                        class="text-xs px-3 py-2 rounded-lg border border-gray-300 dark:border-gray-600">
                        Clear All
                    </button>
                </div>
            </div>

            <div class="border border-gray-200 dark:border-gray-700 rounded-lg overflow-hidden">
                <div class="overflow-auto max-h-[600px]">
                    <table class="min-w-max w-full text-xs text-left">
                        <thead id="employeeReviewTableHead"
                            class="sticky top-0 z-20 bg-gray-100 dark:bg-gray-800">
                        </thead>

                        <tbody id="employeeReviewTableBody"
                            class="divide-y divide-gray-100 dark:divide-gray-700">
                            <tr>
                                <td class="px-4 py-10 text-center text-gray-500">
                                    Loading selected employees...
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 mt-4">
                <p id="employeeReviewPageInfo" class="text-xs text-gray-500 dark:text-gray-400">
                    Page 1 of 1
                </p>

                <div class="flex items-center gap-2">
                    <button type="button" id="employeeReviewPrevious" disabled
                        class="px-4 py-2 text-xs rounded-lg border border-gray-300 dark:border-gray-600 disabled:opacity-40">
                        Previous
                    </button>

                    <button type="button" id="employeeReviewNext" disabled
                        class="px-4 py-2 text-xs rounded-lg border border-gray-300 dark:border-gray-600 disabled:opacity-40">
                        Next
                    </button>
                </div>
            </div>

            <div class="flex flex-col-reverse sm:flex-row sm:items-center sm:justify-between gap-3 mt-6">
                <button type="button" id="employeeReviewBack"
                    class="px-5 py-2.5 rounded-lg text-sm font-medium border border-gray-300 dark:border-gray-600 text-gray-700 dark:text-gray-200">
                    Back to Select Employees
                </button>

                <button type="button" id="employeeReviewContinue"
                    class="px-5 py-2.5 rounded-lg text-sm font-medium text-white bg-blue-600 hover:bg-blue-700 disabled:bg-gray-300 disabled:cursor-not-allowed">
                    Continue to Export
                </button>
            </div>
        `;
    }

    // ==========================================
    // STEP 2 TABLE
    // ==========================================

    function renderReviewTable() {
        const head = get('employeeReviewTableHead');
        const body = get('employeeReviewTableBody');

        if (!head || !body) return;

        const columns = allColumns;

        head.innerHTML = `
            <tr>
                <th class="sticky left-0 z-30 px-3 py-3 bg-gray-100 dark:bg-gray-800 border-b border-r border-gray-200 dark:border-gray-700 whitespace-nowrap">
                    Employee
                </th>

                ${columns.map(column => {
                    const checked = selectedColumns.has(column);

                    return `
                        <th class="px-3 py-3 border-b border-r border-gray-200 dark:border-gray-700 whitespace-nowrap align-top">
                            <label class="flex items-center gap-2 cursor-pointer">
                                <input type="checkbox"
                                    class="employee-review-column-checkbox w-3.5 h-3.5 rounded"
                                    data-column="${escapeHtml(column)}"
                                    ${checked ? 'checked' : ''}>

                                <span class="font-semibold text-gray-700 dark:text-gray-200">
                                    ${escapeHtml(formatColumnName(column))}
                                </span>
                            </label>
                        </th>
                    `;
                }).join('')}

                <th class="px-3 py-3 border-b border-gray-200 dark:border-gray-700 whitespace-nowrap">
                    Action
                </th>
            </tr>
        `;

        if (!reviewEmployees.length) {
            body.innerHTML = `
                <tr>
                    <td colspan="${columns.length + 2}"
                        class="px-4 py-10 text-center text-gray-500">
                        No selected employees found.
                    </td>
                </tr>
            `;

            return;
        }

        body.innerHTML = reviewEmployees.map(employee => {
            const employeeId = String(employee.emp_id);
            const employeeName = getEmployeeName(employee);

            return `
                <tr class="hover:bg-gray-50 dark:hover:bg-gray-800/60">
                    <td class="sticky left-0 z-10 px-3 py-3 bg-white dark:bg-gray-900 border-r border-gray-200 dark:border-gray-700 whitespace-nowrap">
                        <div class="font-semibold text-gray-800 dark:text-gray-100">
                            ${escapeHtml(employeeName)}
                        </div>

                        <div class="text-[10px] text-gray-500">
                            ID: ${escapeHtml(employeeId)}
                        </div>
                    </td>

                    ${columns.map(column => {
                        const value = getColumnValue(employee, column);

                        return `
                            <td class="px-3 py-3 border-r border-gray-100 dark:border-gray-700 text-gray-600 dark:text-gray-300 max-w-[280px]">
                                <div class="truncate" title="${escapeHtml(formatValue(value))}">
                                    ${escapeHtml(formatValue(value))}
                                </div>
                            </td>
                        `;
                    }).join('')}

                    <td class="px-3 py-3 text-center">
                        <button type="button"
                            class="employee-review-remove text-red-600 hover:text-red-700 font-medium whitespace-nowrap"
                            data-employee-id="${escapeHtml(employeeId)}">
                            Remove
                        </button>
                    </td>
                </tr>
            `;
        }).join('');
    }

    function updateReviewPagination() {
        const pageInfo = get('employeeReviewPageInfo');
        const previous = get('employeeReviewPrevious');
        const next = get('employeeReviewNext');
        const total = get('employeeReviewTotal');

        if (pageInfo) {
            pageInfo.textContent =
                `Page ${reviewPage} of ${reviewLastPage} · ${reviewTotal.toLocaleString()} Employees`;
        }

        if (previous) {
            previous.disabled = reviewPage <= 1;
        }

        if (next) {
            next.disabled = reviewPage >= reviewLastPage;
        }

        if (total) {
            total.textContent = selectedEmployees.size.toLocaleString();
        }
    }

    // ==========================================
    // STEP 2 API
    // ==========================================

    async function loadReviewEmployees() {
        const body = get('employeeReviewTableBody');

        if (!body) return;

        const thisRequest = ++reviewRequestNumber;

        showLoading(body, 'Loading selected employee records...');

        try {
            const response = await fetch(API.review, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': getCsrfToken()
                },
                body: JSON.stringify({
                    ids: Array.from(selectedEmployees),
                    page: reviewPage
                })
            });

            if (!response.ok) {
                const errorData = await response.json().catch(() => ({}));

                throw new Error(
                    errorData.message ||
                    `Failed to load review employees. HTTP ${response.status}`
                );
            }

            const data = await response.json();

            if (thisRequest !== reviewRequestNumber) return;

            if (!data.success) {
                throw new Error('Unable to retrieve review employees.');
            }

            reviewEmployees = data.employees || [];

            const pagination = data.pagination || {};

            reviewPage = Number(pagination.current_page || 1);
            reviewLastPage = Number(pagination.last_page || 1);
            reviewTotal = Number(pagination.total || 0);

            renderReviewTable();
            updateReviewPagination();

        } catch (error) {
            if (thisRequest !== reviewRequestNumber) return;

            console.error('[Employee Review]', error);

            body.innerHTML = `
                <tr>
                    <td colspan="${allColumns.length + 2}"
                        class="px-4 py-10 text-center text-red-500">
                        ${escapeHtml(error.message)}
                    </td>
                </tr>
            `;
        }
    }

    // ==========================================
    // STEP 3 – EXPORT EXCEL (SweetAlert2 + fake progress)
    // ==========================================

    function createProgressModalHtml() {
        const dark = isDarkMode();

        const trackBg = dark ? '#374151' : '#e5e7eb';   // gray-700 / gray-200
        const barFrom = dark ? '#3b82f6' : '#2563eb';   // blue-500 / blue-600
        const barTo   = dark ? '#60a5fa' : '#3b82f6';   // blue-400 / blue-500
        const textClr = dark ? '#9ca3af' : '#6b7280';   // gray-400 / gray-500

        return `
            <div class="swal-export-progress-wrap" style="text-align:left;width:100%;">
                <p id="swalExportProgressLabel"
                   style="font-size:12px;margin-bottom:8px;color:${textClr};">
                    Preparing employees...
                </p>

                <div style="width:100%;height:10px;border-radius:9999px;background:${trackBg};overflow:hidden;">
                    <div id="swalExportProgressBar"
                         style="height:100%;width:0%;border-radius:9999px;
                                background:linear-gradient(90deg,${barFrom},${barTo});
                                transition:width 0.25s ease;">
                    </div>
                </div>

                <p id="swalExportProgressPercent"
                   style="margin-top:8px;font-size:12px;font-weight:600;color:${dark ? '#e5e7eb' : '#374151'};text-align:right;">
                    0%
                </p>
            </div>
        `;
    }

    function startFakeProgress() {
        let progress = 0;
        let intervalId = null;

        const labels = [
            { at: 0,  text: 'Preparing employees...' },
            { at: 15, text: 'Gathering employee records...' },
            { at: 35, text: 'Formatting columns...' },
            { at: 55, text: 'Building spreadsheet...' },
            { at: 75, text: 'Applying styles...' },
            { at: 90, text: 'Finalizing workbook...' }
        ];

        const update = () => {
            const bar = document.getElementById('swalExportProgressBar');
            const percentText = document.getElementById('swalExportProgressPercent');
            const label = document.getElementById('swalExportProgressLabel');

            if (!bar) return;

            bar.style.width = `${progress}%`;

            if (percentText) {
                percentText.textContent = `${Math.floor(progress)}%`;
            }

            if (label) {
                const active = [...labels]
                    .reverse()
                    .find(item => progress >= item.at);

                if (active) {
                    label.textContent = active.text;
                }
            }
        };

        intervalId = setInterval(() => {
            // Asymptotically approach 90% while waiting
            if (progress < 90) {
                const step = Math.max(0.5, (90 - progress) * 0.06);
                progress = Math.min(90, progress + step);
                update();
            }
        }, 200);

        return {
            finish() {
                clearInterval(intervalId);

                const bar = document.getElementById('swalExportProgressBar');
                const percentText = document.getElementById('swalExportProgressPercent');
                const label = document.getElementById('swalExportProgressLabel');

                if (bar) bar.style.width = '100%';
                if (percentText) percentText.textContent = '100%';
                if (label) label.textContent = 'Done!';

                return new Promise(resolve => setTimeout(resolve, 300));
            },
            stop() {
                clearInterval(intervalId);
            }
        };
    }

    async function exportExcel() {
        if (isExporting) return;

        const selectedIds = Array.from(selectedEmployees);
        const columns = Array.from(selectedColumns);

        if (!selectedIds.length) {
            await Swal.fire({
                ...swalBaseOptions(),
                icon: 'warning',
                title: 'No employees selected',
                text: 'Please select at least one employee.',
                confirmButtonText: 'OK'
            });
            return;
        }

        if (!columns.length) {
            await Swal.fire({
                ...swalBaseOptions(),
                icon: 'warning',
                title: 'No columns selected',
                text: 'Please select at least one export column.',
                confirmButtonText: 'OK'
            });
            return;
        }

        const continueButton = get('employeeReviewContinue');

        isExporting = true;

        if (continueButton) {
            continueButton.disabled = true;
            continueButton.textContent = 'Generating Excel...';
        }

        // Show SweetAlert2 generating modal
        Swal.fire({
            ...swalBaseOptions(),
            title: 'Generating Employee Info',
            html: createProgressModalHtml(),
            allowOutsideClick: false,
            allowEscapeKey: false,
            allowEnterKey: false,
            showConfirmButton: false,
            showCancelButton: false,
            didOpen: () => {
                // Modal is open, progress interval will start below
            }
        });

        const progress = startFakeProgress();

        try {
            const response = await fetch(API.export, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                    'X-CSRF-TOKEN': getCsrfToken()
                },
                body: JSON.stringify({
                    ids: selectedIds,
                    columns: columns
                })
            });

            if (!response.ok) {
                let message = `Failed to generate export. HTTP ${response.status}`;

                try {
                    const errorData = await response.json();

                    if (errorData?.message) {
                        message = errorData.message;
                    }
                } catch (_) {}

                throw new Error(message);
            }

            // Read filename from Content-Disposition if present.
            const disposition = response.headers.get('Content-Disposition') || '';
            const match = /filename\*?=(?:UTF-8'')?"?([^";]+)"?/i.exec(disposition);

            const filename = match
                ? decodeURIComponent(match[1])
                : `employee-export-${Date.now()}.xlsx`;

            const blob = await response.blob();

            // Let the fake progress bar finish, then trigger the download
            await progress.finish();

            const url = URL.createObjectURL(blob);
            const link = document.createElement('a');

            link.href = url;
            link.download = filename;
            document.body.appendChild(link);
            link.click();
            link.remove();

            URL.revokeObjectURL(url);

            // Close the generating modal and show success toast
            Swal.close();

            Swal.fire({
                ...swalBaseOptions(),
                icon: 'success',
                title: 'Export Ready',
                text: 'Your Excel file has been generated successfully.',
                confirmButtonText: 'OK',
                timer: 2500,
                timerProgressBar: true
            });

        } catch (error) {
            progress.stop();

            console.error('[Employee Export]', error);

            Swal.close();

            Swal.fire({
                ...swalBaseOptions(),
                icon: 'error',
                title: 'Export Failed',
                text: error.message || 'Unable to generate export.',
                confirmButtonText: 'OK'
            });

        } finally {
            isExporting = false;

            if (continueButton) {
                continueButton.disabled = false;
                continueButton.textContent = 'Continue to Export';
            }
        }
    }

    // ==========================================
    // STEP SWITCHING
    // ==========================================

    async function showReviewStep() {
        if (!selectedEmployees.size) return;

        reviewPage = 1;

        const root = getRoot();

        if (!root) return;

        root.innerHTML = renderReview();

        mountReviewEvents();

        await loadReviewEmployees();
    }

    function showSelectionStep() {
        const root = getRoot();

        if (!root) return;

        root.innerHTML = renderStep1();

        mountStep1Events();

        displayClients();
        displayEmployees();
        updatePagination();
        updateSelectedCount();
    }

    // ==========================================
    // STEP 1 EVENTS
    // ==========================================

    function mountStep1Events() {
        const clientFilter = get('employeeExportClientFilter');
        const searchInput = get('employeeExportSearch');
        const employeeList = get('employeeExportEmployeeList');
        const selectAll = get('employeeExportSelectAll');

        const previousButton = get('employeeExportPrevious');
        const nextButton = get('employeeExportNext');
        const continueButton = get('employeeExportContinue');

        if (
            !clientFilter ||
            !searchInput ||
            !employeeList ||
            !selectAll ||
            !previousButton ||
            !nextButton ||
            !continueButton
        ) {
            console.error('[Employee Export] Required elements not found.');
            return;
        }

        clientFilter.addEventListener('change', event => {
            selectedClient = event.target.value;
            currentPage = 1;
            loadEmployees();
        });

        searchInput.value = searchTerm;

        searchInput.addEventListener('input', event => {
            searchTerm = event.target.value.trim();
            currentPage = 1;

            clearTimeout(searchTimer);

            searchTimer = setTimeout(() => {
                loadEmployees();
            }, 350);
        });

        selectAll.addEventListener('change', event => {
            employees.forEach(employee => {
                const id = String(employee.emp_id);

                if (event.target.checked) {
                    selectedEmployees.add(id);
                } else {
                    selectedEmployees.delete(id);
                }
            });

            displayEmployees();
            updateSelectedCount();
        });

        employeeList.addEventListener('change', event => {
            if (!event.target.matches('.employee-export-checkbox')) return;

            const employeeId = event.target.dataset.employeeId;

            if (event.target.checked) {
                selectedEmployees.add(employeeId);
            } else {
                selectedEmployees.delete(employeeId);
            }

            displayEmployees();
            updateSelectedCount();
        });

        previousButton.addEventListener('click', () => {
            if (currentPage <= 1) return;
            currentPage--;
            loadEmployees();
        });

        nextButton.addEventListener('click', () => {
            if (currentPage >= lastPage) return;
            currentPage++;
            loadEmployees();
        });

        continueButton.addEventListener('click', () => showReviewStep());
    }

    // ==========================================
    // STEP 2 EVENTS
    // ==========================================

    function mountReviewEvents() {
        const root = getRoot();

        if (!root) return;

        const backButton = get('employeeReviewBack');
        const previousButton = get('employeeReviewPrevious');
        const nextButton = get('employeeReviewNext');

        const selectAllColumns = get('employeeReviewSelectAllColumns');
        const clearColumns = get('employeeReviewClearColumns');

        const continueButton = get('employeeReviewContinue');

        backButton?.addEventListener('click', () => showSelectionStep());

        previousButton?.addEventListener('click', () => {
            if (reviewPage <= 1) return;
            reviewPage--;
            loadReviewEmployees();
        });

        nextButton?.addEventListener('click', () => {
            if (reviewPage >= reviewLastPage) return;
            reviewPage++;
            loadReviewEmployees();
        });

        selectAllColumns?.addEventListener('click', () => {
            allColumns.forEach(column => selectedColumns.add(column));
            renderReviewTable();
        });

        clearColumns?.addEventListener('click', () => {
            selectedColumns.clear();
            renderReviewTable();
        });

        root.addEventListener('change', event => {
            if (!event.target.matches('.employee-review-column-checkbox')) return;

            const column = event.target.dataset.column;

            if (event.target.checked) {
                selectedColumns.add(column);
            } else {
                selectedColumns.delete(column);
            }
        });

        root.addEventListener('click', event => {
            const removeButton = event.target.closest('.employee-review-remove');

            if (!removeButton) return;

            const employeeId = String(removeButton.dataset.employeeId);

            selectedEmployees.delete(employeeId);

            if (selectedEmployees.size === 0) {
                showSelectionStep();
                return;
            }

            if (reviewEmployees.length === 1 && reviewPage > 1) {
                reviewPage--;
            }

            loadReviewEmployees();
        });

        // Continue to Export now triggers SweetAlert2 generating modal
        continueButton?.addEventListener('click', () => exportExcel());
    }

    // ==========================================
    // INITIAL MOUNT
    // ==========================================

    function mount() {
        mountStep1Events();
        updateSelectedCount();
        loadData();
    }

    return {
        render,
        mount
    };
}