// resources/js/employee_script/EmployeeDeduction/search.js

import { state } from './state.js';

import { loadClients, searchAllEmployees } from './clients.js';
import { loadEmployees } from './employees.js';

export function initSearch(panel) {
    const searchInput = panel.querySelector('#searchInput');

    if (!searchInput) return;

    searchInput.addEventListener('input', () => {
        clearTimeout(state.clientSearchTimeout);
        clearTimeout(state.employeeSearchTimeout);

        const value = searchInput.value.trim();

        if (state.selectedClientId) {
            // May selected client → search sa loob ng client na iyon
            state.employeeSearchTimeout = setTimeout(() => {
                loadEmployees(
                    panel,
                    state.selectedClientId,
                    1,
                    value
                );
            }, 300);
        } else {
            // Walang selected client → GLOBAL employee search
            state.employeeSearchTimeout = setTimeout(() => {
                searchAllEmployees(panel, 1, value);
            }, 300);
        }
    });

    // Kapag na-clear ang input at wala pang selected client,
    // ibalik sa client list view
    searchInput.addEventListener('search', () => {
        if (searchInput.value.trim() === '' && !state.selectedClientId) {
            // I-reset ang employee list
            const empContainer = panel.querySelector('#employeeListContainer');
            if (empContainer) {
                empContainer.classList.add('hidden');
                empContainer.innerHTML = '';
            }
            panel.querySelector('#employeePaginationContainer')?.classList.add('hidden');

            // Ibalik ang client list
            panel.querySelector('#clientListContainer')?.classList.remove('hidden');
            panel.querySelector('#clientPaginationContainer')?.classList.remove('hidden');

            loadClients(panel, 1, '');
        }
    });
}