// Employee Batch Export: review table and review pagination.

import {
    allColumns, escapeHtml, formatColumnName, formatValue,
    getColumnValue, getEmployeeName
} from './export-render.js';

export function createExportReview({ get, state }) {
    function renderReviewTable() {
        const head = get('employeeReviewTableHead');
        const body = get('employeeReviewTableBody');
        if (!head || !body) return;

        head.innerHTML = `
            <tr>
                <th class="sticky left-0 z-30 px-3 py-3 bg-gray-100 dark:bg-gray-800 text-gray-900 dark:text-gray-100 border-b border-r border-gray-200 dark:border-gray-700 whitespace-nowrap">
                    Employee
                </th>
                ${allColumns.map(column => `
                    <th class="px-3 py-3 border-b border-r border-gray-200 dark:border-gray-700 whitespace-nowrap align-top">
                        <label class="flex items-center gap-2 cursor-pointer">
                            <input type="checkbox" class="employee-review-column-checkbox w-3.5 h-3.5 rounded"
                                data-column="${escapeHtml(column)}" ${state.selectedColumns.has(column) ? 'checked' : ''}>
                            <span class="font-semibold text-gray-700 dark:text-gray-200">${escapeHtml(formatColumnName(column))}</span>
                        </label>
                    </th>
                `).join('')}
                <th class="px-3 py-3 border-b border-gray-200 dark:border-gray-700 whitespace-nowrap">Action</th>
            </tr>
        `;

        if (!state.reviewEmployees.length) {
            body.innerHTML = `<tr><td colspan="${allColumns.length + 2}" class="px-4 py-10 text-center text-gray-500">
                No selected employees found.</td></tr>`;
            return;
        }

        body.innerHTML = state.reviewEmployees.map(employee => {
            const employeeId = String(employee.emp_id);
            return `
                <tr class="hover:bg-gray-50 dark:hover:bg-gray-800/60">
                    <td class="sticky left-0 z-10 px-3 py-3 bg-white dark:bg-gray-700 border-r border-gray-200 dark:border-gray-700 whitespace-nowrap">
                        <div class="font-semibold text-gray-800 dark:text-gray-100">${escapeHtml(getEmployeeName(employee))}</div>
                        <div class="text-[10px] text-gray-500">ID: ${escapeHtml(employeeId)}</div>
                    </td>
                    ${allColumns.map(column => {
                        const value = formatValue(getColumnValue(employee, column));
                        return `<td class="px-3 py-3 border-r border-gray-100 dark:border-gray-700 text-gray-600 dark:text-gray-300 max-w-[280px]">
                            <div class="truncate" title="${escapeHtml(value)}">${escapeHtml(value)}</div>
                        </td>`;
                    }).join('')}
                    <td class="px-3 py-3 text-center">
                        <button type="button" class="employee-review-remove text-red-600 hover:text-red-700 font-medium whitespace-nowrap cursor-pointer"
                            data-employee-id="${escapeHtml(employeeId)}">Remove</button>
                    </td>
                </tr>
            `;
        }).join('');
    }

    function updateReviewPagination() {
        const pageInfo = get('employeeReviewPageInfo');
        const previous = get('employeeReviewPrevious');
        const next = get('employeeReviewNext');
        const total = get('employeeReviewTotal');

        if (pageInfo) {
            pageInfo.textContent = `Page ${state.reviewPage} of ${state.reviewLastPage} · ${state.reviewTotal.toLocaleString()} Employees`;
        }
        if (previous) previous.disabled = state.reviewPage <= 1;
        if (next) next.disabled = state.reviewPage >= state.reviewLastPage;
        if (total) total.textContent = state.selectedEmployees.size.toLocaleString();
    }

    return { renderReviewTable, updateReviewPagination };
}
