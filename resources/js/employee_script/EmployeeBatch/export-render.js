
// Employee Batch Export: HTML rendering and display helpers.

// Employee fields included in the export.
// Removed fields:
// client_id, legacy_client_id, contact_no, badge_no,
// last_name, first_name, middle_name, suffix_name,
// remarks, agency_fee, agency, expanded_tax, allowance,
// with_ecol, profile_photo, status

export const employeeFields = [
    'nickname',
    'birth_date', 'birth_place', 'citizenship', 'gender', 'civil_status',
    'weight', 'height', 'religion',

    'house_no', 'street', 'barangay', 'district', 'city', 'town',
    'contact', 'phone',

    'primary_education', 'secondary_education', 'college', 'degree',
    'major', 'post_grad', 'course',

    'sss_no', 'philhealth_no', 'pagibig_no', 'tin_no',

    'employment_status', 'position', 'branch', 'department',

    'date_hired', 'date_resigned', 'start_contract', 'end_contract',
    'month_no', 'date_reg', 'date_prob',

    'insurance_no', 'account_no'
];

// Fixed column order:
// 1. Client Name
// 2. Name
// 3. Remaining employee fields
// 4. Active Basic Rate

export const extraFields = [
    'client_name',
    'employee_name',
    'active_basic_rate'
];

export const allColumns = [
    ...extraFields.slice(0, 2),
    ...employeeFields,
    'active_basic_rate'
];

export function escapeHtml(value) {
    return String(value ?? '').replace(/[&<>"']/g, char => ({
        '&': '&amp;',
        '<': '&lt;',
        '>': '&gt;',
        '"': '&quot;',
        "'": '&#039;'
    })[char]);
}

export function formatColumnName(column) {
    if (column === 'client_name') return 'Client Name';
    if (column === 'employee_name') return 'Name';

    return column
        .replace(/_/g, ' ')
        .replace(/\b\w/g, char => char.toUpperCase());
}

export function formatValue(value) {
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

// Employee name format:
// LAST NAME, FIRST NAME MIDDLE NAME SUFFIX
//
// Example:
// PORRAS, MARK ANDREW E.

export function getEmployeeName(employee) {
    const lastName = String(employee.last_name || '').trim();
    const firstName = String(employee.first_name || '').trim();
    const middleName = String(employee.middle_name || '').trim();
    const suffixName = String(employee.suffix_name || '').trim();

    const firstNameParts = [
        firstName,
        middleName,
        suffixName
    ].filter(Boolean);

    const completeFirstName = firstNameParts.join(' ');

    if (lastName && completeFirstName) {
        return `${lastName}, ${completeFirstName}`;
    }

    return lastName || completeFirstName || '';
}

export function getColumnValue(employee, column) {
    // Client Name
    if (column === 'client_name') {
        return employee.client_name
            || employee.client?.client_name
            || '';
    }

    // Combined Employee Name
    if (column === 'employee_name') {
        return getEmployeeName(employee);
    }

    // Active Basic Rate
    if (column === 'active_basic_rate') {
        const rate = employee.active_basic_rate;

        if (!rate || typeof rate !== 'object') {
            return '';
        }

        return Object.entries(rate)
            .map(([key, value]) =>
                `${formatColumnName(key)}: ${formatValue(value)}`
            )
            .join(' | ');
    }

    return employee[column];
}

export function renderExportRoot() {
    return `
        <div id="employeeExportRoot" class="w-full min-h-80">
            ${renderStep1()}
        </div>
    `;
}

export function renderStep1() {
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

                <input type="text"
                    id="employeeExportSearch"
                    placeholder="Search employee name..."
                    autocomplete="off"
                    class="w-full px-3 py-2.5 text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 text-gray-800 dark:text-gray-100">
            </div>
        </div>

        <div class="flex items-center justify-between px-3 py-3 border border-gray-200 dark:border-gray-700 rounded-t-lg bg-gray-50 dark:bg-gray-800">
            <label class="flex items-center gap-2 text-sm font-medium text-gray-700 dark:text-gray-200 cursor-pointer">
                <input type="checkbox"
                    id="employeeExportSelectAll"
                    class="w-4 h-4 rounded">

                Select All (Current Page)
            </label>

            <span id="employeeExportResultCount"
                class="text-xs text-gray-500 dark:text-gray-400">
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
            <p id="employeeExportPageInfo"
                class="text-xs text-gray-500 dark:text-gray-400">
                Page 1 of 1
            </p>

            <div class="flex items-center gap-2">
                <button type="button"
                    id="employeeExportPrevious"
                    disabled
                    class="px-4 py-2 text-xs rounded-lg border border-gray-300 dark:border-gray-600 disabled:opacity-40">
                    Previous
                </button>

                <button type="button"
                    id="employeeExportNext"
                    disabled
                    class="px-4 py-2 text-xs rounded-lg border border-gray-300 dark:border-gray-600 disabled:opacity-40">
                    Next
                </button>
            </div>
        </div>

        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 mt-5">
            <p class="text-xs text-gray-500 dark:text-gray-400">
                Select the employees you want to include in the export.
            </p>

            <button type="button"
                id="employeeExportContinue"
                disabled
                class="px-5 py-2.5 rounded-lg text-sm font-medium text-white bg-blue-600 hover:bg-blue-700 disabled:bg-gray-300 disabled:cursor-not-allowed">
                Continue to Review
            </button>
        </div>
    `;
}

export function renderReview(selectedCount) {
    return `
        <div class="mb-5">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                <div>
                    <h4 class="text-base font-semibold text-gray-800 dark:text-gray-100">
                        Step 2 – Review Selected Employees
                    </h4>

                    <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                        Review the selected employee information before exporting to Excel.
                    </p>
                </div>

                <div class="px-3 py-2 rounded-lg bg-blue-50 dark:bg-blue-900/30">
                    <p class="text-xs text-blue-600 dark:text-blue-300">
                        Total Selected
                    </p>

                    <p id="employeeReviewTotal"
                        class="text-lg font-bold text-blue-700 dark:text-blue-200">
                        ${Number(selectedCount).toLocaleString()}
                    </p>
                </div>
            </div>
        </div>

        <div class="mb-3">
            <p class="text-sm font-semibold text-gray-700 dark:text-gray-200">
                Export Columns
            </p>

            <p class="text-xs text-gray-500 dark:text-gray-400">
                The export uses the predefined columns and their fixed order.
            </p>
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
                            <td colspan="${allColumns.length + 2}"
                                class="px-4 py-10 text-center text-gray-500">
                                Loading selected employees...
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 mt-4">
            <p id="employeeReviewPageInfo"
                class="text-xs text-gray-500 dark:text-gray-400">
                Page 1 of 1
            </p>

            <div class="flex items-center gap-2">
                <button type="button"
                    id="employeeReviewPrevious"
                    disabled
                    class="px-4 py-2 text-xs rounded-lg border border-gray-300 dark:border-gray-600 disabled:opacity-40">
                    Previous
                </button>

                <button type="button"
                    id="employeeReviewNext"
                    disabled
                    class="px-4 py-2 text-xs rounded-lg border border-gray-300 dark:border-gray-600 disabled:opacity-40">
                    Next
                </button>
            </div>
        </div>

        <div class="flex flex-col-reverse sm:flex-row sm:items-center sm:justify-between gap-3 mt-6">
            <button type="button"
                id="employeeReviewBack"
                class="px-5 py-2.5 rounded-lg text-sm font-medium border border-gray-300 dark:border-gray-600 text-gray-700 dark:text-gray-200">
                Back to Select Employees
            </button>

            <button type="button"
                id="employeeReviewContinue"
                class="px-5 py-2.5 rounded-lg text-sm font-medium text-white bg-blue-600 hover:bg-blue-700 disabled:bg-gray-300 disabled:cursor-not-allowed">
                Continue to Export
            </button>
        </div>
    `;
}

export function displayEmployees({
    get,
    employees,
    selectedEmployees,
    totalEmployees,
    getEmployeeName
}) {
    const container = get('employeeExportEmployeeList');
    const resultCount = get('employeeExportResultCount');
    const selectAll = get('employeeExportSelectAll');

    if (!container) return;

    if (resultCount) {
        resultCount.textContent =
            `${Number(totalEmployees).toLocaleString()} Employees Found`;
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

        const clientName =
            employee.client?.client_name
            || employee.client_name
            || 'Unknown Client';

        const activeRate = Array.isArray(employee.basic_rates)
            ? employee.basic_rates[0]
            : null;

        const rateBasis = activeRate?.rate_basis || '';

        const rateAmount =
            activeRate?.monthly_rate
            ?? activeRate?.daily_rate
            ?? activeRate?.hourly_rate
            ?? null;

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
                        ${escapeHtml(getEmployeeName(employee))}
                    </p>

                    <p class="mt-0.5 text-xs text-gray-500 dark:text-gray-400 truncate">
                        ${escapeHtml(clientName)} &middot; ${rateLabel}
                    </p>
                </div>

                <span class="px-2 py-0.5 rounded-full text-[10px] font-semibold bg-emerald-100 text-emerald-700">
                    Eligible
                </span>
            </label>
        `;
    }).join('');

    const selectedVisible = employees.filter(employee =>
        selectedEmployees.has(String(employee.emp_id))
    ).length;

    if (selectAll) {
        selectAll.checked = selectedVisible === employees.length;

        selectAll.indeterminate =
            selectedVisible > 0
            && selectedVisible < employees.length;
    }
}

export function displayClients({ get, clients, selectedClient }) {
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

export function updateSelectionUI({
    get,
    selectedEmployees,
    currentPage,
    lastPage
}) {
    const count = get('employeeExportSelectedCount');
    const continueButton = get('employeeExportContinue');

    if (count) {
        count.textContent =
            `${selectedEmployees.size.toLocaleString()} Employees`;
    }

    if (continueButton) {
        continueButton.disabled = selectedEmployees.size === 0;
    }

    const pageInfo = get('employeeExportPageInfo');
    const previous = get('employeeExportPrevious');
    const next = get('employeeExportNext');

    if (pageInfo) {
        pageInfo.textContent = `Page ${currentPage} of ${lastPage}`;
    }

    if (previous) {
        previous.disabled = currentPage <= 1;
    }

    if (next) {
        next.disabled = currentPage >= lastPage;
    }
}
