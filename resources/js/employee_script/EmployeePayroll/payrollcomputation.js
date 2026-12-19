// payrollcomputation.js
import Swal from 'sweetalert2';
import permissionManager from '../../components/permission-manager.js';


function swalTheme() {
    const isDark = document.documentElement.classList.contains('dark');
    return {
        background: '#374151', // gray-700
        color: '#e5e7eb'       // gray-200
    };
}

export function createPayrollComputation({ panel, view, get, getDeductions, persistState }) {
    let debounceTimer = null;
    let activeController = null;
    let requestSequence = 0;
    let activeEmployeeKey = null;
    const switchState = { switchSss: true, switchPagibig: true, switchPhilhealth: true, switchTax: true, switchCoverUp: false };
    let skipBackendSwitchesOnNextCompute = false;
    let hasReceivedInitialSwitches = false;
    let userSetSwitchIntent = false;

    let locked = false;

    const switchControlledInputIds = [
        'payrollSss', 'payrollSssEmployer',
        'payrollPagibig', 'payrollPagibigEmployer',
        'payrollPhilhealth', 'payrollPhilhealthEmployer',
        'payrollWithholdingTax',
        'payrollCoverUp'
    ];

    const money = value => new Intl.NumberFormat('en-PH', { style: 'currency', currency: 'PHP', minimumFractionDigits: 2 }).format(Number(value) || 0);

    const fieldMap = {
        payrollDaysWorked: 'days_present', payrollDaysAbsent: 'days_absent', payrollHoursWorked: 'hours_worked',
        payrollRegularHours: 'ot_hrs', payrollNightDiffHours: 'night_diff_ot',
        payrollRestDayHours: 'rest_day_ot_hrs', payrollRestDayOtHours: 'sunday_ot',
        payrollSpecialHolidayHours: 'sp_hol_hrs', payrollSpecialHolidayOtHours: 'sp_hol_ot_hrs',
        payrollSpecialHolidayRestDayHours: 'excess_ot_hrs', payrollSpecialHolidayRestDayOtHours: 'excess_sun_sp_ot_hrs',
        payrollLegalHolidayHours: 'leg_hol_hrs', payrollLegalHolidayOtHours: 'leg_hol_ot_hrs',
        payrollLegalHolidayRestDayHours: 'excess_leg_hol_ot_hrs', payrollLegalHolidayRestDayOtHours: 'excess_sun_leg_ot_hrs',
        payrollFixedAllowance: 'allowance', payrollLoadAllowance: 'load_allow', payrollMealAllowance: 'meal_allow', payrollTranspoAllowance: 'transpo_allow',
        payrollAdjustment: 'salary_adj', payrollIncentive: 'incentive_pay', payrollThirteenthMonth: 'thirteenth_month_pay', payrollLateHours: 'tardy_hrs',

        // ✅ SIL and Commission
        payrollSil: 'sil_pay',
        payrollCommission: 'commission_pay',

        // ✅ Cover Up (CU) — read-only, automatic sa backend
        // payrollCoverUp: 'cover_up_pay',

        // Night differential / premium combinations (8)
        payrollLegalHolidayNightDiffHours: 'leg_hol_nd_hrs',
        payrollSpecialHolidayNightDiffHours: 'sp_hol_nd_hrs',
        payrollRestDayNightDiffOvertimeHours: 'rest_day_nd_ot_hrs',
        payrollRestDayNightDiffHours: 'rest_day_nd_hrs',
        payrollNightDiffOvertimeHours: 'nd_ot_hrs',
        payrollSpecialHolidayRestDayNightDiffHours: 'sp_hol_rest_day_nd_hrs',
        payrollLegalHolidayRestDayNightDiffHours: 'leg_hol_rest_day_nd_hrs',
        payrollSpecialHolidayNightDiffOvertimeHours: 'sp_hol_nd_ot_hrs'
    };

    const previewMap = {
        previewDaysWorked: ['basic_pay'], previewRegularOT: ['regular_ot_pay'], previewNightDiff: ['night_diff_pay'],
        previewRestDay: ['rest_day_ot_pay'], previewRestDayOT: ['sunday_ot_pay'],
        previewRegularHoliday: ['regular_holiday_pay'], previewRegularHolidayOT: ['regular_holiday_ot_pay'],
        previewSpecialHoliday: ['special_holiday_pay'], previewSpecialHolidayOT: ['special_holiday_ot_pay'],
        previewSpecialHolidayRestDay: ['excess_ot_pay'], previewSpecialHolidayRestDayOT: ['excess_sun_special_ot_pay'],
        previewLegalHolidayRestDay: ['excess_legal_hol_ot_pay'], previewLegalHolidayRestDayOT: ['excess_sun_legal_ot_pay'],
        previewFixedAllowance: ['allowance'], previewLoadAllowance: ['load_allow'], previewMealAllowance: ['meal_allow'], previewTranspoAllowance: ['transpo_allow'],
        previewAdjustment: ['salary_adjustment'], previewIncentive: ['incentive_pay'], preview13thMonth: ['thirteenth_month_pay'],

        // ✅ SIL, Commission, Cover Up previews
        previewSil: ['sil_pay'],
        previewCommission: ['commission_pay'],
        previewCoverUp: ['cover_up_pay'],

        // Night differential / premium combinations (8)
        previewLegalHolidayNightDiff: ['leg_hol_nd_pay'],
        previewSpecialHolidayNightDiff: ['sp_hol_nd_pay'],
        previewRestDayNightDiffOvertime: ['rest_day_nd_ot_pay'],
        previewRestDayNightDiff: ['rest_day_nd_pay'],
        previewNightDiffOvertime: ['nd_ot_pay'],
        previewSpecialHolidayRestDayNightDiff: ['sp_hol_rest_day_nd_pay'],
        previewLegalHolidayRestDayNightDiff: ['leg_hol_rest_day_nd_pay'],
        previewSpecialHolidayNightDiffOvertime: ['sp_hol_nd_ot_pay']
    };

    const inputValueMap = {
        payrollDaysWorked: 'days_present', payrollDaysAbsent: 'days_absent',
        payrollRegularHours: 'ot_hrs', payrollNightDiffHours: 'night_diff_ot',
        payrollRestDayHours: 'rest_day_ot_hrs', payrollRestDayOtHours: 'sunday_ot',
        payrollSpecialHolidayHours: 'sp_hol_hrs', payrollSpecialHolidayOtHours: 'sp_hol_ot_hrs',
        payrollSpecialHolidayRestDayHours: 'excess_ot_hrs', payrollSpecialHolidayRestDayOtHours: 'excess_sun_sp_ot_hrs',
        payrollLegalHolidayHours: 'leg_hol_hrs', payrollLegalHolidayOtHours: 'leg_hol_ot_hrs',
        payrollLegalHolidayRestDayHours: 'excess_leg_hol_ot_hrs', payrollLegalHolidayRestDayOtHours: 'excess_sun_leg_ot_hrs',
        payrollFixedAllowance: 'allowance', payrollLoadAllowance: 'load_allow', payrollMealAllowance: 'meal_allow', payrollTranspoAllowance: 'transpo_allow',
        payrollAdjustment: 'salary_adj', payrollIncentive: 'incentive_pay', payrollThirteenthMonth: 'thirteenth_month_pay', payrollLateHours: 'tardy_hrs',

        // ✅ SIL and Commission
        payrollSil: 'sil_pay',
        payrollCommission: 'commission_pay',

        // Night differential / premium combinations (8)
        payrollLegalHolidayNightDiffHours: 'leg_hol_nd_hrs',
        payrollSpecialHolidayNightDiffHours: 'sp_hol_nd_hrs',
        payrollRestDayNightDiffOvertimeHours: 'rest_day_nd_ot_hrs',
        payrollRestDayNightDiffHours: 'rest_day_nd_hrs',
        payrollNightDiffOvertimeHours: 'nd_ot_hrs',
        payrollSpecialHolidayRestDayNightDiffHours: 'sp_hol_rest_day_nd_hrs',
        payrollLegalHolidayRestDayNightDiffHours: 'leg_hol_rest_day_nd_hrs',
        payrollSpecialHolidayNightDiffOvertimeHours: 'sp_hol_nd_ot_hrs'
    };

    function setSwitchState(newState = {}) {
        if (typeof newState.switchSss === 'boolean') switchState.switchSss = newState.switchSss;
        if (typeof newState.switchPagibig === 'boolean') switchState.switchPagibig = newState.switchPagibig;
        if (typeof newState.switchPhilhealth === 'boolean') switchState.switchPhilhealth = newState.switchPhilhealth;
        if (typeof newState.switchTax === 'boolean') switchState.switchTax = newState.switchTax;
        if (typeof newState.switchCoverUp === 'boolean') switchState.switchCoverUp = newState.switchCoverUp;
        userSetSwitchIntent = true;
        applySwitchStateToDOM();
    }

    function getSwitchState() {
        return {
            switchSss: switchState.switchSss,
            switchPagibig: switchState.switchPagibig,
            switchPhilhealth: switchState.switchPhilhealth,
            switchTax: switchState.switchTax,
            switchCoverUp: switchState.switchCoverUp
        };
    }

    function skipBackendSwitchesOnce() { skipBackendSwitchesOnNextCompute = true; }

    function resetForNewEmployee() {
        hasReceivedInitialSwitches = false;
        activeEmployeeKey = null;
        skipBackendSwitchesOnNextCompute = false;
        userSetSwitchIntent = false;
    }

    function collectInputs() {
        const inputs = {};
        panel.querySelectorAll('.payroll-number, .payroll-money').forEach(input => {
            if (!input.id) return;
            if (input.id === 'payrollCoverUp') return;
            const fieldName = fieldMap[input.id];
            if (fieldName) inputs[fieldName] = input.value === '' ? '0' : input.value;
        });
        inputs.deduct_sss = switchState.switchSss;
        inputs.deduct_pagibig = switchState.switchPagibig;
        inputs.deduct_philhealth = switchState.switchPhilhealth;
        inputs.deduct_cover_up = switchState.switchCoverUp;
        if (!switchState.switchSss) { inputs.sss_ee = get('payrollSss')?.value || '0'; inputs.sss_er = get('payrollSssEmployer')?.value || '0'; }
        if (!switchState.switchPagibig) { inputs.pagibig_ee = get('payrollPagibig')?.value || '0'; inputs.pagibig_er = get('payrollPagibigEmployer')?.value || '0'; }
        if (!switchState.switchPhilhealth) { inputs.philhealth_ee = get('payrollPhilhealth')?.value || '0'; inputs.philhealth_er = get('payrollPhilhealthEmployer')?.value || '0'; }
        inputs.deduct_tax = switchState.switchTax;
        if (!switchState.switchTax) inputs.wtax = get('payrollWithholdingTax')?.value || '0';
        const overUnder = get('payrollOverUnderPay');
        if (overUnder) inputs.over_under_pay = overUnder.value || '0';
        inputs.other_deductions = typeof getDeductions === 'function' ? getDeductions() : [];
        return inputs;
    }

    function getNumericValue(source, keys) {
        if (!source || typeof source !== 'object') return 0;
        for (const key of keys) {
            if (Object.prototype.hasOwnProperty.call(source, key) && source[key] !== null && source[key] !== undefined) {
                const value = source[key];
                if (typeof value === 'object') return Number(value.amount ?? value.total ?? value.value ?? 0) || 0;
                return Number(value) || 0;
            }
        }
        return 0;
    }

    function renderEarnings(earnings = {}) {
        Object.entries(previewMap).forEach(([elementId, keys]) => {
            const element = get(elementId);
            if (element) element.textContent = money(getNumericValue(earnings, keys));
        });
    }

    function renderDeductions(deductions = {}, contributions = {}) {
        const mapping = {
            payrollSss: ['sss_ee', 'switchSss'], payrollPagibig: ['pagibig_ee', 'switchPagibig'], payrollPhilhealth: ['philhealth_ee', 'switchPhilhealth'],
            payrollSssEmployer: ['sss_er', 'switchSss'], payrollPagibigEmployer: ['pagibig_er', 'switchPagibig'], payrollPhilhealthEmployer: ['philhealth_er', 'switchPhilhealth']
        };
        Object.entries(mapping).forEach(([inputId, [key, switchKey]]) => {
            const input = get(inputId);
            if (!input) return;
            if (document.activeElement === input && !input.disabled) return;
            if (!switchState[switchKey]) return;
            const source = inputId.includes('Employer') ? contributions : deductions;
            input.value = getNumericValue(source, [key]).toFixed(2);
        });
        const wtaxInput = get('payrollWithholdingTax');
        if (wtaxInput && switchState.switchTax && document.activeElement !== wtaxInput) wtaxInput.value = getNumericValue(deductions, ['wtax']).toFixed(2);
    }

    function renderSummary(summary = {}) {
        const gross = Number(summary.gross_pay) || 0;
        const deductions = Number(summary.total_deductions) || 0;
        const net = Number(summary.net_pay) || 0;
        ['payrollGrossPay', 'payrollSummaryGross'].forEach(id => { const el = get(id); if (el) el.textContent = money(gross); });
        ['payrollTotalDeductions', 'payrollSummaryDeductions'].forEach(id => { const el = get(id); if (el) el.textContent = money(deductions); });
        const netElement = get('payrollNetPay');
        if (netElement) netElement.textContent = money(net);
    }

    function applySwitchStateToDOM() {
        const mapping = [
            { switchId: 'switchSss', empId: 'payrollSss', emprId: 'payrollSssEmployer', stateKey: 'switchSss' },
            { switchId: 'switchPagibig', empId: 'payrollPagibig', emprId: 'payrollPagibigEmployer', stateKey: 'switchPagibig' },
            { switchId: 'switchPhilhealth', empId: 'payrollPhilhealth', emprId: 'payrollPhilhealthEmployer', stateKey: 'switchPhilhealth' },
            { switchId: 'switchTax', empId: 'payrollWithholdingTax', emprId: null, stateKey: 'switchTax' }
        ];
        mapping.forEach(({ switchId, empId, emprId, stateKey }) => {
            const switchEl = get(switchId);
            const empEl = get(empId);
            const emprEl = get(emprId);
            const isChecked = switchState[stateKey];
            if (switchEl) {
                switchEl.checked = isChecked;
                switchEl.disabled = locked;
                switchEl.classList.toggle('cursor-not-allowed', locked);
                switchEl.classList.toggle('cursor-pointer', !locked);
            }
            const readOnlyState = isChecked || locked;
            [empEl, emprEl].forEach(element => {
                if (!element) return;
                element.disabled = readOnlyState;
                element.readOnly = readOnlyState;
                element.classList.remove('bg-gray-100','dark:bg-gray-800','text-gray-400','cursor-not-allowed','bg-white','dark:bg-gray-900','text-gray-900','dark:text-gray-200','cursor-default');
                if (readOnlyState) element.classList.add('bg-gray-100','dark:bg-gray-800','text-gray-400','cursor-not-allowed');
                else element.classList.add('bg-white','dark:bg-gray-900','text-gray-900','dark:text-gray-200','cursor-default');
            });
        });

        // ✅ Cover Up checkbox + read-only input
        const coverUpSwitch = get('switchCoverUp');
        if (coverUpSwitch) {
            coverUpSwitch.checked = switchState.switchCoverUp;
            coverUpSwitch.disabled = locked;
            coverUpSwitch.classList.toggle('cursor-not-allowed', locked);
            coverUpSwitch.classList.toggle('cursor-pointer', !locked);
        }
        const coverUpInput = get('payrollCoverUp');
        if (coverUpInput) {
            coverUpInput.disabled = true;
            coverUpInput.readOnly = true;
        }
    }

    function setLocked(value) {
        const canUpdate = permissionManager.can('employee-payroll.update');
        locked = Boolean(value) || !canUpdate;

        panel.querySelectorAll('.payroll-number, .payroll-money').forEach(input => {
            if (switchControlledInputIds.includes(input.id)) return;
            input.disabled = locked;
            input.readOnly = locked;
            input.classList.toggle('opacity-70', locked);
            input.classList.toggle('cursor-not-allowed', locked);
        });

        applySwitchStateToDOM();
    }

    function isLocked() { return locked; }

    function syncInputValues(inputs = {}, sentInputs = null) {
        Object.entries(inputValueMap).forEach(([inputId, key]) => {
            const input = get(inputId);
            if (!input || inputs[key] === undefined || inputs[key] === null) return;
            if (document.activeElement === input) return;
            if (sentInputs && sentInputs[key] !== undefined) {
                const current = input.value === '' ? '0' : input.value;
                if (String(current) !== String(sentInputs[key])) return;
            }
            input.value = inputs[key] ?? '0';
        });
    }

    function renderResult(result, sentInputs = null) {
        renderEarnings(result.earnings || {});
        renderSummary(result.summary || {});
        applySwitchStateToDOM();
        renderDeductions(result.deductions || {}, result.contributions || {});
        syncInputValues(result.inputs || {}, sentInputs);

        const coverUpInput = get('payrollCoverUp');
        if (coverUpInput && result.earnings && result.earnings.cover_up_pay !== undefined) {
            coverUpInput.value = Number(result.earnings.cover_up_pay || 0).toFixed(2);
        }
    }

    function resetPreviews() {
        panel.querySelectorAll('[id^="preview"]').forEach(el => { el.textContent = money(0); });
        ['payrollGrossPay','payrollSummaryGross','payrollTotalDeductions','payrollSummaryDeductions','payrollNetPay'].forEach(id => {
            const el = get(id);
            if (el) el.textContent = money(0);
        });
        const coverUpInput = get('payrollCoverUp');
        if (coverUpInput) coverUpInput.value = '0';
    }

    function showError(message) {
        const el = get('payrollComputationError');
        if (el) { el.textContent = message; el.classList.remove('hidden'); }
        else console.error(message);
    }

    function clearError() {
        const el = get('payrollComputationError');
        if (el) { el.textContent = ''; el.classList.add('hidden'); }
    }

    function getErrorMessage(responseData) {
        if (responseData?.errors) {
            const messages = Object.values(responseData.errors).flat().filter(Boolean);
            if (messages.length) return messages.join('\n');
        }
        return responseData?.message || 'Unable to compute payroll.';
    }

    function cancelActiveRequest() {
        if (activeController) { activeController.abort(); activeController = null; }
    }

    async function computePayroll() {
        const computeUrl = view.dataset.computeUrl;
        const clientId = view.dataset.clientId;
        const periodId = view.dataset.periodId;
        const employeeId = view.dataset.selectedEmployeeId;
        if (!computeUrl || !clientId || !periodId || !employeeId) { resetPreviews(); return; }

        const employeeKey = `${clientId}-${periodId}-${employeeId}`;
        if (activeEmployeeKey !== employeeKey) { activeEmployeeKey = employeeKey; hasReceivedInitialSwitches = false; }
        cancelActiveRequest();
        activeController = new AbortController();
        const controller = activeController;
        const sequence = ++requestSequence;
        const sentSwitchState = {
            sss: switchState.switchSss,
            pagibig: switchState.switchPagibig,
            philhealth: switchState.switchPhilhealth,
            tax: switchState.switchTax,
            coverUp: switchState.switchCoverUp
        };
        const shouldSkipBackendSwitches = skipBackendSwitchesOnNextCompute;
        skipBackendSwitchesOnNextCompute = false;

        const payload = { client_id: clientId, period_id: periodId, emp_id: employeeId, inputs: collectInputs() };
        clearError();
        const loadingElement = get('payrollComputationLoading');
        loadingElement?.classList.remove('hidden');

        try {
            const response = await fetch(computeUrl, {
                method: 'POST',
                headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '' },
                credentials: 'same-origin', signal: controller.signal,
                body: JSON.stringify(payload)
            });

            let responseData;
            try { responseData = await response.json(); } catch { throw new Error('Invalid response received.'); }
            if (!response.ok || responseData.success === false) throw new Error(getErrorMessage(responseData));
            if (sequence !== requestSequence) return;
            if (view.dataset.selectedEmployeeId !== String(employeeId) || view.dataset.periodId !== String(periodId) || view.dataset.clientId !== String(clientId)) return;

            const result = responseData.data;
            if (!result || !result.summary) throw new Error('Invalid payroll computation response.');

            if (!hasReceivedInitialSwitches && result.switches && !shouldSkipBackendSwitches && !userSetSwitchIntent) {
                if (typeof result.switches.deduct_sss === 'boolean') switchState.switchSss = result.switches.deduct_sss;
                if (typeof result.switches.deduct_pagibig === 'boolean') switchState.switchPagibig = result.switches.deduct_pagibig;
                if (typeof result.switches.deduct_philhealth === 'boolean') switchState.switchPhilhealth = result.switches.deduct_philhealth;
                if (typeof result.switches.deduct_tax === 'boolean') switchState.switchTax = result.switches.deduct_tax;
                if (typeof result.switches.deduct_cover_up === 'boolean') switchState.switchCoverUp = result.switches.deduct_cover_up;
                hasReceivedInitialSwitches = true;
            } else if (shouldSkipBackendSwitches || userSetSwitchIntent) {
                hasReceivedInitialSwitches = true;
            }

            const switchChangedSinceSend =
                sentSwitchState.sss !== switchState.switchSss ||
                sentSwitchState.pagibig !== switchState.switchPagibig ||
                sentSwitchState.philhealth !== switchState.switchPhilhealth ||
                sentSwitchState.tax !== switchState.switchTax ||
                sentSwitchState.coverUp !== switchState.switchCoverUp;

            if (shouldSkipBackendSwitches || switchChangedSinceSend) {
                renderEarnings(result.earnings || {});
                renderSummary(result.summary || {});
                applySwitchStateToDOM();
                renderDeductions(result.deductions || {}, result.contributions || {});
                syncInputValues(result.inputs || {}, payload.inputs);
            } else {
                renderResult(result, payload.inputs);
            }

            const coverUpInput = get('payrollCoverUp');
            if (coverUpInput && result.earnings && result.earnings.cover_up_pay !== undefined) {
                coverUpInput.value = Number(result.earnings.cover_up_pay || 0).toFixed(2);
            }

            if (typeof persistState === 'function') persistState();
            view.dispatchEvent(new CustomEvent('payroll:computed', { bubbles: true, detail: result }));
        } catch (error) {
            if (error.name === 'AbortError') return;
            if (sequence !== requestSequence) return;
            showError(error.message || 'Payroll computation failed.');
        } finally {
            if (sequence === requestSequence) {
                loadingElement?.classList.add('hidden');
                if (activeController === controller) activeController = null;
            }
        }
    }

    async function savePayroll() {
        if (!permissionManager.can('employee-payroll.update')) {
            Swal.fire({
                icon: 'error',
                title: 'Access Denied',
                text: 'You do not have permission to save payroll.',
                toast: true,
                position: 'top-end',
                showConfirmButton: false,
                timer: 3000,
                ...swalTheme()
            });
            return;
        }

        if (locked) {
            Swal.fire({ icon: 'info', title: 'Cutoff is Done', text: 'This cutoff is already marked as done. Editing is disabled.', toast: true, position: 'top-end', showConfirmButton: false, timer: 2500, ...swalTheme() });
            return;
        }

        const saveUrl = view.dataset.saveUrl;
        const clientId = view.dataset.clientId;
        const periodId = view.dataset.periodId;
        const employeeId = view.dataset.selectedEmployeeId;
        if (!saveUrl || !clientId || !periodId || !employeeId) {
            Swal.fire({ icon: 'error', title: 'Cannot Save', text: 'Please select an employee first.', toast: true, position: 'top-end', showConfirmButton: false, timer: 2000, ...swalTheme() });
            return;
        }

        clearError();
        const loadingElement = get('payrollComputationLoading');
        loadingElement?.classList.remove('hidden');

        try {
            const payload = { client_id: clientId, period_id: periodId, emp_id: employeeId, inputs: collectInputs() };
            const response = await fetch(saveUrl, {
                method: 'POST',
                headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '' },
                credentials: 'same-origin',
                body: JSON.stringify(payload)
            });

            let responseData;
            try { responseData = await response.json(); } catch { throw new Error('Invalid response received.'); }
            if (!response.ok || responseData.success === false) throw new Error(getErrorMessage(responseData));

            Swal.fire({
                toast: true, position: 'top-end', icon: 'success', title: 'Payroll Successfully Saved',
                showConfirmButton: false, timer: 2000, timerProgressBar: true,
                ...swalTheme(),
                didOpen: (toast) => {
                    toast.addEventListener('mouseenter', Swal.stopTimer);
                    toast.addEventListener('mouseleave', Swal.resumeTimer);
                }
            });

            view.dispatchEvent(new CustomEvent('payroll:saved', { bubbles: true, detail: responseData.data }));
            view.dispatchEvent(new CustomEvent('payroll:refresh-employees', { bubbles: true }));
            if (typeof persistState === 'function') persistState();
        } catch (error) {
            if (error.name === 'AbortError') return;
            showError(error.message || 'Payroll save failed.');
            Swal.fire({
                toast: true, position: 'top-end', icon: 'error', title: 'Save Failed',
                text: error.message || 'Unable to save payroll.',
                showConfirmButton: false, timer: 3000, timerProgressBar: true,
                ...swalTheme()
            });
        } finally {
            loadingElement?.classList.add('hidden');
        }
    }

    function scheduleComputation(delay = 400) {
        if (!permissionManager.can('employee-payroll.update')) {
            return;
        }

        clearTimeout(debounceTimer);
        requestSequence++;
        cancelActiveRequest();
        debounceTimer = setTimeout(() => {
            if (typeof persistState === 'function') persistState();
            computePayroll();
        }, delay);
    }

    function cancelComputation() {
        clearTimeout(debounceTimer);
        requestSequence++;
        skipBackendSwitchesOnNextCompute = false;
        cancelActiveRequest();
        get('payrollComputationLoading')?.classList.add('hidden');
    }

    ['switchSss', 'switchPagibig', 'switchPhilhealth', 'switchTax', 'switchCoverUp'].forEach(id => {
        const element = get(id);
        if (!element) return;
        element.addEventListener('change', event => {
            if (locked) { applySwitchStateToDOM(); return; }
            switchState[id] = event.target.checked;
            if (id === 'switchTax' && !event.target.checked) {
                const wtax = get('payrollWithholdingTax');
                if (wtax) wtax.value = '0';
            }
            hasReceivedInitialSwitches = true;
            userSetSwitchIntent = true;
            applySwitchStateToDOM();
            if (typeof persistState === 'function') persistState();
            scheduleComputation(50);
        });
    });

    const contributionInputMapping = [
        { inputId: 'payrollSss', stateKey: 'switchSss' },
        { inputId: 'payrollSssEmployer', stateKey: 'switchSss' },
        { inputId: 'payrollPagibig', stateKey: 'switchPagibig' },
        { inputId: 'payrollPagibigEmployer', stateKey: 'switchPagibig' },
        { inputId: 'payrollPhilhealth', stateKey: 'switchPhilhealth' },
        { inputId: 'payrollPhilhealthEmployer', stateKey: 'switchPhilhealth' }
    ];

    contributionInputMapping.forEach(({ inputId, stateKey }) => {
        const element = get(inputId);
        if (!element) return;
        element.addEventListener('input', () => {
            if (locked) return;
            if (!switchState[stateKey]) {
                if (typeof persistState === 'function') persistState();
                scheduleComputation(400);
            }
        });
    });

    panel.querySelectorAll('.payroll-number, .payroll-money').forEach(input => {
        const contributionInputs = ['payrollSss','payrollSssEmployer','payrollPagibig','payrollPagibigEmployer','payrollPhilhealth','payrollPhilhealthEmployer','payrollCoverUp'];
        if (contributionInputs.includes(input.id)) return;
        input.addEventListener('input', () => {
            if (locked) return;
            if (typeof persistState === 'function') persistState();
            scheduleComputation(400);
        });
    });

    applySwitchStateToDOM();

    return {
        computePayroll, savePayroll, scheduleComputation, cancelComputation,
        resetPreviews, setSwitchState, getSwitchState, skipBackendSwitchesOnce,
        resetForNewEmployee, setLocked, isLocked
    };
}