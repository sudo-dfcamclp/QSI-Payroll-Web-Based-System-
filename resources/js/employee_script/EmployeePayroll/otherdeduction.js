import Swal from 'sweetalert2';
import { API } from './config.js';
import permissionManager from '../../components/permission-manager.js';

// ---------------------------------------------------------
// CONSTANTS & LOAN AMORT HELPERS
// ---------------------------------------------------------

// Dapat kapareho ng LoanAmortService::FREQUENCIES sa backend.
// (value = divisor ng monthly loan amort)
const REPAYMENT_FREQUENCIES = [
    { value: 1, label: 'Monthly' },
    { value: 2, label: 'Semi Monthly' },
    { value: 4, label: 'Weekly' },
];

// Pareho ng LoanAmortService::computePayment() — integer centavos
// para walang floating point na pagkakaiba. Server pa rin ang authoritative.
function computePerCutoff(loanAmort, frequency) {
    const amortCents = Math.round(loanAmort * 100);
    return Math.round(amortCents / frequency) / 100;
}

function isMandatoryLoanSelected(typeSelect) {
    const option = typeSelect?.selectedOptions?.[0];
    return option?.dataset?.mandatory === '1';
}

// ---------------------------------------------------------
// DEDUCTION TYPES (MODULE-LEVEL PRELOAD + MEMORY CACHE)
// ---------------------------------------------------------

const DEDUCTION_TYPES_CACHE_TTL_MS = 5 * 60 * 1000;

let cachedDeductionTypes = null;
let cachedDeductionTypesAt = 0;
let deductionTypesRequest = null;
let deductionTypesCacheVersion = 0;
let cacheSyncBound = false;
let isOpeningAddDeduction = false;

function isTypesCacheFresh() {
    return (
        Array.isArray(cachedDeductionTypes) &&
        Date.now() - cachedDeductionTypesAt < DEDUCTION_TYPES_CACHE_TTL_MS
    );
}

function fetchAndCacheDeductionTypes() {
    if (deductionTypesRequest) return deductionTypesRequest;
    if (!API?.types) {
        return Promise.reject(new Error('Deduction types endpoint is not configured.'));
    }

    const requestVersion = deductionTypesCacheVersion;

    const requestPromise = (async () => {
        const response = await fetch(API.types, {
            headers: { Accept: 'application/json' },
            credentials: 'same-origin'
        });
        const result = await response.json().catch(() => null);
        if (!response.ok || !result?.success) {
            throw new Error(result?.message || 'Unable to load deduction types.');
        }

        const types = Array.isArray(result.data) ? result.data : [];

        // Only commit if cache was not invalidated while request was in flight
        if (requestVersion === deductionTypesCacheVersion) {
            cachedDeductionTypes = types;
            cachedDeductionTypesAt = Date.now();
        }

        return types;
    })().finally(() => {
        if (deductionTypesRequest === requestPromise) {
            deductionTypesRequest = null;
        }
    });

    deductionTypesRequest = requestPromise;
    return requestPromise;
}

export function invalidateDeductionTypesCache({ preload = false } = {}) {
    deductionTypesCacheVersion += 1;
    cachedDeductionTypes = null;
    cachedDeductionTypesAt = 0;
    deductionTypesRequest = null;

    if (preload) {
        preloadDeductionTypes();
    }
}

function preloadDeductionTypes() {
    if (isTypesCacheFresh() || deductionTypesRequest) return;
    fetchAndCacheDeductionTypes().catch(() => {
        // Silent preload failure — openAddDeduction will retry and surface errors if needed
    });
}

function bindDeductionTypesCacheSync() {
    if (cacheSyncBound) return;
    cacheSyncBound = true;
    window.addEventListener('deduction-types:updated', () => {
        invalidateDeductionTypesCache({ preload: true });
    });
}

export function createOtherDeductionManager({
    panel,
    get,
    persistState,
    scheduleComputation
}) {
    const getTbody = () => get('payrollOtherDeductions');
    const addButton = get('payrollAddDeductionButton');
    const view = get('payrollTransactionView');

    if (!panel || !getTbody()) {
        console.error('[OTHER DEDUCTION] Required elements not found.');
        return {
            getDeductions: () => [],
            render: () => {},
            renderSavedDeductions: () => {},
            reset: () => {},
            restoreManualDeductions: () => {},
            openAddDeduction: () => {},
            preloadDeductionTypes: () => {}
        };
    }

    let isSubmitting = false;
    let renderedEmployeeId = null;

    // Theme
    function isDarkMode() {
        return document.documentElement.classList.contains('dark');
    }

    function swalTheme() {
        const dark = isDarkMode();
        return {
            background: dark ? '#1f2937' : '#ffffff',
            color: dark ? '#e5e7eb' : '#111827'
        };
    }

    function swalFormTheme() {
        const dark = isDarkMode();
        return {
            ...swalTheme(),
            didOpen: () => {
                if (!dark) return;
                const popup = Swal.getPopup();
                if (!popup) return;
                popup.querySelectorAll('input, select').forEach(el => {
                    if (el.type === 'checkbox') return;
                    el.style.backgroundColor = '#111827';
                    el.style.borderColor = '#374151';
                    el.style.color = '#e5e7eb';
                });
                popup.querySelectorAll('label').forEach(el => {
                    el.style.color = '#d1d5db';
                });
                popup.querySelectorAll('p').forEach(el => {
                    el.style.color = '#9ca3af';
                });
                const addedAt = popup.querySelector('#swalDeductionAddedAt');
                if (addedAt) {
                    addedAt.style.backgroundColor = '#1f2937';
                    addedAt.style.color = '#9ca3af';
                }
            }
        };
    }

    function applyManualPaymentFieldStyle(input, unlocked) {
        if (!input) return;

        const dark = isDarkMode();
        input.disabled = !unlocked;
        input.readOnly = !unlocked;

        if (unlocked) {
            input.style.backgroundColor = dark ? '#111827' : '#ffffff';
            input.style.color = dark ? '#e5e7eb' : '#111827';
            input.style.cursor = 'text';
            input.style.opacity = '1';
        } else {
            input.style.backgroundColor = dark ? '#1f2937' : '#f3f4f6';
            input.style.color = dark ? '#9ca3af' : '#6b7280';
            input.style.cursor = 'not-allowed';
            input.style.opacity = '0.85';
        }
    }

    function renderLoanAmortPreview(popup, mandatory, isManual) {
        const preview = popup.querySelector('#swalPaymentPreview');
        const manualInput = popup.querySelector('#swalComputedPartialPayment');
        if (!preview) return;

        preview.hidden = !mandatory;
        if (!mandatory) {
            preview.innerHTML = '';
            return;
        }

        const dark = isDarkMode();
        const boxStyle = [
            'margin-top:8px',
            'padding:8px 12px',
            'border-radius:8px',
            'font-size:12px',
            `background:${dark ? '#111827' : '#f0fdf4'}`,
            `border:1px solid ${dark ? '#374151' : '#bbf7d0'}`,
        ].join(';');
        const mutedColor = dark ? '#9ca3af' : '#6b7280';
        const strongColor = dark ? '#4ade80' : '#15803d';

        const amort = Number(popup.querySelector('#swalDeductionPayment').value);
        const frequency = Number(popup.querySelector('#swalRepaymentFrequency').value);
        const hasValidAuto = Number.isFinite(amort) && amort > 0 && frequency > 0;

        if (!isManual && manualInput) {
            manualInput.value = hasValidAuto ? computePerCutoff(amort, frequency).toFixed(2) : '';
        }

        if (isManual) {
            preview.innerHTML = `
                <div style="${boxStyle}">
                    <span style="color:${strongColor};font-weight:600">
                        Manual override active — your entered Partial Payment will be saved as-is.
                    </span>
                </div>
            `;
            return;
        }

        if (!hasValidAuto) {
            preview.innerHTML = `
                <div style="${boxStyle}">
                    <span style="color:${mutedColor}">
                        Enter loan amort and select repayment frequency to preview the partial payment.
                    </span>
                </div>
            `;
            return;
        }

        const frequencyLabel = REPAYMENT_FREQUENCIES.find(f => f.value === frequency)?.label || '';
        const perCutoff = computePerCutoff(amort, frequency);

        preview.innerHTML = `
            <div style="${boxStyle}">
                <div style="color:${mutedColor}">
                    ${escapeHtml(money(amort))} ÷ ${frequency} (${escapeHtml(frequencyLabel)})
                </div>
                <div style="color:${strongColor};font-weight:600;margin-top:2px">
                    Partial Payment: ${escapeHtml(money(perCutoff))}
                </div>
            </div>
        `;
    }

    function setupLoanAmortFields() {
        const popup = Swal.getPopup();
        if (!popup) return;

        const typeSelect = popup.querySelector('#swalDeductionType');
        const frequencyWrap = popup.querySelector('#swalFrequencyWrap');
        const frequencySelect = popup.querySelector('#swalRepaymentFrequency');
        const amountLabel = popup.querySelector('#swalDeductionPaymentLabel');
        const amountInput = popup.querySelector('#swalDeductionPayment');
        const computedPaymentWrap = popup.querySelector('#swalComputedPartialPaymentWrap');
        const computedPaymentInput = popup.querySelector('#swalComputedPartialPayment');
        const manualToggle = popup.querySelector('#swalManualPaymentToggle');

        const update = (focusManual = false) => {
            const mandatory = isMandatoryLoanSelected(typeSelect);

            frequencyWrap.hidden = !mandatory;
            if (computedPaymentWrap) computedPaymentWrap.hidden = !mandatory;

            amountLabel.textContent = mandatory ? 'Loan Amort' : 'Partial Payment (per cutoff)';
            amountInput.placeholder = mandatory ? 'Enter loan amort' : '0.00';

            if (!mandatory) {
                frequencySelect.value = '';
                if (manualToggle) manualToggle.checked = false;
                if (computedPaymentInput) computedPaymentInput.value = '';
            }

            const isManual = mandatory && Boolean(manualToggle?.checked);
            applyManualPaymentFieldStyle(computedPaymentInput, isManual);

            renderLoanAmortPreview(popup, mandatory, isManual);

            if (focusManual && isManual && computedPaymentInput) {
                computedPaymentInput.focus();
                computedPaymentInput.select();
            }
        };

        typeSelect.addEventListener('change', () => update(false));
        amountInput.addEventListener('input', () => update(false));
        frequencySelect.addEventListener('change', () => update(false));
        manualToggle?.addEventListener('change', () => update(true));

        update(false);
    }

    // Helpers
    const money = value =>
        new Intl.NumberFormat('en-PH', {
            style: 'currency',
            currency: 'PHP',
            minimumFractionDigits: 2
        }).format(Number(value) || 0);

    function escapeHtml(value) {
        return String(value ?? '').replace(/[&<>"']/g, char => ({
            '&': '&amp;',
            '<': '&lt;',
            '>': '&gt;',
            '"': '&quot;',
            "'": '&#039;'
        })[char]);
    }

    function getCsrfToken() {
        return document
            .querySelector('meta[name="csrf-token"]')
            ?.getAttribute('content') || '';
    }

    function localDateTimeValue() {
        const now = new Date();
        const pad = value => String(value).padStart(2, '0');
        return `${now.getFullYear()}-${pad(now.getMonth() + 1)}-${pad(now.getDate())}T${pad(now.getHours())}:${pad(now.getMinutes())}`;
    }

    function localDateValue() {
        return localDateTimeValue().split('T')[0];
    }

    function normalizeArray(value) {
        if (Array.isArray(value)) return value;
        if (value && typeof value === 'object') return Object.values(value);
        return [];
    }

    // Table structure
    function ensureScrollableTable() {
        const tbody = getTbody();
        if (!tbody) return null;
        let wrapper = tbody.closest('.payroll-deduction-scroll-wrapper');
        if (wrapper) return wrapper;
        wrapper = document.createElement('div');
        wrapper.className = 'payroll-deduction-scroll-wrapper max-h-64 overflow-y-auto overflow-x-hidden rounded-md';
        const table = tbody.closest('table');
        if (table && table.parentNode) {
            table.parentNode.insertBefore(wrapper, table);
            wrapper.appendChild(table);
        }
        return wrapper;
    }

    function ensureTableStructure() {
        const tbody = getTbody();
        if (!tbody) return;
        const table = tbody.closest('table');
        if (!table) return;
        let thead = table.querySelector('thead');
        if (!thead) {
            thead = document.createElement('thead');
            thead.innerHTML = `
                <tr class="border-b border-gray-200 dark:border-gray-700">
                    <th class="px-3 py-2 text-left text-xs font-semibold text-gray-600 dark:text-gray-100">Deduction Type</th>
                    <th class="px-3 py-2 text-right text-xs font-semibold text-gray-600 dark:text-gray-100">Amount</th>
                    <th class="px-2 py-2 text-center text-xs font-semibold text-gray-600 dark:text-gray-100">Action</th>
                </tr>
            `;
            table.insertBefore(thead, table.firstChild);
        }
        thead.className = 'sticky top-0 z-10 bg-gray-50 text-xs uppercase tracking-wide text-gray-500 dark:bg-gray-900 dark:text-gray-100';
    }

    function initScrollableLayout() {
        ensureTableStructure();
        ensureScrollableTable();
    }

    // Empty state
    function showEmptyRow() {
        const tbody = getTbody();
        if (!tbody) return;
        tbody.replaceChildren();
        const row = document.createElement('tr');
        row.id = 'payrollNoDeductions';
        const cell = document.createElement('td');
        cell.colSpan = 3;
        cell.className = 'px-4 py-10 text-center';
        cell.innerHTML = `
            <div class="flex flex-col items-center gap-2">
                <div class="flex h-10 w-10 items-center justify-center rounded-full bg-gray-100 text-gray-400 dark:bg-gray-700">
                    <i class="fa-solid fa-receipt text-lg"></i>
                </div>
                <span class="text-sm font-medium text-gray-500 dark:text-gray-400">No additional deductions</span>
                <span class="text-xs text-gray-400 dark:text-gray-500">Click "Add Deduction" to add an item</span>
            </div>
        `;
        row.appendChild(cell);
        tbody.appendChild(row);
    }

    // Deduction types
    async function loadDeductionTypes() {
        if (isTypesCacheFresh()) {
            return cachedDeductionTypes;
        }
        return fetchAndCacheDeductionTypes();
    }

    // Get deductions (manual + database).
    // Database rows include their employee_deductions `id` so the backend
    // can apply the edited amount to the correct deduction.
    function getDeductions() {
        const tbody = getTbody();
        if (!tbody) return [];
        return [
            ...tbody.querySelectorAll('tr[data-deduction-row="true"]')
        ].map(row => {
            const type = row.querySelector('.payroll-other-deduction-type')?.value?.trim() || '';
            const amountValue = row.querySelector('.payroll-other-deduction-amount')?.value;
            const amount = Number(amountValue);
            const item = {
                type,
                amount: Number.isFinite(amount) ? Math.max(0, amount) : 0
            };

            if (row.dataset.deductionKind === 'database' && row.dataset.deductionId) {
                item.id = Number(row.dataset.deductionId);
            }

            return item;
        });
    }

    // Create deduction row
    function createDeductionRow(deduction, kind = 'manual') {
        const row = document.createElement('tr');
        row.dataset.deductionRow = 'true';
        row.dataset.deductionKind = kind;
        if (deduction.id) row.dataset.deductionId = String(deduction.id);
        row.className = 'border-t border-gray-100 dark:border-gray-700';

        // Type
        const typeCell = document.createElement('td');
        typeCell.className = 'px-3 py-2';
        const typeInput = document.createElement('input');
        typeInput.type = 'text';
        typeInput.maxLength = 255;
        typeInput.value = deduction.type || '';
        typeInput.readOnly = true;
        typeInput.className = 'payroll-other-deduction-type w-full min-w-0 rounded-md border border-gray-200 bg-gray-50 px-2 py-2 text-sm dark:border-gray-700 dark:bg-gray-900 dark:text-gray-200';
        typeCell.appendChild(typeInput);

        // Amount
        const amountCell = document.createElement('td');
        amountCell.className = 'px-3 py-2';
        const amountInput = document.createElement('input');
        amountInput.type = 'number';
        amountInput.min = '0';
        amountInput.step = '0.01';
        amountInput.value = Number(deduction.amount || 0).toFixed(2);
        amountInput.className = 'payroll-other-deduction-amount w-full min-w-0 rounded-md border border-gray-200 bg-white px-2 py-2 text-right text-sm dark:border-gray-700 dark:bg-gray-800 dark:text-gray-200';
        if (kind === 'database' && deduction.balance !== undefined) {
            // Max allowed = mas maliit sa pagitan ng balance at scheduled payment.
            const balance = Number(deduction.balance);
            const payment = Number(deduction.payment ?? deduction.balance);
            const cap = Math.min(balance, Number.isFinite(payment) ? payment : balance);
            amountInput.max = String(cap);
            amountInput.title = `Max allowed: ${money(cap)}`;
        }
        amountCell.appendChild(amountInput);

        // Action
        const actionCell = document.createElement('td');
        actionCell.className = 'px-2 py-2 text-center';
        if (kind === 'manual') {
            const removeButton = document.createElement('button');
            removeButton.type = 'button';
            removeButton.className = 'payroll-remove-deduction rounded-md p-2 text-rose-500 hover:bg-rose-50 dark:hover:bg-rose-900/20';
            removeButton.setAttribute('aria-label', 'Remove manual deduction');
            removeButton.innerHTML = '<i class="fa-solid fa-trash"></i>';
            actionCell.appendChild(removeButton);
        } else {
            const label = document.createElement('span');
            label.className = 'text-xs text-gray-400';
            label.textContent = 'Auto';
            label.title = 'Retrieved automatically from employee deductions.';
            actionCell.appendChild(label);
        }

        row.append(typeCell, amountCell, actionCell);
        return row;
    }

    // Append row
    function appendDeduction(deduction, kind = 'manual') {
        const tbody = getTbody();
        if (!tbody) return;
        tbody.querySelector('#payrollNoDeductions')?.remove();
        const row = createDeductionRow(deduction, kind);
        tbody.appendChild(row);
        return row;
    }

    // Restore manual deductions
    function restoreManualDeductions(deductions = []) {
        const tbody = getTbody();
        if (!tbody) return;
        initScrollableLayout();
        // Restore only manual deductions (walang id).
        // Database deductions will be loaded again from computation.
        const manualDeductions = normalizeArray(deductions).filter(deduction => deduction && !deduction.id);
        tbody.replaceChildren();
        manualDeductions.forEach(deduction => {
            const amount = Number(deduction.amount || 0);
            if (!Number.isFinite(amount) || amount <= 0) return;
            appendDeduction({
                type: deduction.type || 'Other Deduction',
                amount
            }, 'manual');
        });
        const renderedRows = tbody.querySelectorAll('tr[data-deduction-row="true"]').length;
        if (renderedRows === 0) showEmptyRow();
        console.log('[OTHER DEDUCTION] Manual deductions restored:', { count: renderedRows });
    }

    // Render computation result
    function renderRows(databaseDeductions, manualDeductions, employeeId) {
        const tbody = getTbody();
        if (!tbody) {
            console.error('[OTHER DEDUCTION] Table body not found.');
            return;
        }
        const normalizedEmployeeId = String(employeeId ?? '');
        const selectedEmployeeId = String(view?.dataset.selectedEmployeeId ?? '');
        // Prevent rendering data belonging to another employee
        if (!normalizedEmployeeId || !selectedEmployeeId || normalizedEmployeeId !== selectedEmployeeId) {
            console.warn('[OTHER DEDUCTION] Employee mismatch.', {
                employeeId: normalizedEmployeeId,
                selectedEmployeeId
            });
            return;
        }

        // Huwag i-re-render habang nagta-type ang user sa amount input,
        // para hindi mawala ang focus o ma-reset ang tina-type.
        const activeEl = document.activeElement;
        if (
            activeEl?.matches?.('.payroll-other-deduction-amount') &&
            tbody.contains(activeEl)
        ) {
            return;
        }

        initScrollableLayout();
        databaseDeductions = normalizeArray(databaseDeductions);
        manualDeductions = normalizeArray(manualDeductions);
        tbody.replaceChildren();
        renderedEmployeeId = normalizedEmployeeId;

        // Database deductions
        databaseDeductions.forEach(deduction => {
            if (!deduction) return;
            const amount = Number(deduction.amount || 0);
            if (!Number.isFinite(amount) || amount <= 0) return;
            appendDeduction({
                id: deduction.id,
                type: deduction.type || deduction.deduction_type_title || 'Other Deduction',
                amount,
                balance: deduction.balance,
                payment: deduction.payment
            }, 'database');
        });

        // Manual deductions
        manualDeductions.forEach(deduction => {
            if (!deduction) return;
            const amount = Number(deduction.amount || 0);
            if (!Number.isFinite(amount) || amount <= 0) return;
            appendDeduction({
                type: deduction.type || 'Other Deduction',
                amount
            }, 'manual');
        });

        const renderedRows = tbody.querySelectorAll('tr[data-deduction-row="true"]').length;
        if (renderedRows === 0) showEmptyRow();
        console.log('[OTHER DEDUCTION] Render complete:', {
            employeeId: normalizedEmployeeId,
            databaseCount: databaseDeductions.length,
            manualCount: manualDeductions.length,
            renderedRows
        });
    }

    function render(result) {
        const data = result?.data || result || {};
        renderRows(
            data.other_deduction_details,
            data.manual_other_deduction_details,
            data.employee?.emp_id
        );
    }

    function renderSavedDeductions(deductions, employeeId) {
        renderRows(deductions, [], employeeId);
    }

    // Reset
    function reset() {
        const tbody = getTbody();
        if (!tbody) return;
        tbody.replaceChildren();
        renderedEmployeeId = null;
        initScrollableLayout();
        showEmptyRow();
    }

    // Add deduction
    async function openAddDeduction(triggerButton = addButton) {
        // 🆕 Permission guard
        if (!permissionManager.can('employee-payroll.update')) {
            await Swal.fire({
                icon: 'error',
                title: 'Access Denied',
                text: 'You do not have permission to add payroll deductions.',
                ...swalTheme()
            });
            return;
        }

        if (isSubmitting || view?.dataset.cutoffClosed === 'true') return;
        const employeeId = view?.dataset.selectedEmployeeId;
        const clientId = view?.dataset.clientId;

        if (!employeeId) {
            await Swal.fire({
                icon: 'info',
                title: 'Select an Employee',
                text: 'Please select an employee before adding a deduction.',
                confirmButtonColor: '#16a34a',
                ...swalTheme()
            });
            return;
        }

        if (!clientId) {
            await Swal.fire({
                icon: 'info',
                title: 'Missing Client',
                text: 'Please reload the payroll cutoff.',
                confirmButtonColor: '#16a34a',
                ...swalTheme()
            });
            return;
        }

        const originalButtonHtml = triggerButton ? triggerButton.innerHTML : null;
        const needsFetch = !isTypesCacheFresh();

        if (needsFetch && triggerButton) {
            triggerButton.innerHTML = '<i class="fa-solid fa-spinner fa-spin mr-1.5"></i>Loading...';
        }

        let types = [];
        try {
            types = await loadDeductionTypes();
        } catch (error) {
            await Swal.fire({
                icon: 'error',
                title: 'Unable to Load Deduction Types',
                text: error.message,
                confirmButtonColor: '#16a34a',
                ...swalTheme()
            });
            return;
        } finally {
            if (needsFetch && triggerButton && originalButtonHtml !== null) {
                triggerButton.innerHTML = originalButtonHtml;
            }
        }

        if (!types.length) {
            await Swal.fire({
                icon: 'warning',
                title: 'No Deduction Types',
                text: 'No active deduction types are available.',
                confirmButtonColor: '#16a34a',
                ...swalTheme()
            });
            return;
        }

        const typeOptions = types.map(type => `
            <option value="${escapeHtml(type.id)}" data-mandatory="${type.is_mandatory_loan ? '1' : '0'}">${escapeHtml(type.title)}</option>
        `).join('');

        const frequencyOptions = REPAYMENT_FREQUENCIES.map(f => `
            <option value="${f.value}">${escapeHtml(f.label)}</option>
        `).join('');

        const today = localDateValue();
        const { didOpen: applyDarkInputs, ...formTheme } = swalFormTheme();

        const result = await Swal.fire({
            title: 'Add Other Deduction',
            html: `
                <div class="mt-4 space-y-3 text-left">
                    <div>
                        <label for="swalDeductionType" class="mb-1 block text-sm font-medium">Deduction Type</label>
                        <select id="swalDeductionType" class="w-full rounded-lg border px-3 py-2 text-sm">
                            <option value="">Select deduction type</option>
                            ${typeOptions}
                        </select>
                    </div>

                    <!-- Lalabas lang sa mandatory loans (Pag-IBIG / SSS Loans & Calamity) -->
                    <div id="swalFrequencyWrap" hidden>
                        <label for="swalRepaymentFrequency" class="mb-1 block text-sm font-medium">Repayment Frequency</label>
                        <select id="swalRepaymentFrequency" class="w-full rounded-lg border px-3 py-2 text-sm">
                            <option value="">Select repayment frequency</option>
                            ${frequencyOptions}
                        </select>
                    </div>

                    <div>
                        <label for="swalDeductionTotal" class="mb-1 block text-sm font-medium">Total Amount</label>
                        <input id="swalDeductionTotal" type="number" min="0" step="0.01" placeholder="0.00" class="w-full rounded-lg border px-3 py-2 text-sm">
                    </div>

                    <div>
                        <label id="swalDeductionPaymentLabel" for="swalDeductionPayment" class="mb-1 block text-sm font-medium">Partial Payment (per cutoff)</label>
                        <input id="swalDeductionPayment" type="number" min="0" step="0.01" placeholder="0.00" class="w-full rounded-lg border px-3 py-2 text-sm">
                    </div>

                    <!-- Partial Payment (auto-computed by default for mandatory loans; unlockable via checkbox) -->
                    <div id="swalComputedPartialPaymentWrap" hidden>
                        <label for="swalComputedPartialPayment" class="mb-1 block text-sm font-medium">Partial Payment</label>
                        <input id="swalComputedPartialPayment" type="number" min="0" step="0.01" placeholder="Auto-computed from Loan Amort" readonly disabled class="w-full rounded-lg border px-3 py-2 text-sm">
                        <label for="swalManualPaymentToggle" class="mt-2 inline-flex cursor-pointer select-none items-center gap-2 text-xs font-medium text-gray-600">
                            <input id="swalManualPaymentToggle" type="checkbox" class="h-4 w-4 cursor-pointer rounded accent-green-600">
                            <span>Set Partial Payment Manually</span>
                        </label>
                        <div id="swalPaymentPreview" hidden></div>
                    </div>

                    <div>
                        <label for="swalDeductionStart" class="mb-1 block text-sm font-medium">Start Payment Date</label>
                        <input id="swalDeductionStart" type="date" value="${today}" class="w-full rounded-lg border px-3 py-2 text-sm">
                    </div>
                    <div>
                        <label for="swalDeductionEnd" class="mb-1 block text-sm font-medium">End Payment Date (optional)</label>
                        <input id="swalDeductionEnd" type="date" min="${today}" class="w-full rounded-lg border px-3 py-2 text-sm">
                    </div>
                    <div>
                        <label for="swalDeductionAddedAt" class="mb-1 block text-sm font-medium">Added At</label>
                        <input id="swalDeductionAddedAt" type="datetime-local" readonly value="${localDateTimeValue()}" class="w-full rounded-lg border px-3 py-2 text-sm">
                    </div>
                </div>
            `,
            showCancelButton: true,
            confirmButtonText: 'Add Deduction',
            cancelButtonText: 'Cancel',
            confirmButtonColor: '#16a34a',
            cancelButtonColor: '#6b7280',
            focusConfirm: false,
            ...formTheme,
            didOpen: () => {
                applyDarkInputs();
                setupLoanAmortFields();
            },
            preConfirm: () => {
                const popup = Swal.getPopup();
                const typeSelect = popup.querySelector('#swalDeductionType');
                const deductionTypeId = typeSelect.value;
                const mandatory = isMandatoryLoanSelected(typeSelect);
                const isManualPayment = mandatory && Boolean(popup.querySelector('#swalManualPaymentToggle')?.checked);
                const totalValue = popup.querySelector('#swalDeductionTotal').value;
                const amountValue = popup.querySelector('#swalDeductionPayment').value;
                const manualPaymentValue = popup.querySelector('#swalComputedPartialPayment')?.value ?? '';
                const frequency = popup.querySelector('#swalRepaymentFrequency').value;
                const startDate = popup.querySelector('#swalDeductionStart').value;
                const endDate = popup.querySelector('#swalDeductionEnd').value;
                const totalAmount = Number(totalValue);

                if (!deductionTypeId) {
                    Swal.showValidationMessage('Please select a deduction type.');
                    return false;
                }
                if (mandatory && !isManualPayment && !frequency) {
                    Swal.showValidationMessage('Please select a repayment frequency.');
                    return false;
                }
                if (totalValue === '' || !Number.isFinite(totalAmount) || totalAmount < 0) {
                    Swal.showValidationMessage('Please enter a valid total amount.');
                    return false;
                }

                if (mandatory) {
                    if (isManualPayment) {
                        const manualPayment = Number(manualPaymentValue);
                        if (manualPaymentValue === '' || !Number.isFinite(manualPayment) || manualPayment < 0) {
                            Swal.showValidationMessage('Please enter a valid manual partial payment.');
                            return false;
                        }
                        if (amountValue !== '' && (!Number.isFinite(Number(amountValue)) || Number(amountValue) <= 0)) {
                            Swal.showValidationMessage('Please enter a valid loan amort.');
                            return false;
                        }
                    } else if (amountValue === '' || !Number.isFinite(Number(amountValue)) || Number(amountValue) <= 0) {
                        Swal.showValidationMessage('Please enter a valid loan amort.');
                        return false;
                    }
                } else {
                    const payment = Number(amountValue);
                    if (amountValue === '' || !Number.isFinite(payment) || payment < 0) {
                        Swal.showValidationMessage('Please enter a valid partial payment amount.');
                        return false;
                    }
                }

                if (!startDate) {
                    Swal.showValidationMessage('Please select a start payment date.');
                    return false;
                }
                if (endDate && endDate < startDate) {
                    Swal.showValidationMessage('End date cannot be earlier than start date.');
                    return false;
                }

                const formPayload = {
                    deduction_type_id: Number(deductionTypeId),
                    total_amount: Number(totalAmount.toFixed(2)),
                    start_date: startDate,
                    end_date: endDate || null,
                    is_manual_payment: isManualPayment,
                };

                if (mandatory) {
                    if (isManualPayment) {
                        formPayload.payment = Number(Number(manualPaymentValue).toFixed(2));
                        if (amountValue !== '') formPayload.loan_amort = Number(Number(amountValue).toFixed(2));
                        if (frequency !== '') formPayload.repayment_frequency = Number(frequency);
                    } else {
                        // Server ang magco-compute ng payment (loan_amort ÷ frequency).
                        formPayload.loan_amort = Number(Number(amountValue).toFixed(2));
                        formPayload.repayment_frequency = Number(frequency);
                    }
                } else {
                    formPayload.payment = Number(Number(amountValue).toFixed(2));
                }

                return formPayload;
            }
        });

        if (!result.isConfirmed) return;

        // Ensure employee has not changed while the form was open
        if (String(view?.dataset.selectedEmployeeId) !== String(employeeId)) return;

        isSubmitting = true;

        try {
            if (!API?.store) throw new Error('Deduction store endpoint is not configured.');
            const response = await fetch(API.store, {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': getCsrfToken()
                },
                credentials: 'same-origin',
                body: JSON.stringify({
                    emp_id: Number(employeeId),
                    client_id: Number(clientId),
                    ...result.value
                })
            });
            const payload = await response.json().catch(() => null);
            if (!response.ok || !payload?.success) {
                const firstError = payload?.errors
                    ? Object.values(payload.errors)[0]?.[0]
                    : null;
                throw new Error(
                    firstError ||
                    payload?.message ||
                    'Unable to add deduction.'
                );
            }
            persistState?.();
            scheduleComputation?.(0);

            const saved = payload?.data;
            const savedNote = saved?.repayment_frequency
                ? ` Partial payment: ${money(saved.payment)}.`
                : '';

            await Swal.fire({
                icon: 'success',
                title: 'Deduction Added',
                text: (payload?.message || 'Employee deduction saved successfully.') + savedNote,
                timer: 1800,
                showConfirmButton: false,
                ...swalTheme()
            });
        } catch (error) {
            await Swal.fire({
                icon: 'error',
                title: 'Unable to Add Deduction',
                text: error.message || 'Please try again.',
                confirmButtonColor: '#16a34a',
                ...swalTheme()
            });
        } finally {
            isSubmitting = false;
        }
    }

    // Remove manual deduction
     async function removeManualDeduction(row) {
        // 🆕 Permission guard
        if (!permissionManager.can('employee-payroll.update')) {
            await Swal.fire({
                icon: 'error',
                title: 'Access Denied',
                text: 'You do not have permission to remove payroll deductions.',
                ...swalTheme()
            });
            return;
        }

        if (row.dataset.deductionKind !== 'manual') return;
        const result = await Swal.fire({
            icon: 'warning',
            title: 'Remove Deduction?',
            text: 'This manual deduction will be removed from the payroll preview.',
            showCancelButton: true,
            confirmButtonText: 'Yes, remove it',
            cancelButtonText: 'Cancel',
            confirmButtonColor: '#dc2626',
            cancelButtonColor: '#6b7280',
            ...swalTheme()
        });
        if (!result.isConfirmed) return;
        row.remove();
        const tbody = getTbody();
        if (tbody && !tbody.querySelector('tr[data-deduction-row="true"]')) {
            showEmptyRow();
        }
        persistState?.();
        scheduleComputation?.(0);
    }

    // Table events
    function attachTableEvents() {
        const tbody = getTbody();
        if (!tbody || tbody.dataset.otherDeductionInitialized === 'true') return;
        tbody.dataset.otherDeductionInitialized = 'true';

        tbody.addEventListener('input', event => {
            if (event.target.matches('.payroll-other-deduction-amount')) {
                persistState?.();
                scheduleComputation?.(400);
            }
        });

        tbody.addEventListener('click', event => {
            const removeButton = event.target.closest('.payroll-remove-deduction');
            if (!removeButton) return;
            const row = removeButton.closest('tr');
            if (row) removeManualDeduction(row);
        });
    }

    // Add button (double-click protected; overwrites onclick so cutoff switches always target latest instance)
    if (addButton) {
        addButton.onclick = async () => {
            if (isOpeningAddDeduction || isSubmitting || addButton.disabled) return;
            isOpeningAddDeduction = true;
            addButton.disabled = true;
            addButton.classList.add('opacity-70', 'pointer-events-none');

            try {
                await openAddDeduction(addButton);
            } finally {
                isOpeningAddDeduction = false;
                addButton.disabled = view?.dataset.cutoffClosed === 'true';
                addButton.classList.remove('opacity-70', 'pointer-events-none');
            }
        };
    }

    // Initialization
    bindDeductionTypesCacheSync();
    initScrollableLayout();
    attachTableEvents();

    // Public methods
    return {
        getDeductions,
        render,
        renderSavedDeductions,
        reset,
        restoreManualDeductions,
        openAddDeduction,
        preloadDeductionTypes
    };
}