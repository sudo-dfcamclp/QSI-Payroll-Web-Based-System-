// input-handlers.js
export function createInputHandlers({ panel, view, get, formHelpers, reportHandlers, ctx }) {
    function attachInputHandlers() {
        panel.addEventListener('input', event => {
            const target = event.target;
            if (target.matches('input[type="number"]')) {
                formHelpers.enforceMaxOnInput(target);
                formHelpers.syncPayrollGroups(panel);
            }
            if (target.matches('input[id], select[id], textarea[id]')) {
                formHelpers.persistState();
            }
        });

        panel.addEventListener('change', event => {
            const target = event.target;
            if (target.matches('input[type="number"]')) {
                formHelpers.clampInputValue(target);
                formHelpers.syncPayrollGroups(panel);
            }
            if (target.matches('input, select, textarea')) {
                formHelpers.persistState();
            }
        });

        panel.addEventListener('keydown', event => {
            if (event.key !== 'Enter' || event.isComposing) return;
            const target = event.target;
            if (!target.matches('input[type="number"]')) return;

            const fields = [...panel.querySelectorAll('input[type="number"]')]
                .filter(el => !el.disabled && !el.readOnly && el.offsetParent !== null);

            const index = fields.indexOf(target);
            if (index === -1) return;

            event.preventDefault();
            formHelpers.clampInputValue(target);

            const next = fields[index + (event.shiftKey ? -1 : 1)];
            if (next) {
                next.focus();
                next.select();
                return;
            }

            if (!event.shiftKey) {
                const saveBtn = get('payrollSaveButton');
                if (saveBtn && !saveBtn.disabled) {
                    saveBtn.focus();
                }
            }
        });

        panel.addEventListener('blur', event => {
            if (event.target.matches('input[type="number"]')) {
                formHelpers.clampInputValue(event.target);
            }
        }, true);

        get('payrollRefreshButton')?.addEventListener('click', () => {
            window.location.reload();
        });
    }

    function attachExpandCollapseHandlers() {
        get('payrollExpandAllGroups')?.addEventListener('click', () => {
            panel.querySelectorAll('[data-payroll-group]').forEach(group => { group.open = true; });
        });

        get('payrollCollapseAllGroups')?.addEventListener('click', () => {
            panel.querySelectorAll('[data-payroll-group]').forEach(group => { group.open = false; });
        });
    }

    function attachReportHandlers() {
        get('payrollGenerateReportButton')?.addEventListener('click', reportHandlers.handleGenerateReport);
        get('payrollGeneratePayslipButton')?.addEventListener('click', reportHandlers.handleGeneratePayslip);
    }

    function attachSearchHandlers() {
        get('payrollEmployeeSearch')?.addEventListener('input', event => {
            const list = get('payrollPendingEmployees');
            if (!list) return;
            const query = event.target.value.trim().toLowerCase();
            list.querySelectorAll('[data-employee-name]').forEach(item => {
                const employeeName = (item.dataset.employeeName || '').toLowerCase();
                item.classList.toggle('hidden', !employeeName.includes(query));
            });
        });

        get('payrollDoneSearch')?.addEventListener('input', event => {
            const list = get('payrollDoneEmployees');
            if (!list) return;
            const query = event.target.value.trim().toLowerCase();
            list.querySelectorAll('[data-employee-name]').forEach(item => {
                const employeeName = (item.dataset.employeeName || '').toLowerCase();
                item.classList.toggle('hidden', !employeeName.includes(query));
            });
        });
    }

    return {
        attachInputHandlers,
        attachExpandCollapseHandlers,
        attachReportHandlers,
        attachSearchHandlers,
    };
}