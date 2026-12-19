// action-buttons.js
export function createActionButtons({ view, get }) {
    function setButtonEnabled(button, enabled, disabledTitle = '') {
        if (!button) return;

        button.disabled = !enabled;
        button.classList.toggle('opacity-50', !enabled);
        button.classList.toggle('cursor-not-allowed', !enabled);
        button.classList.toggle('cursor-pointer', enabled);

        if (enabled) {
            button.removeAttribute('title');
        } else if (disabledTitle) {
            button.title = disabledTitle;
        }
    }

    /**
     * Rules:
     *  - Save Payroll         → may napiling employee, loaded na ang listahan, at hindi closed ang cutoff.
     *  - Generate Report/Slip → kailangan ng kahit isang employee sa Done.
     */
    function refreshActionButtons() {
        const employeesReady = view.dataset.employeesLoaded === 'true';
        const hasEmployee = Boolean(view.dataset.selectedEmployeeId);
        const isClosed = view.dataset.cutoffClosed === 'true';
        const doneTotal = Number(view.dataset.doneCount || 0);

        // Save Payroll
        let saveTitle = '';
        if (!employeesReady) saveTitle = 'Loading employees...';
        else if (!hasEmployee) saveTitle = 'Select an employee first.';
        else if (isClosed) saveTitle = 'This cutoff is already done. Editing is disabled.';

        setButtonEnabled(
            get('payrollSaveButton'),
            employeesReady && hasEmployee && !isClosed,
            saveTitle
        );

        // Generate Payroll Report / Generate Payslip
        const hasDonePayroll = employeesReady && doneTotal > 0;
        const generateTitle = employeesReady
            ? 'No Done Payroll yet. Save at least one employee payroll first.'
            : 'Loading employees...';

        setButtonEnabled(get('payrollGenerateReportButton'), hasDonePayroll, generateTitle);
        setButtonEnabled(get('payrollGeneratePayslipButton'), hasDonePayroll, generateTitle);
    }

    return { refreshActionButtons, setButtonEnabled };
}