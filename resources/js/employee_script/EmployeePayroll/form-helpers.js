// form-helpers.js
import { saveModuleState, getModuleState } from '../../components/localstorage.js';

const PAYROLL_STATUS_BASE = 'inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-semibold';
const PAYROLL_STATUS_PENDING = `${PAYROLL_STATUS_BASE} bg-amber-100 text-amber-700 dark:bg-amber-900/40 dark:text-amber-300`;
const PAYROLL_STATUS_DONE = `${PAYROLL_STATUS_BASE} bg-green-100 text-green-700 dark:bg-green-900/40 dark:text-green-300`;

const BADGE_FILLED = ['bg-green-100', 'text-green-700', 'dark:bg-green-900/40', 'dark:text-green-300'];
const BADGE_EMPTY = ['bg-gray-100', 'text-gray-500', 'dark:bg-gray-700', 'dark:text-gray-400'];

export function createFormHelpers({
    panel, view, get,
    clientId, periodId, formStateKey,
    cutoff, clientName,
    getDeductions = () => [],
    getOtherDeductionManager = () => null,
}) {
    const viewHandlers = view.__payrollViewHandlers || (view.__payrollViewHandlers = {});

    function bindViewListener(eventName, handler) {
        if (viewHandlers[eventName]) {
            view.removeEventListener(eventName, viewHandlers[eventName]);
        }
        viewHandlers[eventName] = handler;
        view.addEventListener(eventName, handler);
    }

    function clampInputValue(input) {
        if (!input || input.type !== 'number') return null;
        const raw = input.value;
        if (raw === '' || raw === '-' || raw === '.' || raw === '-.') return null;
        const num = Number(raw);
        if (!Number.isFinite(num)) return null;
        const min = input.min !== '' ? Number(input.min) : -Infinity;
        const max = input.max !== '' ? Number(input.max) : Infinity;
        let clamped = num;
        if (num < min) clamped = min;
        if (num > max) clamped = max;
        if (clamped !== num) input.value = String(clamped);
        return clamped;
    }

    function enforceMaxOnInput(input) {
        if (!input || input.type !== 'number') return;
        const max = input.max !== '' ? Number(input.max) : Infinity;
        let raw = input.value;
        if (raw === '' || raw === '-' || raw === '.') return;

        const dotIndex = raw.indexOf('.');
        if (dotIndex !== -1 && raw.length - dotIndex - 1 > 2) {
            raw = raw.slice(0, dotIndex + 3);
            input.value = raw;
        }

        const sign = raw.startsWith('-') ? '-' : '';
        const absRaw = sign ? raw.slice(1) : raw;
        const integerPart = absRaw.split('.')[0];
        const decimalPart = absRaw.includes('.') ? '.' + absRaw.split('.')[1] : '';
        const maxAbs = Math.abs(max);
        const maxIntDigits = Number.isFinite(maxAbs) && maxAbs > 0
            ? String(Math.floor(maxAbs)).length
            : 9;

        if (integerPart.length > maxIntDigits) {
            const trimmedInt = integerPart.slice(0, maxIntDigits);
            input.value = sign + trimmedInt + decimalPart;
        }

        const num = Number(input.value);
        if (!Number.isFinite(num)) return;
        if (num > max) input.value = String(max);
    }

    function clampAllNumberInputs() {
        panel.querySelectorAll('input[type="number"]').forEach(input => {
            clampInputValue(input);
        });
    }

    // ✅ FIX: tumatanggap ng (panel, { autoOpen }) para tugma sa mga tawag
    //    na syncPayrollGroups(panel, { autoOpen: true }).
    function syncPayrollGroups(_panel, { autoOpen = false } = {}) {
        panel.querySelectorAll('[data-payroll-group]').forEach(group => {
            let filled = 0;
            group.querySelectorAll('input[type="number"]').forEach(input => {
                const num = Number(input.value);
                if (input.value !== '' && Number.isFinite(num) && num !== 0) filled++;
            });

            const badge = group.querySelector('[data-group-badge]');
            if (badge) {
                badge.textContent = filled ? `${filled} filled` : 'Empty';
                badge.classList.remove(...BADGE_FILLED, ...BADGE_EMPTY);
                badge.classList.add(...(filled ? BADGE_FILLED : BADGE_EMPTY));
            }

            if (autoOpen) {
                group.open = filled > 0 || group.hasAttribute('data-default-open');
            }
        });
    }

    function setPayrollStatusBadge(status) {
        const el = get('payrollStatus');
        if (!el) return;
        const isDone = status === 'done';
        el.className = isDone ? PAYROLL_STATUS_DONE : PAYROLL_STATUS_PENDING;
        el.innerHTML = `<span class="h-1.5 w-1.5 rounded-full ${isDone ? 'bg-green-500' : 'bg-amber-500'}"></span>${isDone ? 'Done' : 'Pending'}`;
    }

    function activatePayrollTab(activeTab) {
        const pendingTab = get('payrollPendingTab');
        const doneTab = get('payrollDoneTab');
        const pendingPanel = get('payrollPendingPanel');
        const donePanel = get('payrollDonePanel');

        const showPending = activeTab === pendingTab;
        pendingPanel?.classList.toggle('hidden', !showPending);
        donePanel?.classList.toggle('hidden', showPending);
        donePanel?.classList.toggle('flex', !showPending);
        pendingTab?.setAttribute('aria-selected', String(showPending));
        doneTab?.setAttribute('aria-selected', String(!showPending));

        const activeClasses = ['bg-white', 'font-semibold', 'text-green-700', 'shadow-sm', 'dark:bg-gray-700', 'dark:text-green-400'];
        const inactiveClasses = ['font-medium', 'text-gray-500', 'dark:text-gray-400'];

        [pendingTab, doneTab].forEach((tab, index) => {
            if (!tab) return;
            const isActive = showPending ? index === 0 : index === 1;
            tab.classList.remove(...activeClasses, ...inactiveClasses);
            tab.classList.add(...(isActive ? activeClasses : inactiveClasses));
        });

        view.dataset.activePayrollTab = showPending ? 'pending' : 'done';
        if (view.dataset.payrollFormInitialized === 'true') persistState();
    }

    function persistState() {
        if (!clientId || !periodId) return;

        const fields = {};
        panel.querySelectorAll('input[id], select[id], textarea[id]').forEach(input => {
            if (['payrollClientName', 'payrollCutoffPeriod', 'payrollCutoffNumber', 'payrollPayDate', 'switchSss', 'switchPagibig', 'switchPhilhealth', 'switchTax', 'switchCoverUp'].includes(input.id)) return;
            fields[input.id] = input.value;
        });

        const switches = {
            deduct_sss: get('switchSss')?.checked ?? true,
            deduct_pagibig: get('switchPagibig')?.checked ?? true,
            deduct_philhealth: get('switchPhilhealth')?.checked ?? true,
            deduct_tax: get('switchTax')?.checked ?? true,
            deduct_cover_up: get('switchCoverUp')?.checked ?? false,
        };

        const data = {
            clientId,
            clientName,
            periodId,
            cutoff: cutoff ? {
                period_id: cutoff.period_id,
                cutoff_no: cutoff.cutoff_no,
                start_date: cutoff.start_date,
                end_date: cutoff.end_date,
                pay_date: cutoff.pay_date,
            } : null,
            fields,
            deductions: getDeductions(),
            switches,
            activeTab: view.dataset.activePayrollTab || 'pending',
            selectedEmployeeId: view.dataset.selectedEmployeeId || '',
            selectedEmployeeRates: view.dataset.selectedEmployeeRates || '[]',
            selectedPayrollStatus: view.dataset.selectedPayrollStatus || '',
            savedAt: new Date().toISOString(),
        };

        saveModuleState(formStateKey, data, 'session');
    }

    function restoreState() {
        const saved = getModuleState(formStateKey, 'session');
        if (!saved || Object.keys(saved).length === 0) return null;
        if (String(saved.clientId) !== clientId || String(saved.periodId) !== periodId) return null;

        Object.entries(saved.fields || {}).forEach(([id, value]) => {
            const input = get(id);
            if (input && 'value' in input) {
                input.value = value ?? '';
                if (input.type === 'number') clampInputValue(input);
            }
        });

        if (saved.switches) {
            if (get('switchSss')) get('switchSss').checked = saved.switches.deduct_sss;
            if (get('switchPagibig')) get('switchPagibig').checked = saved.switches.deduct_pagibig;
            if (get('switchPhilhealth')) get('switchPhilhealth').checked = saved.switches.deduct_philhealth;
            if (get('switchTax')) get('switchTax').checked = saved.switches.deduct_tax ?? true;
            if (get('switchCoverUp')) get('switchCoverUp').checked = saved.switches.deduct_cover_up ?? false;
        }

        // ✅ I-restore ang manual deductions
        const savedDeductions = Array.isArray(saved.deductions) ? saved.deductions : [];
        getOtherDeductionManager()?.restoreManualDeductions(savedDeductions);

        view.dataset.selectedEmployeeId = saved.selectedEmployeeId || '';
        view.dataset.selectedEmployeeRates = saved.selectedEmployeeRates || '[]';
        view.dataset.selectedPayrollStatus = saved.selectedPayrollStatus || '';
        view.dataset.activePayrollTab = saved.activeTab || 'pending';

        return saved;
    }

    return {
        bindViewListener,
        clampInputValue,
        enforceMaxOnInput,
        clampAllNumberInputs,
        syncPayrollGroups,
        setPayrollStatusBadge,
        activatePayrollTab,
        persistState,
        restoreState,
    };
}