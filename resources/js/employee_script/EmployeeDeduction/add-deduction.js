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

function renderLoanAmortPreview(popup, mandatory) {
    const preview = popup.querySelector('#swalPaymentPreview');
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

    if (!Number.isFinite(amort) || amort <= 0 || !frequency) {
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

    const update = () => {
        const mandatory = isMandatoryLoanSelected(typeSelect);

        frequencyWrap.hidden = !mandatory;
        amountLabel.textContent = mandatory ? 'Loan Amort' : 'Partial Payment';
        amountInput.placeholder = mandatory ? 'Enter loan amort' : 'Enter partial payment';

        if (!mandatory) frequencySelect.value = '';

        renderLoanAmortPreview(popup, mandatory);
    };

    typeSelect.addEventListener('change', update);
    amountInput.addEventListener('input', update);
    frequencySelect.addEventListener('change', update);

    update();
}

// ---------------------------------------------------------
// DEDUCTION TYPES
// ---------------------------------------------------------

async function loadDeductionTypes() {
    const response = await fetchJson(API.types);
    if (!response.success) throw new Error(response.message || 'Unable to load deduction types.');
    return response.data || [];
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

async function openAddDeduction(panel) {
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

    let types = [];
    try {
        types = await loadDeductionTypes();
    } catch (error) {
        console.error('Failed to load deduction types:', error);
        await Swal.fire({ icon: 'error', title: 'Unable to Load Deduction Types', text: error.message || 'Something went wrong while loading deduction types.', confirmButtonColor: '#dc2626', ...swalTheme() });
        return;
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
            const totalAmount = popup.querySelector('#swalTotalAmount').value;
            const amountValue = popup.querySelector('#swalPartialPayment').value;
            const frequency = popup.querySelector('#swalRepaymentFrequency').value;
            const startDate = popup.querySelector('#swalStartDate').value;
            const endDate = popup.querySelector('#swalEndDate').value;

            if (!deductionTypeId) { Swal.showValidationMessage('Please select a deduction type.'); return false; }
            if (mandatory && !frequency) { Swal.showValidationMessage('Please select a repayment frequency.'); return false; }
            if (totalAmount === '' || !Number.isFinite(Number(totalAmount)) || Number(totalAmount) < 0) { Swal.showValidationMessage('Please enter a valid total amount.'); return false; }

            if (mandatory) {
                if (amountValue === '' || !Number.isFinite(Number(amountValue)) || Number(amountValue) <= 0) { Swal.showValidationMessage('Please enter a valid loan amort.'); return false; }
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
            };

            if (mandatory) {
                // Server ang magco-compute ng payment (loan_amort ÷ frequency).
                payload.loan_amort = Number(amountValue);
                payload.repayment_frequency = Number(frequency);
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
    if (button.dataset.addDeductionInitialized === 'true') return;
    button.dataset.addDeductionInitialized = 'true';
    button.addEventListener('click', () => { openAddDeduction(panel); });
}