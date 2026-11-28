// sss-form.js
import { contributionService } from './contributionservice.js';
import { openAddBracketModal } from './addmodal.js';

export function createSssForm({ panel, get }) {
    function render() {
        return `
            <div class="space-y-4">
                <div class="flex items-center justify-between">
                    <h4 class="text-base font-semibold text-gray-800 dark:text-gray-100">SSS Contribution Table</h4>
                    <button type="button" id="sssAddBracketButton"
                        class="px-3 py-1.5 rounded-lg bg-green-600 text-white text-sm font-medium hover:bg-green-700 cursor-pointer">
                        + Add Bracket
                    </button>
                </div>
                <div class="border border-gray-200 dark:border-gray-700 rounded-lg overflow-hidden">
                    <div class="w-full max-w-full min-w-0 overflow-x-auto overflow-y-auto max-h-[250px] scrollbar-thin scrollbar-thumb-gray-300 scrollbar-track-gray-100 dark:scrollbar-thumb-gray-600 dark:scrollbar-track-gray-800">
                        <table class="w-full min-w-[2200px] text-sm">
                            <thead class="bg-gray-50 dark:bg-gray-800 sticky top-0 z-10">
                                <tr>
                                    <th class="min-w-[110px] px-3 py-2 text-left font-medium text-gray-700 dark:text-gray-300 border-b border-gray-200 dark:border-gray-700">Min Wage</th>
                                    <th class="min-w-[110px] px-3 py-2 text-left font-medium text-gray-700 dark:text-gray-300 border-b border-gray-200 dark:border-gray-700">Max Wage</th>
                                    <th class="min-w-[100px] px-3 py-2 text-left font-medium text-gray-700 dark:text-gray-300 border-b border-gray-200 dark:border-gray-700">Credit</th>
                                    <th class="min-w-[100px] px-3 py-2 text-left font-medium text-gray-700 dark:text-gray-300 border-b border-gray-200 dark:border-gray-700">EC Share</th>
                                    <th class="min-w-[110px] px-3 py-2 text-left font-medium text-gray-700 dark:text-gray-300 border-b border-gray-200 dark:border-gray-700">ER Share</th>
                                    <th class="min-w-[110px] px-3 py-2 text-left font-medium text-gray-700 dark:text-gray-300 border-b border-gray-200 dark:border-gray-700">EE Share</th>
                                    <th class="min-w-[100px] px-3 py-2 text-left font-medium text-gray-700 dark:text-gray-300 border-b border-gray-200 dark:border-gray-700">Med ER</th>
                                    <th class="min-w-[110px] px-3 py-2 text-left font-medium text-gray-700 dark:text-gray-300 border-b border-gray-200 dark:border-gray-700">ER Total</th>
                                    <th class="min-w-[100px] px-3 py-2 text-left font-medium text-gray-700 dark:text-gray-300 border-b border-gray-200 dark:border-gray-700">Med EE</th>
                                    <th class="min-w-[110px] px-3 py-2 text-left font-medium text-gray-700 dark:text-gray-300 border-b border-gray-200 dark:border-gray-700">EE Total</th>
                                    <th class="min-w-[120px] px-3 py-2 text-left font-medium text-gray-700 dark:text-gray-300 border-b border-gray-200 dark:border-gray-700">Grand Total</th>
                                    <th class="min-w-[100px] px-3 py-2 text-left font-medium text-gray-700 dark:text-gray-300 border-b border-gray-200 dark:border-gray-700">Bracket</th>
                                    <th class="min-w-[130px] px-3 py-2 text-left font-medium text-gray-700 dark:text-gray-300 border-b border-gray-200 dark:border-gray-700">Effective Date</th>
                                    <th class="min-w-[130px] px-3 py-2 text-left font-medium text-gray-700 dark:text-gray-300 border-b border-gray-200 dark:border-gray-700">End Date</th>
                                    <th class="min-w-[90px] px-3 py-2 text-left font-medium text-gray-700 dark:text-gray-300 border-b border-gray-200 dark:border-gray-700">Active</th>
                                    <th class="min-w-[160px] px-3 py-2 text-left font-medium text-gray-700 dark:text-gray-300 border-b border-gray-200 dark:border-gray-700">Created</th>
                                </tr>
                            </thead>
                            <tbody id="sssTableBody" class="bg-white dark:bg-gray-900">
                                <tr><td colspan="16" class="px-3 py-8 text-center text-gray-500 dark:text-gray-400">Loading...</td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        `;
    }

    async function loadTable() {
        const tbody = get('sssTableBody');
        if (!tbody) return;
        try {
            const { data } = await contributionService.fetchTable('sss');
            if (!data || data.length === 0) {
                tbody.innerHTML = `<tr><td colspan="16" class="px-3 py-8 text-center text-gray-500 dark:text-gray-400">No data available</td></tr>`;
                return;
            }
            tbody.innerHTML = data.map(r => `
                <tr class="border-b border-gray-100 dark:border-gray-800 hover:bg-gray-50 dark:hover:bg-gray-800/50">
                    <td class="px-3 py-2">${fmt(r.min_wage)}</td>
                    <td class="px-3 py-2">${fmt(r.max_wage)}</td>
                    <td class="px-3 py-2">${fmt(r.credit)}</td>
                    <td class="px-3 py-2">${fmt(r.ec_share)}</td>
                    <td class="px-3 py-2">${fmt(r.er_share)}</td>
                    <td class="px-3 py-2">${fmt(r.ee_share)}</td>
                    <td class="px-3 py-2">${fmt(r.med_er)}</td>
                    <td class="px-3 py-2">${fmt(r.er_total)}</td>
                    <td class="px-3 py-2">${fmt(r.med_ee)}</td>
                    <td class="px-3 py-2">${fmt(r.ee_total)}</td>
                    <td class="px-3 py-2">${fmt(r.grand_total)}</td>
                    <td class="px-3 py-2">${r.bracket ?? ''}</td>
                    <td class="px-3 py-2">${fmtDate(r.effective_date)}</td>
                    <td class="px-3 py-2">${fmtDate(r.end_date)}</td>
                    <td class="px-3 py-2">${r.is_active ? '<span class="text-green-600">Yes</span>' : '<span class="text-red-600">No</span>'}</td>
                    <td class="px-3 py-2">${fmtDate(r.created_at)}</td>
                </tr>
            `).join('');
        } catch (e) {
            tbody.innerHTML = `<tr><td colspan="16" class="px-3 py-8 text-center text-red-500">Failed to load: ${e.message}</td></tr>`;
        }
    }

    async function handleAddBracket() {
        await openAddBracketModal({
            type: 'sss',
            fields: [
                { key: 'min_wage',       label: 'Min Wage',       type: 'number', required: true, min: 0 },
                { key: 'max_wage',       label: 'Max Wage',       type: 'number', required: true, min: 0 },
                { key: 'credit',         label: 'Credit',         type: 'number', step: '0.01', min: 0 },
                { key: 'ec_share',       label: 'EC Share',       type: 'number', step: '0.01', min: 0 },
                { key: 'er_share',       label: 'ER Share',       type: 'number', required: true, step: '0.01', min: 0 },
                { key: 'ee_share',       label: 'EE Share',       type: 'number', required: true, step: '0.01', min: 0 },
                { key: 'med_er',         label: 'Med ER',         type: 'number', step: '0.01', min: 0 },
                { key: 'er_total',       label: 'ER Total',       type: 'number', step: '0.01', min: 0 },
                { key: 'med_ee',         label: 'Med EE',         type: 'number', step: '0.01', min: 0 },
                { key: 'ee_total',       label: 'EE Total',       type: 'number', step: '0.01', min: 0 },
                { key: 'grand_total',    label: 'Grand Total',    type: 'number', step: '0.01', min: 0 },
                { key: 'bracket',        label: 'Bracket',        type: 'text' },
                { key: 'effective_date', label: 'Effective Date', type: 'date',   required: true },
                { key: 'end_date',       label: 'End Date',       type: 'date' },
                { key: 'is_active',      label: 'Active',         type: 'checkbox', default: true },
            ],
            validate: (p) => {
                const errs = [];
                if (p.max_wage != null && p.min_wage != null && p.max_wage < p.min_wage)
                    errs.push('Max Wage must be ≥ Min Wage.');
                if (p.end_date && p.effective_date && p.end_date < p.effective_date)
                    errs.push('End Date must be ≥ Effective Date.');
                return errs;
            },
            onSaved: loadTable,
        });
    }

    function mount() {
        loadTable();
        get('sssAddBracketButton')?.addEventListener('click', handleAddBracket);
    }

    return { render, mount };
}

function fmt(v) { return v == null ? '0.00' : Number(v).toFixed(2); }
function fmtDate(v) {
    if (!v) return '';
    const d = new Date(v);
    return isNaN(d) ? '' : d.toISOString().slice(0, 10);
}