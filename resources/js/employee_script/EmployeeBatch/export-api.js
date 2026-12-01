
// Employee Batch Export: server communication.

import { API } from './config.js';
import { escapeHtml } from './export-render.js';

export function createExportApi({ get, state, ui }) {

    function getCsrfToken() {
        return document
            .querySelector('meta[name="csrf-token"]')
            ?.getAttribute('content') || '';
    }

    function getReviewColspan() {
        return (state.allColumns?.length || 0) + 2;
    }

    function showEmployeeLoading(message = 'Loading employees...') {
        const container = get('employeeExportEmployeeList');
        if (!container) return;

        container.innerHTML = `
            <div class="py-10 text-center text-sm text-gray-500 dark:text-gray-400">
                ${escapeHtml(message)}
            </div>
        `;
    }

    function showReviewLoading() {
        const body = get('employeeReviewTableBody');
        if (!body) return;

        body.innerHTML = `
            <tr>
                <td colspan="${getReviewColspan()}"
                    class="px-4 py-10 text-center text-gray-500">
                    Loading selected employee records...
                </td>
            </tr>
        `;
    }

    async function loadEmployees() {
        if (!get('employeeExportEmployeeList')) return;

        const thisRequest = ++state.requestNumber;

        showEmployeeLoading();

        const selectAll = get('employeeExportSelectAll');

        if (selectAll) {
            selectAll.checked = false;
            selectAll.indeterminate = false;
        }

        try {
            const params = new URLSearchParams({
                search: state.searchTerm || '',
                client_id: state.selectedClient || 'all',
                page: String(state.currentPage || 1),
                per_page: String(state.perPage || 10)
            });

            const response = await fetch(
                `${API.employees}?${params.toString()}`,
                {
                    headers: {
                        Accept: 'application/json'
                    }
                }
            );

            if (!response.ok) {
                throw new Error(
                    `Failed to load employees. HTTP ${response.status}`
                );
            }

            const data = await response.json();

            if (thisRequest !== state.requestNumber) return;

            if (!data.success) {
                throw new Error('Unable to retrieve employees.');
            }

            state.employees = data.employees || [];

            const pagination = data.pagination || {};

            state.currentPage = Number(pagination.current_page || 1);
            state.lastPage = Number(pagination.last_page || 1);
            state.totalEmployees = Number(pagination.total || 0);

            ui.displayEmployees();
            ui.updateSelectionUI();

        } catch (error) {
            if (thisRequest !== state.requestNumber) return;

            console.error('[Employee Export]', error);

            const container = get('employeeExportEmployeeList');

            if (container) {
                container.innerHTML = `
                    <div class="py-10 text-center text-sm text-red-500">
                        ${escapeHtml(error.message)}
                    </div>
                `;
            }

            state.employees = [];
            state.totalEmployees = 0;

            ui.updateSelectionUI();
        }
    }

    async function loadClients() {
        const response = await fetch(API.clients, {
            headers: {
                Accept: 'application/json'
            }
        });

        if (!response.ok) {
            throw new Error(
                `Failed to load clients. HTTP ${response.status}`
            );
        }

        const data = await response.json();

        if (!data.success) {
            throw new Error('Unable to retrieve clients.');
        }

        state.clients = data.clients || [];

        ui.displayClients();
    }

    async function loadData() {
        try {
            await loadClients();
            await loadEmployees();

        } catch (error) {
            console.error('[Employee Export]', error);

            const container = get('employeeExportEmployeeList');

            if (container) {
                container.innerHTML = `
                    <div class="py-10 text-center text-sm text-red-500">
                        ${escapeHtml(error.message)}
                    </div>
                `;
            }
        }
    }

    async function loadReviewEmployees() {
        const body = get('employeeReviewTableBody');

        if (!body) return;

        const thisRequest = ++state.reviewRequestNumber;

        showReviewLoading();

        try {
            const response = await fetch(API.review, {
                method: 'POST',

                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': getCsrfToken()
                },

                body: JSON.stringify({
                    ids: Array.from(state.selectedEmployees),
                    page: state.reviewPage
                })
            });

            if (!response.ok) {
                const errorData = await response
                    .json()
                    .catch(() => ({}));

                throw new Error(
                    errorData.message ||
                    `Failed to load review employees. HTTP ${response.status}`
                );
            }

            const data = await response.json();

            if (thisRequest !== state.reviewRequestNumber) return;

            if (!data.success) {
                throw new Error('Unable to retrieve review employees.');
            }

            state.reviewEmployees = data.employees || [];

            const pagination = data.pagination || {};

            state.reviewPage = Number(pagination.current_page || 1);
            state.reviewLastPage = Number(pagination.last_page || 1);
            state.reviewTotal = Number(pagination.total || 0);

            ui.renderReviewTable();
            ui.updateReviewPagination();

        } catch (error) {
            if (thisRequest !== state.reviewRequestNumber) return;

            console.error('[Employee Review]', error);

            body.innerHTML = `
                <tr>
                    <td colspan="${getReviewColspan()}"
                        class="px-4 py-10 text-center text-red-500">
                        ${escapeHtml(error.message)}
                    </td>
                </tr>
            `;
        }
    }

    return {
        loadEmployees,
        loadClients,
        loadData,
        loadReviewEmployees
    };
}
