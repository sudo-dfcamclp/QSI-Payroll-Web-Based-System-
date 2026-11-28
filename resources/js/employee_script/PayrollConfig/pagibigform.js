import { contributionService } from './contributionservice.js';

export function createPagibigForm({ panel, get }) {
    function render() {
        return `
            <div class="space-y-4">
                <h4 class="text-base font-semibold text-gray-800 dark:text-gray-100">Pag-IBIG Contribution Table</h4>
                <div class="border border-gray-200 dark:border-gray-700 rounded-lg overflow-hidden">
                    <div class="overflow-x-auto overflow-y-auto max-h-[600px] scrollbar-thin">
                        <table class="w-full min-w-[1200px] text-sm">
                            <thead class="bg-gray-50 dark:bg-gray-800 sticky top-0 z-10">
                                <tr>
                                    <th class="min-w-[110px] px-3 py-2 text-left font-medium text-gray-700 dark:text-gray-300 border-b border-gray-200 dark:border-gray-700">Min Wage</th>
                                    <th class="min-w-[110px] px-3 py-2 text-left font-medium text-gray-700 dark:text-gray-300 border-b border-gray-200 dark:border-gray-700">Max Wage</th>
                                    <th class="min-w-[110px] px-3 py-2 text-left font-medium text-gray-700 dark:text-gray-300 border-b border-gray-200 dark:border-gray-700">Pag-IBIG EE</th>
                                    <th class="min-w-[110px] px-3 py-2 text-left font-medium text-gray-700 dark:text-gray-300 border-b border-gray-200 dark:border-gray-700">Pag-IBIG ER</th>
                                    <th class="min-w-[120px] px-3 py-2 text-left font-medium text-gray-700 dark:text-gray-300 border-b border-gray-200 dark:border-gray-700">Pag-IBIG Total</th>
                                    <th class="min-w-[130px] px-3 py-2 text-left font-medium text-gray-700 dark:text-gray-300 border-b border-gray-200 dark:border-gray-700">Pag-IBIG Max</th>
                                    <th class="min-w-[130px] px-3 py-2 text-left font-medium text-gray-700 dark:text-gray-300 border-b border-gray-200 dark:border-gray-700">Effective Date</th>
                                    <th class="min-w-[130px] px-3 py-2 text-left font-medium text-gray-700 dark:text-gray-300 border-b border-gray-200 dark:border-gray-700">End Date</th>
                                    <th class="min-w-[90px] px-3 py-2 text-left font-medium text-gray-700 dark:text-gray-300 border-b border-gray-200 dark:border-gray-700">Active</th>
                                    <th class="min-w-[160px] px-3 py-2 text-left font-medium text-gray-700 dark:text-gray-300 border-b border-gray-200 dark:border-gray-700">Created</th>
                                </tr>
                            </thead>
                            <tbody id="pagibigTableBody" class="bg-white dark:bg-gray-900">
                                <tr><td colspan="10" class="px-3 py-8 text-center text-gray-500 dark:text-gray-400">Loading...</td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>
                <div class="flex justify-end pt-2">
                    <button type="button" id="pagibigSaveButton" class="px-4 py-2 rounded-lg bg-green-600 text-white text-sm font-medium hover:bg-green-700">Save Pag-IBIG</button>
                </div>
            </div>
        `;
    }

    async function loadTable() {
        const tbody = get('pagibigTableBody');
        if (!tbody) return;
        try {
            const { data } = await contributionService.fetchTable('pagibig');
            if (!data || data.length === 0) {
                tbody.innerHTML = `<tr><td colspan="10" class="px-3 py-8 text-center text-gray-500 dark:text-gray-400">No data available</td></tr>`;
                return;
            }
            tbody.innerHTML = data.map(r => `
                <tr class="border-b border-gray-100 dark:border-gray-800 hover:bg-gray-50 dark:hover:bg-gray-800/50">
                    <td class="px-3 py-2">${fmt(r.min_wage)}</td>
                    <td class="px-3 py-2">${fmt(r.max_wage)}</td>
                    <td class="px-3 py-2">${fmt(r.pagibig_ee)}</td>
                    <td class="px-3 py-2">${fmt(r.pagibig_er)}</td>
                    <td class="px-3 py-2">${fmt(r.pagibig_total)}</td>
                    <td class="px-3 py-2">${fmt(r.pagibig_max)}</td>
                    <td class="px-3 py-2">${fmtDate(r.effective_date)}</td>
                    <td class="px-3 py-2">${fmtDate(r.end_date)}</td>
                    <td class="px-3 py-2">${r.is_active ? '<span class="text-green-600">Yes</span>' : '<span class="text-red-600">No</span>'}</td>
                    <td class="px-3 py-2">${fmtDate(r.created_at)}</td>
                </tr>
            `).join('');
        } catch (e) {
            tbody.innerHTML = `<tr><td colspan="10" class="px-3 py-8 text-center text-red-500">Failed to load: ${e.message}</td></tr>`;
        }
    }

    async function handleSave() {
        const result = await Swal.fire({
            title: 'Save Pag-IBIG Configuration?',
            text: 'This will affect contribution results for future payroll computations.',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#16a34a',
            cancelButtonColor: '#6b7280',
            confirmButtonText: 'Yes, save it!',
            cancelButtonText: 'No',
        });
        if (!result.isConfirmed) return;

        try {
            await contributionService.saveRow('pagibig', {
                min_wage: 1000, max_wage: 999999,
                pagibig_ee: 100, pagibig_er: 100, pagibig_max: 100,
                effective_date: '2024-01-01', is_active: true,
            });
            Swal.fire({ icon: 'success', title: 'Saved', text: 'Pag-IBIG configuration updated.', timer: 1800, showConfirmButton: false });
            await loadTable();
        } catch (e) {
            Swal.fire({ icon: 'error', title: 'Save failed', text: e.message });
        }
    }

    function mount() {
        loadTable();
        get('pagibigSaveButton')?.addEventListener('click', handleSave);
    }

    return { render, mount };
}

function fmt(v) { return v == null ? '0.00' : Number(v).toFixed(2); }
function fmtDate(v) {
    if (!v) return '';
    const d = new Date(v);
    return isNaN(d) ? '' : d.toISOString().slice(0, 10);
}