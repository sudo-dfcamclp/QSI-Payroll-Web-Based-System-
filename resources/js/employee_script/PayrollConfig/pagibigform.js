// pagibig-form.js
import { contributionService } from './contributionservice.js';
import {
    openAddBracketModal,
    showSaveToast,
    showSaveError,
    confirmDelete,
} from './addmodal.js';

export function createPagibigForm({ panel, get }) {
    let allRows = [];

    function render() {
        return `
            <div class="space-y-4">
                <div class="flex items-center justify-between gap-3 flex-wrap">
                    <div class="flex items-center gap-3">
                        <h4 class="text-base font-semibold text-gray-800 dark:text-gray-100">Pag-IBIG Contribution Table</h4>
                        <span id="pagibigRowCount"
                              class="text-xs px-2 py-0.5 rounded-full bg-gray-100 dark:bg-gray-700 text-gray-600 dark:text-gray-200">
                            0 rows
                        </span>
                    </div>
                    <button type="button" id="pagibigAddBracketButton"
                        class="px-3 py-1.5 rounded-lg bg-green-600 text-white text-sm font-medium
                               hover:bg-green-700 dark:hover:bg-green-500
                               focus:outline-none focus:ring-2 focus:ring-green-400
                               cursor-pointer transition-colors">
                        + Add Rate
                    </button>
                </div>
                <div class="border border-gray-200 dark:border-gray-600 rounded-lg overflow-hidden">
                    <div class="w-full max-w-full min-w-0 overflow-x-auto overflow-y-auto max-h-[450px]
                                scrollbar-thin scrollbar-thumb-gray-300 scrollbar-track-gray-100
                                dark:scrollbar-thumb-gray-600 dark:scrollbar-track-gray-800">
                        <table class="w-full min-w-[1200px] text-sm">
                            <thead class="bg-gray-50 dark:bg-gray-700 sticky top-0 z-10">
                                <tr>
                                    ${th('Min Wage', 110)}
                                    ${th('Max Wage', 110)}
                                    ${th('EE Rate', 110)}
                                    ${th('ER Rate', 110)}
                                    ${th('Total Rate', 110)}
                                    ${th('MFS (Ceiling)', 130)}
                                    ${th('Effective Date', 130)}
                                    ${th('End Date', 130)}
                                    ${th('Active', 90)}
                                    ${th('Created', 160)}
                                    ${th('Actions', 120)}
                                </tr>
                            </thead>
                            <tbody id="pagibigTableBody" class="bg-white dark:bg-gray-900">
                                <tr>
                                    <td colspan="11" class="px-3 py-8 text-center text-gray-500 dark:text-gray-400">
                                        Loading...
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        `;
    }

    function th(label, minW) {
        return `<th class="min-w-[${minW}px] px-3 py-2 text-left font-medium
                           text-gray-700 dark:text-gray-200
                           border-b border-gray-200 dark:border-gray-600
                           whitespace-nowrap">${label}</th>`;
    }

    async function loadTable() {
        const tbody = get('pagibigTableBody');
        if (!tbody) return;

        tbody.innerHTML = `<tr><td colspan="11" class="px-3 py-8 text-center text-gray-500 dark:text-gray-400">Loading...</td></tr>`;

        try {
            const resp = await contributionService.fetchTable('pagibig');
            const rows = Array.isArray(resp) ? resp : (resp?.data ?? []);
            allRows = rows;

            updateCount(rows.length);
            renderRows(allRows);

            if (rows.length === 0) {
                tbody.innerHTML = `<tr><td colspan="11" class="px-3 py-8 text-center text-gray-500 dark:text-gray-400">No data available</td></tr>`;
            }
        } catch (e) {
            console.error('[Pag-IBIG] loadTable failed:', e);
            tbody.innerHTML = `<tr><td colspan="11" class="px-3 py-8 text-center text-red-500 dark:text-red-400">Failed to load: ${escapeHtml(e.message)}</td></tr>`;
            updateCount(0);
        }
    }

    function renderRows(rows) {
        const tbody = get('pagibigTableBody');
        if (!tbody) return;

        if (!rows.length) {
            tbody.innerHTML = `<tr><td colspan="11" class="px-3 py-8 text-center text-gray-500 dark:text-gray-400">No matching data</td></tr>`;
            return;
        }

        tbody.innerHTML = rows.map((r, i) => {
            const ee = num(r.pagibig_ee);
            const er = num(r.pagibig_er);
            const total = ee + er;

            const zebra = i % 2
                ? 'bg-gray-50 dark:bg-gray-800/60'
                : 'bg-white dark:bg-gray-900';

            return `
                <tr data-id="${r.id ?? ''}"
                    class="border-b border-gray-100 dark:border-gray-700
                           hover:bg-gray-100 dark:hover:bg-gray-700/60
                           transition-colors ${zebra}">
                    <td class="px-3 py-2 whitespace-nowrap text-gray-800 dark:text-gray-100">${fmt(r.min_wage)}</td>
                    <td class="px-3 py-2 whitespace-nowrap text-gray-800 dark:text-gray-100">${fmt(r.max_wage)}</td>
                    <td class="px-3 py-2 whitespace-nowrap text-gray-800 dark:text-gray-100">${fmtRate(r.pagibig_ee)}</td>
                    <td class="px-3 py-2 whitespace-nowrap text-gray-800 dark:text-gray-100">${fmtRate(r.pagibig_er)}</td>
                    <td class="px-3 py-2 whitespace-nowrap font-medium text-gray-900 dark:text-gray-50">${fmtRate(total)}</td>
                    <td class="px-3 py-2 whitespace-nowrap text-gray-800 dark:text-gray-100">${fmt(r.mfs)}</td>
                    <td class="px-3 py-2 whitespace-nowrap text-gray-800 dark:text-gray-100">${fmtDate(r.effective_date)}</td>
                    <td class="px-3 py-2 whitespace-nowrap text-gray-800 dark:text-gray-100">${fmtDate(r.end_date)}</td>
                    <td class="px-3 py-2 whitespace-nowrap">
                        ${r.is_active
                            ? '<span class="text-green-600 dark:text-green-400 font-medium">Yes</span>'
                            : '<span class="text-red-600 dark:text-red-400 font-medium">No</span>'}
                    </td>
                    <td class="px-3 py-2 whitespace-nowrap text-gray-500 dark:text-gray-400">${fmtDateTime(r.created_at)}</td>
                    <td class="px-3 py-2 whitespace-nowrap">
                        <div class="flex items-center gap-1.5">
                            <button type="button"
                                class="pagibig-edit-btn px-2 py-1 rounded-md
                                       bg-blue-600 text-white text-xs font-medium
                                       hover:bg-blue-700 dark:bg-blue-500 dark:hover:bg-blue-400
                                       focus:outline-none focus:ring-2 focus:ring-blue-400
                                       cursor-pointer transition-colors"
                                data-id="${r.id ?? ''}">Edit</button>
                            <button type="button"
                                class="pagibig-delete-btn px-2 py-1 rounded-md
                                       bg-red-600 text-white text-xs font-medium
                                       hover:bg-red-700 dark:bg-red-500 dark:hover:bg-red-400
                                       focus:outline-none focus:ring-2 focus:ring-red-400
                                       cursor-pointer transition-colors"
                                data-id="${r.id ?? ''}">Del</button>
                        </div>
                    </td>
                </tr>
            `;
        }).join('');
    }

    function updateCount(shown, total) {
        const el = get('pagibigRowCount');
        if (!el) return;
        el.textContent = (total != null && shown !== total)
            ? `${shown} / ${total} rows`
            : `${shown} rows`;
    }

    function pagibigFields() {
        return [
            { key: 'min_wage',       label: 'Min Wage',               type: 'number', required: true, min: 0, step: '0.01' },
            { key: 'max_wage',       label: 'Max Wage',               type: 'number', required: true, min: 0, step: '0.01' },
            { key: 'pagibig_ee',     label: 'EE Rate (0.01 = 1%)',    type: 'number', required: true, min: 0, max: 1, step: '0.0001' },
            { key: 'pagibig_er',     label: 'ER Rate (0.02 = 2%)',    type: 'number', required: true, min: 0, max: 1, step: '0.0001' },
            { key: 'mfs',            label: 'MFS (Max Fund Salary)',  type: 'number', required: true, min: 0, step: '0.01', default: 10000 },
            { key: 'effective_date', label: 'Effective Date',         type: 'date',   required: true },
            { key: 'end_date',       label: 'End Date',               type: 'date' },
            { key: 'is_active',      label: 'Active',                 type: 'checkbox', default: true },
        ];
    }

    function pagibigValidate(p) {
        const errs = [];
        if (p.max_wage != null && p.min_wage != null && Number(p.max_wage) < Number(p.min_wage))
            errs.push('Max Wage must be ≥ Min Wage.');
        if (p.end_date && p.effective_date && p.end_date < p.effective_date)
            errs.push('End Date must be ≥ Effective Date.');
        return errs;
    }

    async function handleAddBracket() {
        await openAddBracketModal({
            type: 'pagibig',
            fields: pagibigFields(),
            validate: pagibigValidate,
            onSaved: loadTable,
        });
    }

    async function handleEditRow(id) {
        const row = allRows.find(r => String(r.id) === String(id));
        if (!row) {
            console.warn('[Pag-IBIG] edit: row not found for id', id);
            return;
        }

        await openAddBracketModal({
            type: 'pagibig',
            mode: 'edit',
            id,
            initialData: row,
            fields: pagibigFields(),
            validate: pagibigValidate,
            onSaved: loadTable,
        });
    }

    async function handleDeleteRow(id) {
        const row = allRows.find(r => String(r.id) === String(id));
        if (!row) {
            console.warn('[Pag-IBIG] delete: row not found for id', id);
            return;
        }

        const label = `Pag-IBIG bracket`;
        const wageRange = `${fmt(row.min_wage)} – ${fmt(row.max_wage)}`;
        const eeRate = fmtRate(row.pagibig_ee);
        const erRate = fmtRate(row.pagibig_er);

        // ✅ SweetAlert2 confirm (dark-mode aware, tulad ng SSS)
        const result = await confirmDelete({
            title: 'Delete Pag-IBIG Bracket?',
            html: `
                <div class="text-left space-y-2 text-sm
                            text-gray-700 dark:text-gray-100">
                    <div class="font-semibold">${escapeHtml(label)}</div>
                    <div class="space-y-1">
                        <div>Wage range:
                            <code class="px-1.5 py-0.5 rounded
                                         bg-gray-100 dark:bg-gray-700
                                         text-gray-800 dark:text-gray-100
                                         text-xs">${escapeHtml(wageRange)}</code>
                        </div>
                        <div>EE Rate: <strong>${escapeHtml(eeRate)}</strong> &middot;
                             ER Rate: <strong>${escapeHtml(erRate)}</strong>
                        </div>
                    </div>
                    <div class="text-red-600 dark:text-red-400 mt-3">
                        This action cannot be undone.
                    </div>
                </div>
            `,
        });

        if (!result.isConfirmed) return;

        try {
            await contributionService.deleteRow('pagibig', id);

            // Optimistic local update
            allRows = allRows.filter(r => String(r.id) !== String(id));
            renderRows(allRows);
            updateCount(allRows.length);

            // ✅ Success toast
            await showSaveToast(`Pag-IBIG bracket (${wageRange}) deleted.`);
        } catch (e) {
            console.error('[Pag-IBIG] delete failed:', e);
            await showSaveError(e, 'Delete failed');
        }
    }

    function mount() {
        loadTable();

        get('pagibigAddBracketButton')?.addEventListener('click', handleAddBracket);

        const tbody = get('pagibigTableBody');
        if (tbody) {
            tbody.addEventListener('click', (e) => {
                const editBtn = e.target.closest('.pagibig-edit-btn');
                if (editBtn) {
                    const id = editBtn.dataset.id;
                    if (id) handleEditRow(id);
                    return;
                }
                const delBtn = e.target.closest('.pagibig-delete-btn');
                if (delBtn) {
                    const id = delBtn.dataset.id;
                    if (id) handleDeleteRow(id);
                }
            });
        }
    }

    return { render, mount };
}

/* ---------- helpers ---------- */

function num(v) {
    if (v == null || v === '') return 0;
    const n = Number(v);
    return Number.isFinite(n) ? n : 0;
}

function fmt(v) {
    if (v == null || v === '') return '0.00';
    const n = Number(v);
    return Number.isFinite(n) ? n.toFixed(2) : '0.00';
}

function fmtRate(v) {
    if (v == null || v === '') return '—';
    const n = Number(v);
    return Number.isFinite(n) ? `${(n * 100).toFixed(2)}%` : '—';
}

function fmtDate(v) {
    if (!v) return '';
    const s = String(v);
    const m = s.match(/^(\d{4})-(\d{2})-(\d{2})/);
    return m ? `${m[1]}-${m[2]}-${m[3]}` : '';
}

function fmtDateTime(v) {
    if (!v) return '';
    const s = String(v);
    const m = s.match(/^(\d{4})-(\d{2})-(\d{2})[T ](\d{2}):(\d{2})/);
    return m ? `${m[1]}-${m[2]}-${m[3]} ${m[4]}:${m[5]}` : fmtDate(v);
}

function escapeHtml(s) {
    return String(s ?? '').replace(/[&<>"']/g, c => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
    }[c]));
}