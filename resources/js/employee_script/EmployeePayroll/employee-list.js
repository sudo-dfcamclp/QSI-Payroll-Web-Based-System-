// employee-list.js
export function createEmployeeList({
    panel, view, get, clientId, periodId,
    getComputation, getPayrollRetrieval, getOtherDeductionManager,
    formHelpers, previewRenderer, cutoffControls, getDeductions,
    refreshActionButtons,
}) {
    let currentSearch = '';
    let currentPage = 1;

    function renderEmployee(employee, list, status) {
        const button = document.createElement('button');
        const name = [employee.last_name, employee.first_name, employee.middle_name].filter(Boolean).join(', ');

        button.type = 'button';
        button.dataset.employeeName = name;
        button.dataset.employeeId = String(employee.emp_id ?? '');
        button.dataset.payrollListStatus = status;
        button.className = ['w-full rounded-lg border border-transparent p-3', 'text-left transition hover:border-green-200 hover:bg-green-50', 'dark:hover:border-green-800 dark:hover:bg-green-900/20', 'cursor-pointer'].join(' ');

        const title = document.createElement('div');
        title.className = 'text-sm font-medium text-gray-800 dark:text-gray-200';
        title.textContent = name || 'Unnamed employee';

        const subtitle = document.createElement('div');
        subtitle.className = 'mt-1 text-xs text-gray-500 dark:text-gray-400';
        subtitle.textContent = `Employee ID: ${employee.emp_id ?? '—'}`;

        button.append(title, subtitle);

        button.addEventListener('click', async () => {
            const computation = getComputation();
            const payrollRetrieval = getPayrollRetrieval();
            const otherDeductionManager = getOtherDeductionManager();

            computation.cancelComputation();
            const employeeId = String(employee.emp_id ?? '');
            const isNewEmployee = view.dataset.selectedEmployeeId !== employeeId;

            if (isNewEmployee) {
                panel.querySelectorAll('.payroll-number, .payroll-money').forEach(input => {
                    input.value = '0';
                    if (input.type === 'number') formHelpers.clampInputValue(input);
                });
                computation.resetForNewEmployee();
                computation.setSwitchState({ switchSss: true, switchPagibig: true, switchPhilhealth: true, switchTax: true, switchCoverUp: false });
                otherDeductionManager?.reset();
                previewRenderer.resetPreviews();
            }

            view.dataset.selectedEmployeeId = employeeId;
            view.dataset.selectedEmployeeRates = JSON.stringify(employee.basic_rates || []);
            view.dataset.selectedPayrollStatus = status;

            formHelpers.setPayrollStatusBadge(status);
            refreshActionButtons();

            if (get('payrollSidebarEmployee')) get('payrollSidebarEmployee').textContent = name || 'Unnamed employee';
            if (get('payrollEmployeeDetailsLabel')) get('payrollEmployeeDetailsLabel').textContent = name || 'Payroll and contract information';

            panel.querySelectorAll('#payrollPendingEmployees button, #payrollDoneEmployees button').forEach(item => {
                item.classList.remove('border-green-300', 'bg-green-50', 'dark:bg-green-900/20');
            });
            button.classList.add('border-green-300', 'bg-green-50', 'dark:bg-green-900/20');

            formHelpers.persistState();

            if (status === 'pending') {
                payrollRetrieval.cancel();
                await computation.computePayroll();
                formHelpers.clampAllNumberInputs(panel);
                formHelpers.syncPayrollGroups(panel, { autoOpen: true });
            } else {
                const record = await payrollRetrieval.load({ clientId, periodId, empId: employeeId });
                if (record) {
                    computation.resetForNewEmployee();
                    computation.setSwitchState({
                        switchSss: record.deduct_sss ?? true,
                        switchPagibig: record.deduct_pagibig ?? true,
                        switchPhilhealth: record.deduct_philhealth ?? true,
                        switchTax: record.deduct_tax ?? true,
                        switchCoverUp: record.deduct_cover_up ?? false,
                    });
                    await computation.computePayroll();
                    formHelpers.clampAllNumberInputs(panel);
                    formHelpers.syncPayrollGroups(panel, { autoOpen: true });
                }
            }
        });

        list.appendChild(button);
    }

    function renderList(employees, list, status, message) {
        if (!employees.length) {
            const empty = document.createElement('div');
            empty.className = 'p-3 text-sm text-gray-500 dark:text-gray-400';
            empty.textContent = message;
            list.appendChild(empty);
            return;
        }
        employees.forEach(employee => renderEmployee(employee, list, status));
    }

    function renderPagination(pagination, search, currentPage) {
        const containers = [
            get('payrollEmployeePagination'),
            get('payrollEmployeePaginationDone'),
        ].filter(Boolean);

        if (!containers.length) return;

        const total = Number(pagination.total || 0);
        const lastPage = Number(pagination.last_page || 1);
        const from = Number(pagination.from || 0);
        const to = Number(pagination.to || 0);

        if (!total) {
            containers.forEach(container => { container.innerHTML = ''; });
            return;
        }

        const html = `
            <div class="flex items-center justify-between gap-2 text-xs text-gray-500 dark:text-gray-400">
                <div>Showing ${from}-${to} of ${total}</div>
                <div class="flex items-center gap-1">
                    <button type="button" data-emp-page="${currentPage - 1}" ${currentPage <= 1 ? 'disabled' : ''} class="payroll-emp-page w-8 h-8 flex items-center justify-center rounded-lg border border-gray-200 dark:border-gray-600 ${currentPage <= 1 ? 'opacity-40 cursor-not-allowed' : 'cursor-pointer hover:bg-gray-50 dark:hover:bg-gray-600'}">
                        <i class="fa-solid fa-chevron-left text-xs"></i>
                    </button>
                    <span>Page ${currentPage} of ${lastPage}</span>
                    <button type="button" data-emp-page="${currentPage + 1}" ${currentPage >= lastPage ? 'disabled' : ''} class="payroll-emp-page w-8 h-8 flex items-center justify-center rounded-lg border border-gray-200 dark:border-gray-600 ${currentPage >= lastPage ? 'opacity-40 cursor-not-allowed' : 'cursor-pointer hover:bg-gray-50 dark:hover:bg-gray-600'}">
                        <i class="fa-solid fa-chevron-right text-xs"></i>
                    </button>
                </div>
            </div>
        `;

        containers.forEach(container => {
            container.innerHTML = html;

            container.querySelectorAll('.payroll-emp-page').forEach(btn => {
                btn.addEventListener('click', () => {
                    if (btn.disabled) return;
                    const page = Number(btn.dataset.empPage);
                    if (!page || page < 1 || page > lastPage || page === currentPage) return;
                    loadEmployees({ search, page });
                });
            });
        });
    }

    async function loadEmployees({ search = '', page = 1 } = {}) {
        currentSearch = search;
        currentPage = page;

        const pendingList = get('payrollPendingEmployees');
        const doneList = get('payrollDoneEmployees');
        const pendingCount = get('payrollPendingCount');
        const doneCount = get('payrollDoneCount');

        if (!pendingList || !doneList) return;

        if (!clientId || !periodId) {
            view.dataset.employeesLoaded = 'false';
            view.dataset.doneCount = '0';
            pendingList.textContent = 'Please select a client and cutoff first.';
            doneList.replaceChildren();
            if (pendingCount) pendingCount.textContent = '0';
            if (doneCount) doneCount.textContent = '0';
            refreshActionButtons();
            return;
        }

        const requestKey = `${clientId}:${periodId}:${search}:${page}`;

        view.dataset.employeesLoaded = 'false';
        view.dataset.employeeRequestKey = requestKey;
        view.dataset.doneCount = '0';
        refreshActionButtons();

        const savedSelectedEmployeeId = view.dataset.selectedEmployeeId || '';

        pendingList.replaceChildren();
        doneList.replaceChildren();

        const loading = document.createElement('div');
        loading.className = 'p-3 text-sm text-gray-500 dark:text-gray-400';
        loading.textContent = 'Loading employees...';
        pendingList.appendChild(loading);
        doneList.appendChild(loading.cloneNode(true));

        if (pendingCount) pendingCount.textContent = '0';
        if (doneCount) doneCount.textContent = '0';

        const loadingButton = get('payrollCloseCutoffButton');
        if (loadingButton && view.dataset.cutoffClosed !== 'true') {
            loadingButton.disabled = true;
            loadingButton.title = 'Loading employees...';
        }

        try {
            const employeesUrl = view.dataset.employeesUrl;
            if (!employeesUrl) throw new Error('Employee API URL is missing.');

            const url = new URL(employeesUrl, window.location.origin);
            url.searchParams.set('client_id', clientId);
            url.searchParams.set('period_id', periodId);
            if (search) url.searchParams.set('search', search);
            url.searchParams.set('page', String(page));
            url.searchParams.set('per_page', '50');

            const response = await fetch(url.toString(), {
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
            });

            const result = await response.json();

            if (!response.ok) throw new Error(result.message || `Failed to load employees. HTTP ${response.status}`);
            if (view.dataset.clientId !== clientId || view.dataset.periodId !== periodId || view.dataset.employeeRequestKey !== requestKey) return;
            if (!result || !Array.isArray(result.pending) || !Array.isArray(result.done)) throw new Error('Invalid Pending/Done API response.');

            pendingList.replaceChildren();
            doneList.replaceChildren();

            if (pendingCount) pendingCount.textContent = String(result.pending_count ?? result.pending.length);
            if (doneCount) doneCount.textContent = String(result.done_count ?? result.done.length);

            view.dataset.doneCount = String(result.done_count ?? result.done.length);

            cutoffControls.updateCutoffControls({
                isClosed: Boolean(result.is_closed),
                pendingCount: Number(result.pending_count ?? result.pending.length),
                totalCount: Number(result.total_count ?? (result.pending.length + result.done.length)),
            });

            renderList(result.pending, pendingList, 'pending', 'No pending employees for this cutoff.');
            renderList(result.done, doneList, 'done', 'No completed payroll records for this cutoff.');

            renderPagination(result.pagination || {}, search, page);

            view.dataset.employeesLoaded = 'true';
            refreshActionButtons();

            if (savedSelectedEmployeeId) {
                formHelpers.activatePayrollTab(view.dataset.selectedPayrollStatus === 'done' ? get('payrollDoneTab') : get('payrollPendingTab'));
                const selectedButton = [...panel.querySelectorAll('[data-employee-id]')].find(button => button.dataset.employeeId === savedSelectedEmployeeId);
                if (selectedButton) {
                    selectedButton.click();
                } else {
                    view.dataset.selectedEmployeeId = '';
                    view.dataset.selectedEmployeeRates = '[]';
                    view.dataset.selectedPayrollStatus = '';
                    formHelpers.setPayrollStatusBadge('pending');
                }
            } else {
                view.dataset.selectedEmployeeId = '';
                view.dataset.selectedEmployeeRates = '[]';
                view.dataset.selectedPayrollStatus = '';
                formHelpers.setPayrollStatusBadge('pending');
            }

            refreshActionButtons();
        } catch (error) {
            if (view.dataset.employeeRequestKey !== requestKey) return;
            view.dataset.employeesLoaded = 'false';
            view.dataset.doneCount = '0';
            refreshActionButtons();
            pendingList.replaceChildren();
            doneList.replaceChildren();
            const message = document.createElement('div');
            message.className = 'p-3 text-sm text-red-600 dark:text-red-400';
            message.textContent = 'Unable to load employees. Please refresh and try again.';
            pendingList.appendChild(message);
            doneList.appendChild(message.cloneNode(true));
            console.error('Payroll employee loading error:', error);
        }
    }

    return {
        loadEmployees,
        renderEmployee,
        renderList,
        getCurrentSearch: () => currentSearch,
        getCurrentPage: () => currentPage,
    };
}