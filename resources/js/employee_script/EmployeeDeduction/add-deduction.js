import Swal from 'sweetalert2';

import { state } from './state.js';
import { API } from './config.js';
import { fetchJson, escapeHtml } from './helpers.js';
import { loadDeductions } from './deductions.js';
import permissionManager from '../../components/permission-manager.js';

// ---------------------------------------------------------
// CONSTANTS
// ---------------------------------------------------------

// Dapat kapareho ng LoanAmortService::FREQUENCIES sa backend.
// (value = divisor ng monthly loan amort)
const REPAYMENT_FREQUENCIES = [
    { value: 1, label: 'Monthly' },
    { value: 2, label: 'Semi Monthly' },
    { value: 4, label: 'Weekly' },
];

// ---------------------------------------------------------
// DARK MODE HELPERS
// ---------------------------------------------------------

function isDarkMode() {
    return document.documentElement.classList.contains('dark');
}

function swalTheme() {
    const dark = isDarkMode();
    return {
        background: dark ? '#1f2937' : '#ffffff',
        color: dark ? '#e5e7eb' : '#111827',
    };
}

function swalFormTheme() {
    const dark = isDarkMode();
    return {
        background: dark ? '#1f2937' : '#ffffff',
        color: dark ? '#e5e7eb' : '#111827',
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
            popup.querySelectorAll('label').forEach(el => { el.style.color = '#d1d5db'; });
            popup.querySelectorAll('p').forEach(el => { el.style.color = '#9ca3af'; });
            const addedAt = popup.querySelector('#swalAddedAt');
            if (addedAt) { addedAt.style.backgroundColor = '#1f2937'; addedAt.style.color = '#9ca3af'; }
        },
    };
}

// ---------------------------------------------------------
// DATE HELPERS
// ---------------------------------------------------------

function getLocalDateTime() {
    const now = new Date();
    const year = now.getFullYear();
    const month = String(now.getMonth() + 1).padStart(2, '0');
    const day = String(now.getDate()).padStart(2, '0');
    const hours = String(now.getHours()).padStart(2, '0');
    const minutes = String(now.getMinutes()).padStart(2, '0');
    return `${year}-${month}-${day}T${hours}:${minutes}`;
}

function getLocalDate() {
    return getLocalDateTime().split('T')[0];
}

// ---------------------------------------------------------
// LOAN AMORT HELPERS
// ---------------------------------------------------------

function formatPeso(value) {
    return '₱' + Number(value).toLocaleString('en-PH', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    });
}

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

    const amort = Number(popup.querySelector('#swalPartialPayment').value);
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
                ${escapeHtml(formatPeso(amort))} ÷ ${frequency} (${escapeHtml(frequencyLabel)})
            </div>
            <div style="color:${strongColor};font-weight:600;margin-top:2px">
                Partial Payment: ${escapeHtml(formatPeso(perCutoff))}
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
    const amountLabel = popup.querySelector('#swalPaymentLabel');
    const amountInput = popup.querySelector('#swalPartialPayment');
    const computedPaymentWrap = popup.querySelector('#swalComputedPartialPaymentWrap');
    const computedPaymentInput = popup.querySelector('#swalComputedPartialPayment');
    const manualToggle = popup.querySelector('#swalManualPaymentToggle');

    const update = (focusManual = false) => {
        const mandatory = isMandatoryLoanSelected(typeSelect);

        frequencyWrap.hidden = !mandatory;
        if (computedPaymentWrap) computedPaymentWrap.hidden = !mandatory;

        amountLabel.textContent = mandatory ? 'Loan Amort' : 'Partial Payment';
        amountInput.placeholder = mandatory ? 'Enter loan amort' : 'Enter partial payment';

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

// ---------------------------------------------------------
// DEDUCTION TYPES (PRELOAD + MEMORY CACHE)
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

    const requestVersion = deductionTypesCacheVersion;

    const requestPromise = (async () => {
        const response = await fetchJson(API.types);
        if (!response.success) {
            throw new Error(response.message || 'Unable to load deduction types.');
        }

        const types = response.data || [];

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

async function loadDeductionTypes() {
    if (isTypesCacheFresh()) {
        return cachedDeductionTypes;
    }
    return fetchAndCacheDeductionTypes();
}

function renderDeductionTypeOptions(types) {
    return types.map(type => `
        <option value="${escapeHtml(type.id)}" data-mandatory="${type.is_mandatory_loan ? '1' : '0'}">
            ${escapeHtml(type.title)}
        </option>
    `).join('');
}

function renderFrequencyOptions() {
    return REPAYMENT_FREQUENCIES.map(f => `
        <option value="${f.value}">${escapeHtml(f.label)}</option>
    `).join('');
}

// ---------------------------------------------------------
// ADD DEDUCTION
// ---------------------------------------------------------

async function openAddDeduction(panel, triggerButton = null) {
    // 🆕 Permission guard
    if (!permissionManager.can('employee-deduction.create')) {
        await Swal.fire({
            icon: 'error',
            title: 'Access Denied',
            text: 'You do not have permission to add deductions.',
            confirmButtonColor: '#dc2626',
            ...swalTheme(),
        });
        return;
    }

    const employeeId = state.selectedEmployeeId;
    const clientId = state.selectedClientId;

    if (!employeeId || !clientId) {
        await Swal.fire({ icon: 'info', title: 'Select an Employee', text: 'Please select an employee before adding a deduction.', confirmButtonColor: '#16a34a', ...swalTheme() });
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
        console.error('Failed to load deduction types:', error);
        await Swal.fire({ icon: 'error', title: 'Unable to Load Deduction Types', text: error.message || 'Something went wrong while loading deduction types.', confirmButtonColor: '#dc2626', ...swalTheme() });
        return;
    } finally {
        if (needsFetch && triggerButton && originalButtonHtml !== null) {
            triggerButton.innerHTML = originalButtonHtml;
        }
    }

    if (!types.length) {
        await Swal.fire({ icon: 'warning', title: 'No Deduction Types', text: 'There are currently no active deduction types available.', confirmButtonColor: '#16a34a', ...swalTheme() });
        return;
    }

    const today = getLocalDate();
    const addedAt = getLocalDateTime();
    const { didOpen: applyDarkInputs, ...formTheme } = swalFormTheme();

    const result = await Swal.fire({
        title: 'Add Deduction',
        html: `
            <div class="text-left space-y-3 mt-4">
                <div>
                    <label for="swalDeductionType" class="block text-sm font-medium text-gray-700 mb-1">Deduction Type</label>
                    <select id="swalDeductionType" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-green-500">
                        <option value="">Select deduction type</option>
                        ${renderDeductionTypeOptions(types)}
                    </select>
                </div>

                <!-- Lalabas lang sa mandatory loans (Pag-IBIG / SSS Loans & Calamity) -->
                <div id="swalFrequencyWrap" hidden>
                    <label for="swalRepaymentFrequency" class="block text-sm font-medium text-gray-700 mb-1">Repayment Frequency</label>
                    <select id="swalRepaymentFrequency" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-green-500">
                        <option value="">Select repayment frequency</option>
                        ${renderFrequencyOptions()}
                    </select>
                </div>

                <div>
                    <label for="swalTotalAmount" class="block text-sm font-medium text-gray-700 mb-1">Total Amount</label>
                    <input id="swalTotalAmount" type="number" min="0" step="0.01" placeholder="Enter total amount" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-green-500">
                </div>

                <div>
                    <label id="swalPaymentLabel" for="swalPartialPayment" class="block text-sm font-medium text-gray-700 mb-1">Partial Payment</label>
                    <input id="swalPartialPayment" type="number" min="0" step="0.01" placeholder="Enter partial payment" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-green-500">
                </div>

                <!-- Partial Payment (auto-computed by default for mandatory loans; unlockable via checkbox) -->
                <div id="swalComputedPartialPaymentWrap" hidden>
                    <label for="swalComputedPartialPayment" class="block text-sm font-medium text-gray-700 mb-1">Partial Payment</label>
                    <input id="swalComputedPartialPayment" type="number" min="0" step="0.01" placeholder="Auto-computed from Loan Amort" readonly disabled class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-green-500">
                    <label for="swalManualPaymentToggle" class="inline-flex items-center gap-2 mt-2 text-xs font-medium text-gray-600 cursor-pointer select-none">
                        <input id="swalManualPaymentToggle" type="checkbox" class="h-4 w-4 rounded accent-green-600 cursor-pointer">
                        <span>Set Partial Payment Manually</span>
                    </label>
                    <div id="swalPaymentPreview" hidden></div>
                </div>

                <div>
                    <label for="swalStartDate" class="block text-sm font-medium text-gray-700 mb-1">Start Payment Date</label>
                    <input id="swalStartDate" type="date" value="${today}" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-green-500">
                </div>
                <div>
                    <label for="swalEndDate" class="block text-sm font-medium text-gray-700 mb-1">End Payment Date</label>
                    <input id="swalEndDate" type="date" min="${today}" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-green-500">
                    <p class="text-xs text-gray-500 mt-1">Optional</p>
                </div>
                <div>
                    <label for="swalAddedAt" class="block text-sm font-medium text-gray-700 mb-1">Added At</label>
                    <input id="swalAddedAt" type="datetime-local" value="${addedAt}" readonly class="w-full border border-gray-200 bg-gray-100 rounded-lg px-3 py-2 text-sm text-gray-500 cursor-not-allowed">
                </div>
            </div>
        `,
        showCancelButton: true,
        confirmButtonText: 'Save',
        cancelButtonText: 'Cancel',
        confirmButtonColor: '#16a34a',
        cancelButtonColor: '#6b7280',
        focusConfirm: false,
        showLoaderOnConfirm: true,
        allowOutsideClick: () => !Swal.isLoading(),
        ...formTheme,
        didOpen: () => {
            applyDarkInputs();
            setupLoanAmortFields();
        },
        preConfirm: async () => {
            const popup = Swal.getPopup();
            const typeSelect = popup.querySelector('#swalDeductionType');
            const deductionTypeId = typeSelect.value;
            const mandatory = isMandatoryLoanSelected(typeSelect);
            const isManualPayment = mandatory && Boolean(popup.querySelector('#swalManualPaymentToggle')?.checked);
            const totalAmount = popup.querySelector('#swalTotalAmount').value;
            const amountValue = popup.querySelector('#swalPartialPayment').value;
            const manualPaymentValue = popup.querySelector('#swalComputedPartialPayment')?.value ?? '';
            const frequency = popup.querySelector('#swalRepaymentFrequency').value;
            const startDate = popup.querySelector('#swalStartDate').value;
            const endDate = popup.querySelector('#swalEndDate').value;

            if (!deductionTypeId) { Swal.showValidationMessage('Please select a deduction type.'); return false; }
            if (mandatory && !isManualPayment && !frequency) { Swal.showValidationMessage('Please select a repayment frequency.'); return false; }
            if (totalAmount === '' || !Number.isFinite(Number(totalAmount)) || Number(totalAmount) < 0) { Swal.showValidationMessage('Please enter a valid total amount.'); return false; }

            if (mandatory) {
                if (isManualPayment) {
                    if (manualPaymentValue === '' || !Number.isFinite(Number(manualPaymentValue)) || Number(manualPaymentValue) < 0) {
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
            } else if (amountValue === '' || !Number.isFinite(Number(amountValue)) || Number(amountValue) < 0) {
                Swal.showValidationMessage('Please enter a valid partial payment.');
                return false;
            }

            if (!startDate) { Swal.showValidationMessage('Please select a start payment date.'); return false; }
            if (endDate && endDate < startDate) { Swal.showValidationMessage('End Payment Date must be on or after Start Payment Date.'); return false; }

            const payload = {
                emp_id: employeeId,
                client_id: clientId,
                deduction_type_id: Number(deductionTypeId),
                total_amount: Number(totalAmount),
                start_date: startDate,
                end_date: endDate || null,
                is_manual_payment: isManualPayment,
            };

            if (mandatory) {
                if (isManualPayment) {
                    payload.payment = Number(manualPaymentValue);
                    if (amountValue !== '') payload.loan_amort = Number(amountValue);
                    if (frequency !== '') payload.repayment_frequency = Number(frequency);
                } else {
                    // Server ang magco-compute ng payment (loan_amort ÷ frequency).
                    payload.loan_amort = Number(amountValue);
                    payload.repayment_frequency = Number(frequency);
                }
            } else {
                payload.payment = Number(amountValue);
            }

            try {
                const response = await fetchJson(API.store, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify(payload),
                });
                if (!response.success) throw new Error(response.message || 'Failed to save deduction.');
                return response;
            } catch (error) {
                console.error('Failed to save deduction:', error);
                Swal.showValidationMessage(error.message || 'Something went wrong while saving.');
                return false;
            }
        },
    });

    if (!result.isConfirmed) return;

    const saved = result.value?.data;
    const savedNote = saved?.repayment_frequency
        ? ` Partial payment: ${formatPeso(saved.payment)}.`
        : '';

    await Swal.fire({
        icon: 'success',
        title: 'Deduction Added!',
        text: (result.value?.message || 'The deduction has been successfully saved.') + savedNote,
        confirmButtonColor: '#16a34a',
        ...swalTheme(),
    });

    try {
        await loadDeductions(panel, employeeId);
    } catch (error) {
        console.error('Failed to refresh deductions:', error);
    }
}

export function initAddDeduction(panel) {
    if (!panel) return;
    const button = panel.querySelector('#btnAddDeduction');
    if (!button) { console.error('Add Deduction button not found.'); return; }

    bindDeductionTypesCacheSync();
    preloadDeductionTypes();

    if (button.dataset.addDeductionInitialized === 'true') return;
    button.dataset.addDeductionInitialized = 'true';

    button.addEventListener('click', async () => {
        if (isOpeningAddDeduction) return;
        isOpeningAddDeduction = true;
        button.disabled = true;
        button.classList.add('opacity-70', 'pointer-events-none');

        try {
            await openAddDeduction(panel, button);
        } finally {
            isOpeningAddDeduction = false;
            button.disabled = false;
            button.classList.remove('opacity-70', 'pointer-events-none');
        }
    });
}