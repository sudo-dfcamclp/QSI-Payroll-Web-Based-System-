import { state } from './state.js';
import { API } from './config.js';
import {
    fetchJson,
    renderPagination,
    setHtml,
    setText,
    escapeHtml,
} from './helpers.js';

const PER_PAGE = 10;

// ---------------------------------------------------------
// Formatters
// ---------------------------------------------------------

function formatAmount(value) {
    const amount = Number(value);

    if (!Number.isFinite(amount)) {
        return '—';
    }

    return amount.toLocaleString('en-PH', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    });
}

function formatDate(value, includeTime = false) {
    if (!value) return '—';

    if (!includeTime && /^\d{4}-\d{2}-\d{2}$/.test(String(value))) {
        const [year, month, day] = String(value).split('-');
        return `${month}/${day}/${year}`;
    }

    const date = new Date(value);

    if (Number.isNaN(date.getTime())) {
        return escapeHtml(value);
    }

    return date.toLocaleString('en-PH', {
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
        ...(includeTime
            ? {
                hour: '2-digit',
                minute: '2-digit',
            }
            : {}),
    });
}

function abortActiveRequest() {
    if (state.paymentHistoryController) {
        state.paymentHistoryController.abort();
        state.paymentHistoryController = null;
    }
}

function clearSummaryAndPagination(panel) {
    const summaryEl = panel.querySelector('#paymentHistorySummary');
    if (summaryEl) {
        summaryEl.innerHTML = '';
        summaryEl.classList.add('hidden');
        summaryEl.classList.remove('flex');
    }

    const paginationEl = panel.querySelector('#paymentDetailsPagination');
    if (paginationEl) {
        paginationEl.innerHTML = '';
    }
}

function renderSummary(panel, count, totalPaid) {
    const summaryEl = panel.querySelector('#paymentHistorySummary');
    if (!summaryEl) return;

    if (!count) {
        summaryEl.innerHTML = '';
        summaryEl.classList.add('hidden');
        summaryEl.classList.remove('flex');
        return;
    }

    summaryEl.innerHTML = `
        <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-medium bg-green-50 text-green-700 dark:bg-green-900/30 dark:text-green-300">
            <span>Total Paid:</span>
            <span class="font-semibold">₱${formatAmount(totalPaid)}</span>
        </span>
    `;
    summaryEl.classList.remove('hidden');
    summaryEl.classList.add('flex');
}

// ---------------------------------------------------------
// Reset Payment History (Initial / Switching Employee)
// ---------------------------------------------------------

export function resetPaymentDetails(panel) {
    abortActiveRequest();

    state.selectedDeductionId = null;
    state.selectedDeductionTitle = '';
    state.paymentHistoryPage = 1;

    setText(panel, 'paymentHistorySubtitle', 'Select a deduction to view payment history');
    clearSummaryAndPagination(panel);

    setHtml(
        panel,
        'paymentDetailsTableBody',
        `
            <tr>
                <td colspan="5"
                    class="px-4 py-10 text-center text-sm text-gray-500 dark:text-gray-400">
                    Select a deduction to view payment history.
                </td>
            </tr>
        `
    );
}

// ---------------------------------------------------------
// Render Payment History Rows
// ---------------------------------------------------------

function renderPaymentRows(panel, payments) {
    if (!Array.isArray(payments) || !payments.length) {
        setHtml(
            panel,
            'paymentDetailsTableBody',
            `
                <tr>
                    <td colspan="5"
                        class="px-4 py-10 text-center text-sm text-gray-500 dark:text-gray-400">
                        No payment history found.
                    </td>
                </tr>
            `
        );
        return;
    }

    setHtml(
        panel,
        'paymentDetailsTableBody',
        payments.map(payment => `
            <tr class="hover:bg-gray-50 dark:hover:bg-gray-600/40 transition-colors">
                <td class="px-3 py-3 text-right whitespace-nowrap">
                    <span class="text-xs font-semibold text-green-600 dark:text-green-400 tabular-nums">
                        ₱${formatAmount(payment.amount)}
                    </span>
                </td>
                <td class="px-3 py-3 whitespace-nowrap">
                    <span class="text-xs text-gray-700 dark:text-gray-200 tabular-nums">
                        ${escapeHtml(formatDate(payment.start_date))}
                    </span>
                </td>
                <td class="px-3 py-3 whitespace-nowrap">
                    <span class="text-xs text-gray-700 dark:text-gray-200 tabular-nums">
                        ${escapeHtml(formatDate(payment.end_date))}
                    </span>
                </td>
                <td class="px-3 py-3 whitespace-nowrap">
                    <span class="text-xs text-gray-700 dark:text-gray-200">
                        ${escapeHtml(payment.entry_by_name || '—')}
                    </span>
                </td>
                <td class="px-3 py-3 whitespace-nowrap">
                    <span class="text-xs text-gray-700 dark:text-gray-200 tabular-nums">
                        ${escapeHtml(formatDate(payment.created_at, true))}
                    </span>
                </td>
            </tr>
        `).join('')
    );
}

// ---------------------------------------------------------
// Load Payment History On Demand (AJAX)
// ---------------------------------------------------------

export async function loadPaymentHistory(
    panel,
    deductionId,
    deductionTitle = '',
    page = 1
) {
    if (!panel || !deductionId) {
        resetPaymentDetails(panel);
        return;
    }

    abortActiveRequest();

    const controller = new AbortController();
    state.paymentHistoryController = controller;
    state.selectedDeductionId = String(deductionId);
    state.selectedDeductionTitle = deductionTitle || state.selectedDeductionTitle || 'Selected Deduction';
    state.paymentHistoryPage = page;

    setText(
        panel,
        'paymentHistorySubtitle',
        `Payment history for ${state.selectedDeductionTitle}`
    );
    clearSummaryAndPagination(panel);

    setHtml(
        panel,
        'paymentDetailsTableBody',
        `
            <tr>
                <td colspan="5"
                    class="px-4 py-10 text-center text-sm text-gray-400">
                    <i class="fa-solid fa-spinner fa-spin text-green-600 mr-2"></i>
                    Loading payment history...
                </td>
            </tr>
        `
    );

    try {
        const params = new URLSearchParams({
            employee_deduction_id: String(deductionId),
            page: String(page),
            per_page: String(PER_PAGE),
        });

        const response = await fetchJson(`${API.payments}?${params.toString()}`, {
            signal: controller.signal,
        });

        // Ignore stale response if user switched deductions or employees
        if (String(state.selectedDeductionId) !== String(deductionId)) {
            return;
        }

        const payments = Array.isArray(response.data) ? response.data : [];
        const total = Number(response.count ?? payments.length);
        const totalPaid = Number(response.total_paid ?? 0);

        renderPaymentRows(panel, payments);
        renderSummary(panel, total, totalPaid);

        const paginationEl = panel.querySelector('#paymentDetailsPagination');
        if (paginationEl && response.meta && response.meta.last_page > 1) {
            renderPagination(
                paginationEl,
                response.meta,
                nextPage => loadPaymentHistory(panel, deductionId, state.selectedDeductionTitle, nextPage),
                'payments'
            );
        }
    } catch (error) {
        if (error.name === 'AbortError') {
            return;
        }

        if (String(state.selectedDeductionId) !== String(deductionId)) {
            return;
        }

        console.error('Failed to load payment history:', error);

        setHtml(
            panel,
            'paymentDetailsTableBody',
            `
                <tr>
                    <td colspan="5"
                        class="px-4 py-10 text-center text-sm text-red-500">
                        Failed to load payment history.
                    </td>
                </tr>
            `
        );
    } finally {
        if (state.paymentHistoryController === controller) {
            state.paymentHistoryController = null;
        }
    }
}
