// taxform.js
import { contributionService } from './contributionservice.js';
import {
    openAddBracketModal,
    showSaveToast,
    showSaveError,
    confirmDelete,
} from './addmodal.js';

const FREQUENCIES = [
    { value: 'semi_monthly', label: 'Semi-Monthly' },
    { value: 'monthly',      label: 'Monthly' },
    { value: 'weekly',       label: 'Weekly' },
    { value: 'daily',        label: 'Daily' },
];

const FREQUENCY_ORDER = FREQUENCIES.map(f => f.value);

export function createTaxForm({ panel, get }) {
    let allRows = [];
    let filterFrequency = 'all';

    function render() {
        return `
            <div class="space-y-4">
                <div class="flex items-center justify-between gap-3 flex-wrap">
                    <div class="flex items-center gap-3">
                        <h4 class="text-base font-semibold text-gray-800 dark:text-gray-100">Withholding Tax Table</h4>
                        <span id="taxRowCount"
                              class="text-xs px-2 py-0.5 rounded-full bg-gray-100 dark:bg-gray-700 text-gray-600 dark:text-gray-200">
                            0 rows
                        </span>
                    </div>
                    <div class="flex items-center gap-2 flex-wrap">
                        <select id="taxFrequencyFilter"
                            class="h-9 px-3 rounded-lg border border-gray-300 dark:border-gray-600
                                   bg-white dark:bg-gray-800 text-gray-800 dark:text-gray-200 text-sm
                                   focus:outline-none focus:ring-2 focus:ring-green-400 cursor-pointer">
                            <option value="all">All frequencies</option>
                            ${FREQUENCIES.map(f => `<option value="${f.value}">${f.label}</option>`).join('')}
                        </select>
                        <button type="button" id="taxAddBracketButton"
                            class="px-3 py-1.5 rounded-lg bg-green-600 text-white text-sm font-medium
                                   hover:bg-green-700 dark:hover:bg-green-500
                                   focus:outline-none focus:ring-2 focus:ring-green-400
                                   cursor-pointer transition-colors">
                            + Add Rate
                        </button>
                    </div>
                </div>

                <p class="text-xs text-gray-500 dark:text-gray-400">
                    Tax = Fixed Tax + (Taxable Pay &minus; Range From) &times; Rate.
                    Leave <strong>Range To</strong> blank for the highest bracket.
                    The frequency is matched to the client's payroll frequency.
                </p>

                <div class="border border-gray-200 dark:border-gray-600 rounded-lg overflow-hidden">
                    <div class="w-full max-w-full min-w-0 overflow-x-auto overflow-y-auto max-h-[450px]
                                scrollbar-thin scrollbar-thumb-gray-300 scrollbar-track-gray-100
                                dark:scrollbar-thumb-gray-600 dark:scrollbar-track-gray-800">
                        <table class="w-full min-w-[1000px] text-sm">
                            <thead class="bg-gray-50 dark:bg-gray-700 sticky top-0 z-10">
                                <tr>
                                    ${th('Frequency', 130)}
                                    ${th('Range From', 120)}
                                    ${th('Range To', 120)}
                                    ${th('Fixed Tax', 110)}
                                    ${th('Rate on Excess', 120)}
                                    ${th('Effective Date', 130)}
                                    ${th('End Date', 130)}
                                    ${th('Active', 90)}
                                    ${th('Actions', 120)}
                                </tr>
                            </thead>
                            <tbody id="taxTableBody" class="bg-white dark:bg-gray-900">
                                <tr>
                                    <td colspan="9" class="px-3 py-8 text-center text-gray-500 dark:text-gray-400">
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

    function visibleRows() {
        const rows = filterFrequency === 'all'
            ? allRows
            : allRows.filter(r => r.pay_frequency === filterFrequency);

        return [...rows].sort((a, b) => {
            const fa = FREQUENCY_ORDER.indexOf(a.pay_frequency);
            const fb = FREQUENCY_ORDER.indexOf(b.pay_frequency);
            if (fa !== fb) return fa - fb;
            return num(a.range_from) - num(b.range_from);
        });
    }

    function refresh() {
        const rows = visibleRows();
        renderRows(rows);
        updateCount(rows.length, allRows.length);
    }

    async function loadTable() {
        const tbody = get('taxTableBody');
        if (!tbody) return;

        tbody.innerHTML = `<tr><td colspan="9" class="px-3 py-8 text-center text-gray-500 dark:text-gray-400">Loading...</td></tr>`;

        try {
            const resp = await contributionService.fetchTable('tax');
            const rows = Array.isArray(resp) ? resp : (resp?.data ?? []);
            allRows = rows;
            refresh();
        } catch (e) {
            console.error('[Tax] loadTable failed:', e);
            tbody.innerHTML = `<tr><td colspan="9" class="px-3 py-8 text-center text-red-500 dark:text-red-400">Failed to load: ${escapeHtml(e.message)}</td></tr>`;
            updateCount(0);
        }
    }

    function renderRows(rows) {
        const tbody = get('taxTableBody');
        if (!tbody) return;

        if (!allRows.length) {
            tbody.innerHTML = `<tr><td colspan="9" class="px-3 py-8 text-center text-gray-500 dark:text-gray-400">No data available</td></tr>`;
            return;
        }

        if (!rows.length) {
            tbody.innerHTML = `<tr><td colspan="9" class="px-3 py-8 text-center text-gray-500 dark:text-gray-400">No matching data</td></tr>`;
            return;
        }

        tbody.innerHTML = rows.map((r, i) => {
            const zebra = i % 2
                ? 'bg-gray-50 dark:bg-gray-800/60'
                : 'bg-white dark:bg-gray-900';

            return `
                <tr data-id="${r.id ?? ''}"
                    class="border-b border-gray-100 dark:border-gray-700
                           hover:bg-gray-100 dark:hover:bg-gray-700/60
                           transition-colors ${zebra}">
                    <td class="px-3 py-2 whitespace-nowrap font-medium text-gray-900 dark:text-gray-50">${escapeHtml(frequencyLabel(r.pay_frequency))}</td>
                    <td class="px-3 py-2 whitespace-nowrap text-gray-800 dark:text-gray-100">${fmt(r.range_from)}</td>
                    <td class="px-3 py-2 whitespace-nowrap text-gray-800 dark:text-gray-100">${r.range_to == null || r.range_to === '' ? 'and above' : fmt(r.range_to)}</td>
                    <td class="px-3 py-2 whitespace-nowrap text-gray-800 dark:text-gray-100">${fmt(r.fixed_tax)}</td>
                    <td class="px-3 py-2 whitespace-nowrap font-medium text-gray-900 dark:text-gray-50">${fmtRate(r.rate)}</td>
                    <td class="px-3 py-2 whitespace-nowrap text-gray-800 dark:text-gray-100">${fmtDate(r.effective_date)}</td>
                    <td class="px-3 py-2 whitespace-nowrap text-gray-800 dark:text-gray-100">${fmtDate(r.end_date)}</td>
                    <td class="px-3 py-2 whitespace-nowrap">
                        ${r.is_active
                            ? '<span class="text-green-600 dark:text-green-400 font-medium">Yes</span>'
                            : '<span class="text-red-600 dark:text-red-400 font-medium">No</span>'}
                    </td>
                    <td class="px-3 py-2 whitespace-nowrap">
                        <div class="flex items-center gap-1.5">
                            <button type="button"
                                class="tax-edit-btn px-2 py-1 rounded-md
                                       bg-blue-600 text-white text-xs font-medium
                                       hover:bg-blue-700 dark:bg-blue-500 dark:hover:bg-blue-400
                                       focus:outline-none focus:ring-2 focus:ring-blue-400
                                       cursor-pointer transition-colors"
                                data-id="${r.id ?? ''}">Edit</button>
                            <button type="button"
                                class="tax-delete-btn px-2 py-1 rounded-md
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
        const el = get('taxRowCount');
        if (!el) return;
        el.textContent = (total != null && shown !== total)
            ? `${shown} / ${total} rows`
            : `${shown} rows`;
    }

    function taxFields() {
        return [
            {
                key: 'pay_frequency', label: 'Pay Frequency', type: 'select', required: true,
                default: filterFrequency === 'all' ? 'semi_monthly' : filterFrequency,
                options: FREQUENCIES,
            },
            { key: 'range_from',     label: 'Range From (Taxable Pay)',        type: 'number', required: true, min: 0, step: '0.01' },
            { key: 'range_to',       label: 'Range To (blank = no limit)',     type: 'number', min: 0, step: '0.01' },
            { key: 'fixed_tax',      label: 'Fixed Tax (Additional)',          type: 'number', required: true, min: 0, step: '0.01', default: 0 },
            { key: 'rate',           label: 'Rate on Excess (0.15 = 15%)',     type: 'number', required: true, min: 0, max: 1, step: '0.0001' },
            { key: 'effective_date', label: 'Effective Date',                  type: 'date',   required: true },
            { key: 'end_date',       label: 'End Date',                        type: 'date' },
            { key: 'is_active',      label: 'Active',                          type: 'checkbox', default: true },
        ];
    }

    function taxValidate(p) {
        const errs = [];
        if (p.range_to != null && p.range_to !== '' && p.range_from != null && p.range_from !== ''
            && Number(p.range_to) < Number(p.range_from))
            errs.push('Range To must be ≥ Range From.');
        if (p.rate != null && p.rate !== '' && Number(p.rate) > 1)
            errs.push('Rate must be a decimal (0.15 = 15%), not more than 1.');
        if (p.end_date && p.effective_date && p.end_date < p.effective_date)
            errs.push('End Date must be ≥ Effective Date.');
        return errs;
    }

    async function handleAddBracket() {
        await openAddBracketModal({
            type: 'tax',
            label: 'Tax Rate',
            fields: taxFields(),
            validate: taxValidate,
            onSaved: loadTable,
        });
    }

    async function handleEditRow(id) {
        const row = allRows.find(r => String(r.id) === String(id));
        if (!row) {
            console.warn('[Tax] edit: row not found for id', id);
            return;
        }

        await openAddBracketModal({
            type: 'tax',
            label: 'Tax Rate',
            mode: 'edit',
            id,
            initialData: row,
            fields: taxFields(),
            validate: taxValidate,
            onSaved: loadTable,
        });
    }

    async function handleDeleteRow(id) {
        const row = allRows.find(r => String(r.id) === String(id));
        if (!row) {
            console.warn('[Tax] delete: row not found for id', id);
            return;
        }

        const label = `${frequencyLabel(row.pay_frequency)} tax bracket`;
        const range = `${fmt(row.range_from)} – ${row.range_to == null || row.range_to === '' ? 'and above' : fmt(row.range_to)}`;

        const result = await confirmDelete({
            title: 'Delete Tax Bracket?',
            html: `
                <div class="text-left space-y-2 text-sm
                            text-gray-700 dark:text-gray-100">
                    <div class="font-semibold">${escapeHtml(label)}</div>
                    <div class="space-y-1">
                        <div>Range:
                            <code class="px-1.5 py-0.5 rounded
                                         bg-gray-100 dark:bg-gray-700
                                         text-gray-800 dark:text-gray-100
                                         text-xs">${escapeHtml(range)}</code>
                        </div>
                        <div>Fixed Tax: <strong>${escapeHtml(fmt(row.fixed_tax))}</strong> &middot;
                             Rate: <strong>${escapeHtml(fmtRate(row.rate))}</strong>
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
            await contributionService.deleteRow('tax', id);

            allRows = allRows.filter(r => String(r.id) !== String(id));
            refresh();

            await showSaveToast(`${label} (${range}) deleted.`);
        } catch (e) {
            console.error('[Tax] delete failed:', e);
            await showSaveError(e, 'Delete failed');
        }
    }

    function mount() {
        loadTable();

        get('taxAddBracketButton')?.addEventListener('click', handleAddBracket);

        get('taxFrequencyFilter')?.addEventListener('change', (e) => {
            filterFrequency = e.target.value || 'all';
            refresh();
        });

        const tbody = get('taxTableBody');
        if (tbody) {
            tbody.addEventListener('click', (e) => {
                const editBtn = e.target.closest('.tax-edit-btn');
                if (editBtn) {
                    const id = editBtn.dataset.id;
                    if (id) handleEditRow(id);
                    return;
                }
                const delBtn = e.target.closest('.tax-delete-btn');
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

function frequencyLabel(value) {
    return FREQUENCIES.find(f => f.value === value)?.label ?? (value || '');
}

function num(v) {
    if (v == null || v === '') return 0;
    const n = Number(v);
    return Number.isFinite(n) ? n : 0;
}

function fmt(v) {
    if (v == null || v === '') return '0.00';
    const n = Number(v);
    return Number.isFinite(n)
        ? n.toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 })
        : '0.00';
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

function escapeHtml(s) {
    return String(s ?? '').replace(/[&<>"']/g, c => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
    }[c]));
}