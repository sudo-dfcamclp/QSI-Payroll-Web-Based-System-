// Employee Batch Export: event wiring for Step 1 and Step 2.

export function createExportEvents({ get, state, actions, ui }) {
    function mountStep1Events() {
        const clientFilter = get('employeeExportClientFilter');
        const searchInput = get('employeeExportSearch');
        const employeeList = get('employeeExportEmployeeList');
        const selectAll = get('employeeExportSelectAll');
        const previousButton = get('employeeExportPrevious');
        const nextButton = get('employeeExportNext');
        const continueButton = get('employeeExportContinue');

        if (!clientFilter || !searchInput || !employeeList || !selectAll ||
            !previousButton || !nextButton || !continueButton) {
            console.error('[Employee Export] Required elements not found.');
            return;
        }

        clientFilter.addEventListener('change', event => {
            state.selectedClient = event.target.value;
            state.currentPage = 1;
            actions.loadEmployees();
        });

        searchInput.value = state.searchTerm;
        searchInput.addEventListener('input', event => {
            state.searchTerm = event.target.value.trim();
            state.currentPage = 1;
            clearTimeout(state.searchTimer);
            state.searchTimer = setTimeout(() => actions.loadEmployees(), 350);
        });

        selectAll.addEventListener('change', event => {
            state.employees.forEach(employee => {
                const id = String(employee.emp_id);
                if (event.target.checked) state.selectedEmployees.add(id);
                else state.selectedEmployees.delete(id);
            });
            ui.displayEmployees();
            ui.updateSelectionUI();
        });

        employeeList.addEventListener('change', event => {
            if (!event.target.matches('.employee-export-checkbox')) return;
            const employeeId = event.target.dataset.employeeId;
            if (event.target.checked) state.selectedEmployees.add(employeeId);
            else state.selectedEmployees.delete(employeeId);
            ui.displayEmployees();
            ui.updateSelectionUI();
        });

        previousButton.addEventListener('click', () => {
            if (state.currentPage <= 1) return;
            state.currentPage--;
            actions.loadEmployees();
        });

        nextButton.addEventListener('click', () => {
            if (state.currentPage >= state.lastPage) return;
            state.currentPage++;
            actions.loadEmployees();
        });

        continueButton.addEventListener('click', actions.showReviewStep);
    }

    function mountReviewEvents() {
        const root = get('employeeExportRoot');
        if (!root) return;

        get('employeeReviewBack')?.addEventListener('click', actions.showSelectionStep);
        get('employeeReviewPrevious')?.addEventListener('click', () => {
            if (state.reviewPage <= 1) return;
            state.reviewPage--;
            actions.loadReviewEmployees();
        });
        get('employeeReviewNext')?.addEventListener('click', () => {
            if (state.reviewPage >= state.reviewLastPage) return;
            state.reviewPage++;
            actions.loadReviewEmployees();
        });

        get('employeeReviewSelectAllColumns')?.addEventListener('click', () => {
            state.allColumns.forEach(column => state.selectedColumns.add(column));
            ui.renderReviewTable();
        });

        get('employeeReviewClearColumns')?.addEventListener('click', () => {
            state.selectedColumns.clear();
            ui.renderReviewTable();
        });

        // Assign delegated handlers instead of addEventListener on every visit.
        // This prevents duplicate handlers after Back -> Review cycles.
        root.onchange = event => {
            if (!event.target.matches('.employee-review-column-checkbox')) return;
            const column = event.target.dataset.column;
            if (event.target.checked) state.selectedColumns.add(column);
            else state.selectedColumns.delete(column);
        };

        root.onclick = event => {
            const removeButton = event.target.closest('.employee-review-remove');
            if (!removeButton) return;

            const employeeId = String(removeButton.dataset.employeeId);
            state.selectedEmployees.delete(employeeId);

            if (state.selectedEmployees.size === 0) {
                actions.showSelectionStep();
                return;
            }

            if (state.reviewEmployees.length === 1 && state.reviewPage > 1) {
                state.reviewPage--;
            }
            actions.loadReviewEmployees();
        };

        get('employeeReviewContinue')?.addEventListener('click', actions.exportExcel);
    }

    return { mountStep1Events, mountReviewEvents };
}
