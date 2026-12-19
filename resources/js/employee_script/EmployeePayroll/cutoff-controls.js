// cutoff-controls.js
import Swal from 'sweetalert2';
import permissionManager from '../../components/permission-manager.js';

const ALLOW_REOPEN = true;

const CUTOFF_BUTTON_BASE = 'w-full sm:w-auto justify-center inline-flex items-center gap-2 rounded-lg px-3 py-2 text-sm font-semibold text-white transition disabled:cursor-not-allowed disabled:opacity-50 cursor-pointer';
const CUTOFF_BUTTON_OPEN = `${CUTOFF_BUTTON_BASE} bg-green-600 hover:bg-green-700`;
const CUTOFF_BUTTON_DONE = `${CUTOFF_BUTTON_BASE} bg-amber-500 hover:bg-amber-600`;

const CUTOFF_BADGE_BASE = 'inline-flex w-full sm:w-auto justify-center items-center gap-1.5 rounded-full px-3 py-1.5 text-xs font-semibold';
const CUTOFF_BADGE_OPEN = `${CUTOFF_BADGE_BASE} bg-gray-100 text-gray-600 dark:bg-gray-700 dark:text-gray-300`;
const CUTOFF_BADGE_DONE = `${CUTOFF_BADGE_BASE} bg-green-100 text-green-700 dark:bg-green-900/40 dark:text-green-300`;

function swalTheme() {
    const isDark = document.documentElement.classList.contains('dark');
    return {
        background: isDark ? '#1f2937' : '#ffffff',
        color: isDark ? '#e5e7eb' : '#111827',
    };
}

function escapeHtml(value) {
    return String(value ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
}

export function createCutoffControls({
    panel, view, get, ctx,
    getComputation, formHelpers, refreshActionButtons,
}) {
    function updateCutoffControls({ isClosed, pendingCount = 0, totalCount = 0 }) {
        const computation = getComputation();

        view.dataset.cutoffClosed = String(Boolean(isClosed));
        view.dataset.pendingCount = String(pendingCount);
        view.dataset.totalCount = String(totalCount);

        // Lock / unlock ang form
        computation?.setLocked(isClosed);

        // Add Deduction button
        const addDeductionButton = get('payrollAddDeductionButton');
        if (addDeductionButton) {
            addDeductionButton.disabled = isClosed;
            addDeductionButton.classList.toggle('cursor-not-allowed', isClosed);
            addDeductionButton.classList.toggle('cursor-pointer', !isClosed);
        }

        // Save / Generate Report / Generate Payslip
        refreshActionButtons();

        // Status badge
        const badge = get('payrollCutoffStatusBadge');
        if (badge) {
            badge.className = isClosed ? CUTOFF_BADGE_DONE : CUTOFF_BADGE_OPEN;
            badge.innerHTML = `<span class="h-1.5 w-1.5 rounded-full ${isClosed ? 'bg-green-500' : 'bg-gray-400'}"></span>${isClosed ? 'Cutoff: Done' : 'Cutoff: Open'}`;
        }

        // Main button
        const button = get('payrollCloseCutoffButton');
        if (!button) return;

        if (isClosed) {
            button.className = CUTOFF_BUTTON_DONE;
            button.classList.toggle('hidden', !ALLOW_REOPEN);
            button.innerHTML = '<i class="fa-solid fa-lock-open"></i><span>Reopen Cutoff</span>';
            button.disabled = false;
            button.title = 'Reopen this cutoff so payroll can be edited again.';
            return;
        }

        button.className = CUTOFF_BUTTON_OPEN;
        button.innerHTML = '<i class="fa-solid fa-circle-check"></i><span>Mark as Done</span>';

        if (totalCount === 0) {
            button.disabled = true;
            button.title = 'No employees to process in this cutoff.';
        } else if (pendingCount > 0) {
            button.disabled = true;
            button.title = `${pendingCount} employee(s) still pending. Finish all payroll first.`;
        } else {
            button.disabled = false;
            button.title = 'All payroll is done. Mark this cutoff as done to lock it.';
        }
    }

    function refreshCutoffControlsFromDataset() {
        updateCutoffControls({
            isClosed: view.dataset.cutoffClosed === 'true',
            pendingCount: Number(view.dataset.pendingCount || 0),
            totalCount: Number(view.dataset.totalCount || 0),
        });
    }

    async function submitCutoffStatus(newStatus) {
        if (!permissionManager.can('employee-payroll.update')) {
            throw new Error('You do not have permission to change the cutoff status.');
        }

        const activeClientId = String(view.dataset.clientId || '');
        const activePeriodId = String(view.dataset.periodId || '');
        const baseUrl = view.dataset.cutoffStatusUrl;

        if (!baseUrl || !activeClientId || !activePeriodId) {
            throw new Error('Missing client, cutoff, or status URL.');
        }

        const url = `${baseUrl.replace(/\/+$/, '')}/${encodeURIComponent(activePeriodId)}/status`;

        const response = await fetch(url, {
            method: 'PATCH',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
            },
            credentials: 'same-origin',
            body: JSON.stringify({ client_id: activeClientId, status: newStatus }),
        });

        let data = {};
        try { data = await response.json(); } catch { /* ignore */ }

        if (!response.ok || data.success === false) {
            const error = new Error(
                data?.errors?.status?.[0] ||
                data?.message ||
                'Unable to update cutoff status.'
            );
            error.pendingEmployees = Array.isArray(data?.errors?.pending_employees)
                ? data.errors.pending_employees
                : [];
            throw error;
        }

        return data;
    }

    async function handleCutoffButtonClick() {
        const isClosed = view.dataset.cutoffClosed === 'true';
        if (isClosed && !ALLOW_REOPEN) return;

        const newStatus = isClosed ? 0 : 1;
        const button = get('payrollCloseCutoffButton');

        const closeWarning = ALLOW_REOPEN
            ? 'Once done, payroll in this cutoff can no longer be edited until the cutoff is reopened.'
            : 'Once done, payroll in this cutoff can no longer be edited or reopened.';

        const confirmation = await Swal.fire({
            icon: 'warning',
            title: isClosed ? 'Reopen this cutoff?' : 'Mark this cutoff as done?',
            text: isClosed
                ? 'Payroll in this cutoff can be edited again.'
                : closeWarning,
            showCancelButton: true,
            confirmButtonText: isClosed ? 'Yes, reopen' : 'Yes, mark as done',
            cancelButtonText: 'Cancel',
            confirmButtonColor: isClosed ? '#f59e0b' : '#16a34a',
            ...swalTheme(),
        });

        if (!confirmation.isConfirmed) return;

        if (button) button.disabled = true;

        try {
            const result = await submitCutoffStatus(newStatus);

            updateCutoffControls({
                isClosed: newStatus === 1,
                pendingCount: Number(view.dataset.pendingCount || 0),
                totalCount: Number(view.dataset.totalCount || 0),
            });

            if (ctx.currentCutoffs) {
                const item = ctx.currentCutoffs.find(c => String(c.period_id) === String(view.dataset.periodId));
                if (item) item.status = newStatus;
            }

            Swal.fire({
                toast: true,
                position: 'top-end',
                icon: 'success',
                title: result?.message || (newStatus === 1 ? 'Cutoff marked as done.' : 'Cutoff reopened.'),
                showConfirmButton: false,
                timer: 2500,
                timerProgressBar: true,
                ...swalTheme(),
            });

            view.dispatchEvent(new CustomEvent('payroll:refresh-employees', { bubbles: true }));
        } catch (error) {
            const pending = error.pendingEmployees || [];
            const listHtml = pending.length
                ? `<ul class="mt-3 max-h-48 overflow-y-auto text-left text-sm list-disc pl-6">${pending.slice(0, 15).map(name => `<li>${escapeHtml(name)}</li>`).join('')}</ul>${pending.length > 15 ? `<p class="mt-2 text-xs opacity-70">...and ${pending.length - 15} more</p>` : ''}`
                : '';

            Swal.fire({
                icon: 'error',
                title: 'Cannot update cutoff',
                html: `<p>${escapeHtml(error.message || 'Unable to update cutoff status.')}</p>${listHtml}`,
                ...swalTheme(),
            });

            refreshCutoffControlsFromDataset();
        }
    }

    return {
        updateCutoffControls,
        refreshCutoffControlsFromDataset,
        submitCutoffStatus,
        handleCutoffButtonClick,
    };
} 