/**
 * payrollretrieval.js
 *
 * Retrieves a saved employee_payroll record for the selected
 * client, cutoff, and employee.
 *
 * This module DOES NOT run payroll computation.
 */

export function createPayrollRetrieval({
    panel,
    view,
    get,
    persistState = () => {},
    onSwitchStateChange = null
}) {
    let requestVersion = 0;

    const money = value => {
        return new Intl.NumberFormat('en-PH', {
            style: 'currency',
            currency: 'PHP',
            minimumFractionDigits: 2
        }).format(Number(value) || 0);
    };

    function isChecked(value) {
        return (
            value === true ||
            value === 1 ||
            value === '1' ||
            value === 'true'
        );
    }

    function showMessage(message, isError = false) {
        const element = get('payrollComputationError');
        if (!element) return;
        element.textContent = message;
        element.classList.remove('hidden');
        element.classList.toggle('text-red-600', isError);
        element.classList.toggle('dark:text-red-400', isError);
        element.classList.toggle('text-gray-500', !isError);
        element.classList.toggle('dark:text-gray-400', !isError);
    }

    function hideMessage() {
        const element = get('payrollComputationError');
        if (!element) return;
        element.textContent = '';
        element.classList.add('hidden');
    }

    function setInputValue(element, value) {
        if (!element || !('value' in element)) return;
        if (element.type === 'checkbox') {
            element.checked = isChecked(value);
            return;
        }
        element.value = value ?? '';
    }

    const fieldAliases = {
        days_present: 'payrollDaysWorked',
        days_worked: 'payrollDaysWorked',
        days_absent: 'payrollDaysAbsent',
        tardy_hrs: 'payrollLateHours',
        tardiness_hours: 'payrollLateHours',
        ot_hrs: 'payrollRegularHours',
        regular_ot_hrs: 'payrollRegularHours',
        regular_ot_hours: 'payrollRegularHours',
        night_diff_ot: 'payrollNightDiffHours',          // DB column
        night_diff_hrs: 'payrollNightDiffHours',
        night_diff_hours: 'payrollNightDiffHours',
        // Rest Day = rest_day_ot_hrs sa DB; Rest Day OT = sunday_ot sa DB
        rest_day_ot_hrs: 'payrollRestDayHours',
        sunday_ot: ['payrollRestDayOtHours', 'payrollSundayOtHours'],
        sp_hol_days: 'payrollSpecialHolidayHours',
        special_holiday_days: 'payrollSpecialHolidayHours',
        sp_hol_ot_hrs: 'payrollSpecialHolidayOtHours',
        special_holiday_ot_hrs: 'payrollSpecialHolidayOtHours',
        excess_ot_hrs: 'payrollSpecialHolidayRestDayHours', // SH + Rest Day
        excess_sun_sp_hrs: 'payrollSpecialHolidayRestDayOtHours',
        leg_hol_days: 'payrollLegalHolidayHours',
        regular_holiday_days: 'payrollLegalHolidayHours',
        leg_hol_ot_hrs: 'payrollLegalHolidayOtHours',
        regular_holiday_ot_hrs: 'payrollLegalHolidayOtHours',
        excess_leg_hol_ot_hrs: 'payrollLegalHolidayRestDayHours',
        excess_sun_leg_ot_hrs: 'payrollLegalHolidayRestDayOtHours',

        // Night differential / premium combinations (hours)
        leg_hol_nd_hrs: 'payrollLegalHolidayNightDiffHours',                   // LH ND
        sp_hol_nd_hrs: 'payrollSpecialHolidayNightDiffHours',                  // SH ND
        rest_day_nd_ot_hrs: 'payrollRestDayNightDiffOvertimeHours',            // WDO ND OT
        rest_day_nd_hrs: 'payrollRestDayNightDiffHours',                       // WDO ND
        nd_ot_hrs: 'payrollNightDiffOvertimeHours',                            // ND OT
        sp_hol_rest_day_nd_hrs: 'payrollSpecialHolidayRestDayNightDiffHours',  // SH WDO ND
        leg_hol_rest_day_nd_hrs: 'payrollLegalHolidayRestDayNightDiffHours',   // LH WDO ND
        sp_hol_nd_ot_hrs: 'payrollSpecialHolidayNightDiffOvertimeHours',       // SH NDOT

        ot_no_prem_hrs: 'payrollOvertimeWithoutPremiumHours',
        vl_days: 'payrollVacationLeaveDays',
        vacation_leave_days: 'payrollVacationLeaveDays',
        sl_days: 'payrollSickLeaveDays',
        sick_leave_days: 'payrollSickLeaveDays',
        allowance: 'payrollFixedAllowance',
        load_allow: 'payrollLoadAllowance',
        meal_allow: 'payrollMealAllowance',
        transpo_allow: 'payrollTranspoAllowance',
        sil_pay: ['payrollSil', 'payrollSilPay', 'payrollSIL'],
        commission_pay: ['payrollCommission', 'payrollCommissionPay'],
        absent_ded: 'payrollDaysAbsentDeduction',
        salary_adj: 'payrollAdjustment',
        salary_adjustment: 'payrollAdjustment',
        incentive_pay: 'payrollIncentive',
        ecola_pay: 'payrollEcola',
        m13_pay: 'payrollThirteenthMonth',
        thirteenth_month_pay: 'payrollThirteenthMonth',
        tardy_ded: 'payrollLateHoursDeduction',
        absent_deduction: 'payrollDaysAbsentDeduction',
        sss_ee: 'payrollSss',
        sss_er: 'payrollSssEmployer',
        pagibig_ee: 'payrollPagibig',
        pagibig_er: 'payrollPagibigEmployer',
        philhealth_ee: 'payrollPhilhealth',
        philhealth_er: 'payrollPhilhealthEmployer',
        wtax: 'payrollWithholdingTax'
    };

    function findFieldElements(fieldName) {
        const elements = new Set();
        const directId = get(fieldName);
        if (directId) elements.add(directId);
        // Puwedeng isang ID o listahan ng posibleng ID
        [fieldAliases[fieldName] ?? []].flat().forEach(id => {
            const aliasElement = get(id);
            if (aliasElement) elements.add(aliasElement);
        });
        panel.querySelectorAll(
            '[data-payroll-field], input[name], select[name], textarea[name]'
        ).forEach(element => {
            if (
                element.dataset.payrollField === fieldName ||
                element.name === fieldName
            ) {
                elements.add(element);
            }
        });
        return [...elements];
    }

    function populateFormFields(record) {
        Object.entries(record).forEach(([fieldName, value]) => {
            if (value !== null && typeof value === 'object') return;
            const elements = findFieldElements(fieldName);
            elements.forEach(element => {
                setInputValue(element, value);
            });
        });
    }

    function populateContributionSwitches(record) {
        const switches = {
            deduct_sss: 'switchSss',
            deduct_pagibig: 'switchPagibig',
            deduct_philhealth: 'switchPhilhealth',
            deduct_tax: 'switchTax'
        };

        const resolved = {
            switchSss: true,
            switchPagibig: true,
            switchPhilhealth: true,
            switchTax: true
        };

        Object.entries(switches).forEach(([field, id]) => {
            const element = get(id);
            if (!element) return;
            if (record[field] === undefined) return;
            element.checked = isChecked(record[field]);
            resolved[id] = element.checked;
        });

        if (onSwitchStateChange) {
            onSwitchStateChange(resolved);
        }
    }

    const previewMap = {
        basic_pay: 'previewDaysWorked',
        ot_pay: 'previewRegularOT',
        regular_ot_pay: 'previewRegularOT',
        night_diff_pay: 'previewNightDiff',
        rest_day_ot_pay: 'previewRestDay',
        sunday_ot_pay: ['previewRestDayOT', 'previewSundayOT'],
        sp_hol_pay: 'previewSpecialHoliday',
        special_holiday_pay: 'previewSpecialHoliday',
        sp_hol_ot_pay: 'previewSpecialHolidayOT',
        special_holiday_ot_pay: 'previewSpecialHolidayOT',
        excess_ot_pay: 'previewSpecialHolidayRestDay',
        excess_sun_sp_pay: 'previewSpecialHolidayRestDayOT',
        excess_sun_special_ot_pay: 'previewSpecialHolidayRestDayOT',
        leg_hol_pay: 'previewLegalHoliday',
        regular_holiday_pay: 'previewLegalHoliday',
        leg_hol_ot_pay: 'previewLegalHolidayOT',
        regular_holiday_ot_pay: 'previewLegalHolidayOT',
        excess_leg_hol_ot_pay: 'previewLegalHolidayRestDay',
        excess_sun_leg_ot_pay: 'previewLegalHolidayRestDayOT',
        excess_sun_legal_ot_pay: 'previewLegalHolidayRestDayOT',

        // Night differential / premium combinations (pay)
        leg_hol_nd_pay: 'previewLegalHolidayNightDiff',
        sp_hol_nd_pay: 'previewSpecialHolidayNightDiff',
        rest_day_nd_ot_pay: 'previewRestDayNightDiffOvertime',
        rest_day_nd_pay: 'previewRestDayNightDiff',
        nd_ot_pay: 'previewNightDiffOvertime',
        sp_hol_rest_day_nd_pay: 'previewSpecialHolidayRestDayNightDiff',
        leg_hol_rest_day_nd_pay: 'previewLegalHolidayRestDayNightDiff',
        sp_hol_nd_ot_pay: 'previewSpecialHolidayNightDiffOvertime',

        sl_pay: 'previewSickLeave',
        sick_leave_pay: 'previewSickLeave',
        vl_pay: 'previewVacationLeave',
        vacation_leave_pay: 'previewVacationLeave',
        allowance: 'previewFixedAllowance',
        load_allow: 'previewLoadAllowance',
        meal_allow: 'previewMealAllowance',
        transpo_allow: 'previewTranspoAllowance',
        sil_pay: ['previewSil', 'previewSilPay', 'previewSIL'],
        commission_pay: ['previewCommission', 'previewCommissionPay'],
        salary_adj: 'previewAdjustment',
        salary_adjustment: 'previewAdjustment',
        incentive_pay: 'previewIncentive',
        ecola_pay: 'previewEcola',
        m13_pay: 'preview13thMonth',
        thirteenth_month_pay: 'preview13thMonth',
        absent_ded: 'previewDaysAbsent',
        tardy_ded: 'previewLateHours',
        sss_ee: 'previewSSS',
        pagibig_ee: 'previewPagibig',
        philhealth_ee: 'previewPhilhealth',
        wtax: 'previewWithholdingTax'
    };

    function renderPreviews(record) {
        const renderedElements = new Set();

        Object.entries(previewMap).forEach(([fieldName, elementIds]) => {
            if (record[fieldName] === undefined) return;

            [elementIds].flat().forEach(id => {
                const element = get(id);
                if (!element || renderedElements.has(element)) return;
                element.textContent = money(record[fieldName]);
                renderedElements.add(element);
            });
        });

        panel.querySelectorAll('[data-preview-key]').forEach(element => {
            const fieldName = element.dataset.previewKey;
            if (
                !fieldName ||
                record[fieldName] === undefined ||
                renderedElements.has(element)
            ) return;
            element.textContent = money(record[fieldName]);
            renderedElements.add(element);
        });

        if (record.gross_pay !== undefined) {
            const grossPay = money(record.gross_pay);
            ['payrollGrossPay', 'payrollSummaryGross'].forEach(id => {
                const element = get(id);
                if (element) element.textContent = grossPay;
            });
        }

        if (record.total_ded !== undefined) {
            const totalDeductions = money(record.total_ded);
            ['payrollTotalDeductions', 'payrollSummaryDeductions'].forEach(id => {
                const element = get(id);
                if (element) element.textContent = totalDeductions;
            });
        }

        if (record.net_pay !== undefined) {
            const netPay = get('payrollNetPay');
            if (netPay) netPay.textContent = money(record.net_pay);
        }
    }

    function getSavedDeductions(result, record) {
        return (
            result.other_deductions ||
            result.deductions_list ||
            result.data?.other_deductions ||
            record.other_deductions ||
            record.deductions ||
            []
        );
    }

    function resolvePayrollRecord(result) {
        return (
            result.payroll ||
            result.data?.payroll ||
            result.data ||
            result.record ||
            null
        );
    }

    async function load({ clientId, periodId, empId }) {
        const currentRequest = ++requestVersion;

        if (!clientId || !periodId || !empId) {
            showMessage('Missing client, cutoff, or employee information.', true);
            return null;
        }

        const retrievalUrl = view.dataset.payrollRetrievalUrl;

        if (!retrievalUrl) {
            showMessage('Payroll retrieval API URL is missing. Please configure data-payroll-retrieval-url.', true);
            return null;
        }

        showMessage('Loading saved payroll record...');

        try {
            const url = new URL(retrievalUrl, window.location.origin);
            url.searchParams.set('client_id', clientId);
            url.searchParams.set('period_id', periodId);
            url.searchParams.set('emp_id', empId);

            const response = await fetch(url.toString(), {
                method: 'GET',
                headers: { Accept: 'application/json' },
                credentials: 'same-origin'
            });

            const result = await response.json();

            if (!response.ok) {
                throw new Error(
                    result.message ||
                    `Unable to retrieve payroll. HTTP ${response.status}`
                );
            }

            if (currentRequest !== requestVersion) return null;

            if (
                view.dataset.clientId !== String(clientId) ||
                view.dataset.periodId !== String(periodId) ||
                view.dataset.selectedEmployeeId !== String(empId)
            ) return null;

            if (result.success === false) {
                throw new Error(result.message || 'Saved payroll record not found.');
            }

            const record = resolvePayrollRecord(result);

            if (!record || typeof record !== 'object' || Array.isArray(record)) {
                throw new Error('Invalid saved payroll response from the server.');
            }

            populateFormFields(record);
            populateContributionSwitches(record);
            renderPreviews(record);

            const otherDeductions = getSavedDeductions(result, record);

            view.dataset.selectedPayrollStatus = 'done';
            view.dataset.savedPayrollId = record.payroll_id ?? record.id ?? '';

            persistState();
            hideMessage();

            view.dispatchEvent(
                new CustomEvent('payroll:saved-record-loaded', {
                    detail: {
                        payroll: record,
                        otherDeductions,
                        clientId,
                        periodId,
                        empId
                    }
                })
            );

            return record;

        } catch (error) {
            if (currentRequest !== requestVersion) return null;
            console.error('Saved payroll retrieval error:', error);
            showMessage(
                error.message || 'Unable to retrieve saved payroll record.',
                true
            );
            return null;
        }
    }

    function cancel() {
        requestVersion++;
        hideMessage();
    }

    return {
        load,
        cancel
    };
}