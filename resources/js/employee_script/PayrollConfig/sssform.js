// sss-form.js
import { contributionService } from './contributionservice.js';
import {
    openAddBracketModal,
    showSaveToast,
    showSaveError,
    swalTheme,            // ✅ i-export ito mula sa addmodal.js
} from './addmodal.js';
import Swal from 'sweetalert2';

export function createSssForm({ panel, get }) {
    let allRows = [];

    function render() {
        return `
            <div class="space-y-4">
                <div class="flex items-center justify-between gap-3 flex-wrap">
                    <div class="flex items-center gap-3">
                        <h4 class="text-base font-semibold text-gray-800 dark:text-gray-100">SSS Contribution Table</h4>
                        <span id="sssRowCount"
                              class="text-xs px-2 py-0.5 rounded-full bg-gray-100 dark:bg-gray-700 text-gray-600 dark:text-gray-200">
                            0 rows
                        </span>
                    </div>
                    <div class="flex items-center gap-2">
                        <input type="text" id="sssSearchInput" placeholder="Search bracket / wage..."
                            class="px-3 py-1.5 text-sm rounded-lg border
                                   border-gray-300 dark:border-gray-600
                                   bg-white dark:bg-gray-700
                                   text-gray-800 dark:text-gray-100
                                   placeholder-gray-400 dark:placeholder-gray-400
                                   focus:outline-none focus:ring-2 focus:ring-green-500
                                   dark:focus:ring-green-400
                                   w-56" />
                        <button type="button" id="sssReloadButton"
                            class="px-3 py-1.5 rounded-lg bg-gray-600 text-white text-sm font-medium
                                   hover:bg-gray-700 dark:bg-gray-600 dark:hover:bg-gray-500
                                   focus:outline-none focus:ring-2 focus:ring-gray-400
                                   dark:focus:ring-gray-500
                                   cursor-pointer transition-colors">
                            Reload
                        </button>
                        <button type="button" id="sssAddBracketButton"
                            class="px-3 py-1.5 rounded-lg bg-green-600 text-white text-sm font-medium
                                   hover:bg-green-700 dark:bg-green-600 dark:hover:bg-green-500
                                   focus:outline-none focus:ring-2 focus:ring-green-400
                                   cursor-pointer transition-colors">
                            + Add Bracket
                        </button>
                    </div>
                </div>
                <div class="border border-gray-200 dark:border-gray-600 rounded-lg overflow-hidden">
                    <div class="w-full max-w-full min-w-0 overflow-x-auto overflow-y-auto max-h-[450px]
                                scrollbar-thin scrollbar-thumb-gray-300 scrollbar-track-gray-100
                                dark:scrollbar-thumb-gray-600 dark:scrollbar-track-gray-800">
                        <table class="w-full min-w-[2320px] text-sm">
                            <thead class="bg-gray-50 dark:bg-gray-700 sticky top-0 z-10">
                                <tr>
                                    ${th('Min Wage', 110)}
                                    ${th('Max Wage', 110)}
                                    ${th('Credit', 100)}
                                    ${th('EC Share', 100)}
                                    ${th('ER Share', 110)}
                                    ${th('EE Share', 110)}
                                    ${th('Med ER', 100)}
                                    ${th('ER Total', 110)}
                                    ${th('Med EE', 100)}
                                    ${th('EE Total', 110)}
                                    ${th('Grand Total', 120)}
                                    ${th('Bracket', 100)}
                                    ${th('Effective Date', 130)}
                                    ${th('End Date', 130)}
                                    ${th('Active', 90)}
                                    ${th('Created', 160)}
                                    ${th('Actions', 120)}
                                </tr>
                            </thead>
                            <tbody id="sssTableBody" class="bg-white dark:bg-gray-900">
                                <tr>
                                    <td colspan="17" class="px-3 py-8 text-center text-gray-500 dark:text-gray-400">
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
        const tbody = get('sssTableBody');
        if (!tbody) return;

        tbody.innerHTML = `
            <tr>
                <td colspan="17" class="px-3 py-8 text-center text-gray-500 dark:text-gray-400">
                    Loading...
                </td>
            </tr>`;

        try {
            const resp = await contributionService.fetchTable('sss');
            const rows = Array.isArray(resp) ? resp : (resp?.data ?? []);
            allRows = rows;

            updateCount(rows.length);
            renderRows(allRows);

            if (rows.length === 0) {
                tbody.innerHTML = `
                    <tr>
                        <td colspan="17" class="px-3 py-8 text-center text-gray-500 dark:text-gray-400">
                            No data available
                        </td>
                    </tr>`;
            }
        } catch (e) {
            console.error('[SSS] loadTable failed:', e);
            tbody.innerHTML = `
                <tr>
                    <td colspan="17" class="px-3 py-8 text-center text-red-500 dark:text-red-400">
                        Failed to load: ${escapeHtml(e.message)}
                    </td>
                </tr>`;
            updateCount(0);
        }
    }

    function renderRows(rows) {
        const tbody = get('sssTableBody');
        if (!tbody) return;

        if (!rows.length) {
            tbody.innerHTML = `
                <tr>
                    <td colspan="17" class="px-3 py-8 text-center text-gray-500 dark:text-gray-400">
                        No matching data
                    </td>
                </tr>`;
            return;
        }

        tbody.innerHTML = rows.map((r, i) => {
            const ec       = num(r.ec_share);
            const erShare  = num(r.er_share);
            const eeShare  = num(r.ee_share);
            const erTotal  = r.er_total  != null ? num(r.er_total)  : erShare + ec;
            const eeTotal  = r.ee_total  != null ? num(r.ee_total)  : eeShare;
            const grand    = r.grand_total != null ? num(r.grand_total) : erTotal + eeTotal;
            const medEr    = r.med_er != null ? num(r.med_er) : erShare;
            const medEe    = r.med_ee != null ? num(r.med_ee) : eeShare;

            // ✅ Solid dark zebra colors (no opacity) para predictable sa dark mode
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
                    <td class="px-3 py-2 whitespace-nowrap text-gray-800 dark:text-gray-100">${fmt(r.credit)}</td>
                    <td class="px-3 py-2 whitespace-nowrap text-gray-800 dark:text-gray-100">${fmt(ec)}</td>
                    <td class="px-3 py-2 whitespace-nowrap text-gray-800 dark:text-gray-100">${fmt(erShare)}</td>
                    <td class="px-3 py-2 whitespace-nowrap text-gray-800 dark:text-gray-100">${fmt(eeShare)}</td>
                    <td class="px-3 py-2 whitespace-nowrap text-gray-800 dark:text-gray-100">${fmt(medEr)}</td>
                    <td class="px-3 py-2 whitespace-nowrap font-medium text-gray-900 dark:text-gray-50">${fmt(erTotal)}</td>
                    <td class="px-3 py-2 whitespace-nowrap text-gray-800 dark:text-gray-100">${fmt(medEe)}</td>
                    <td class="px-3 py-2 whitespace-nowrap font-medium text-gray-900 dark:text-gray-50">${fmt(eeTotal)}</td>
                    <td class="px-3 py-2 whitespace-nowrap font-semibold text-green-700 dark:text-green-400">${fmt(grand)}</td>
                    <td class="px-3 py-2 whitespace-nowrap text-gray-800 dark:text-gray-100">${r.bracket ?? ''}</td>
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
                                class="sss-edit-btn px-2 py-1 rounded-md
                                       bg-blue-600 text-white text-xs font-medium
                                       hover:bg-blue-700
                                       dark:bg-blue-500 dark:hover:bg-blue-400
                                       focus:outline-none focus:ring-2 focus:ring-blue-400
                                       cursor-pointer transition-colors"
                                data-id="${r.id ?? ''}">
                                Edit
                            </button>
                            <button type="button"
                                class="sss-delete-btn px-2 py-1 rounded-md
                                       bg-red-600 text-white text-xs font-medium
                                       hover:bg-red-700
                                       dark:bg-red-500 dark:hover:bg-red-400
                                       focus:outline-none focus:ring-2 focus:ring-red-400
                                       cursor-pointer transition-colors"
                                data-id="${r.id ?? ''}">
                                Del
                            </button>
                        </div>
                    </td>
                </tr>
            `;
        }).join('');
    }

    function filterRows(term) {
        const q = (term || '').trim().toLowerCase();
        if (!q) { renderRows(allRows); updateCount(allRows.length); return; }

        const filtered = allRows.filter(r => {
            const hay = [r.bracket, r.min_wage, r.max_wage, r.credit, r.effective_date]
                .filter(Boolean).join(' ').toLowerCase();
            return hay.includes(q);
        });

        renderRows(filtered);
        updateCount(filtered.length, allRows.length);
    }

    function updateCount(shown, total) {
        const el = get('sssRowCount');
        if (!el) return;
        el.textContent = (total != null && shown !== total)
            ? `${shown} / ${total} rows`
            : `${shown} rows`;
    }

    /* ---------- field definitions ---------- */
    function sssFields() {
        return [
            { key: 'min_wage',       label: 'Min Wage',       type: 'number', required: true, min: 0, step: '0.01' },
            { key: 'max_wage',       label: 'Max Wage',       type: 'number', required: true, min: 0, step: '0.01' },
            { key: 'credit',         label: 'Credit (MSC)',   type: 'number', step: '0.01', min: 0 },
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
        ];
    }

    function sssValidate(p) {
        const errs = [];
        if (p.max_wage != null && p.min_wage != null && Number(p.max_wage) < Number(p.min_wage))
            errs.push('Max Wage must be ≥ Min Wage.');
        if (p.end_date && p.effective_date && p.end_date < p.effective_date)
            errs.push('End Date must be ≥ Effective Date.');
        return errs;
    }

    async function handleAddBracket() {
        await openAddBracketModal({
            type: 'sss',
            fields: sssFields(),
            validate: sssValidate,
            onSaved: loadTable,
        });
    }

    async function handleEditRow(id) {
        const row = allRows.find(r => String(r.id) === String(id));
        if (!row) {
            console.warn('[SSS] edit: row not found for id', id);
            return;
        }

        await openAddBracketModal({
            type: 'sss',
            mode: 'edit',
            id,
            initialData: row,
            fields: sssFields(),
            validate: sssValidate,
            onSaved: loadTable,
        });
    }

    async function handleDeleteRow(id) {
        const row = allRows.find(r => String(r.id) === String(id));
        if (!row) {
            console.warn('[SSS] delete: row not found for id', id);
            return;
        }

        // ✅ Label: "Bracket 5" kapag may bracket, otherwise "SSS row #12"
        const bracketLabel = row.bracket
            ? `Bracket ${row.bracket}`
            : `SSS row #${id}`;
        const wageRange = `${fmt(row.min_wage)} – ${fmt(row.max_wage)}`;

        // ✅ Dark-mode aware confirm dialog
        const confirmResult = await Swal.fire({
            icon: 'warning',
            title: 'Delete SSS Bracket?',
            html: `
                <div class="text-left space-y-2 text-sm
                            text-gray-700 dark:text-gray-100">
                    <div class="font-semibold">${escapeHtml(bracketLabel)}</div>
                    <div>
                        Wage range:
                        <code class="px-1.5 py-0.5 rounded
                                     bg-gray-100 dark:bg-gray-700
                                     text-gray-800 dark:text-gray-100
                                     text-xs">${escapeHtml(wageRange)}</code>
                    </div>
                    <div class="text-red-600 dark:text-red-400 mt-3">
                        This action cannot be undone.
                    </div>
                </div>
            `,
            showCancelButton: true,
            confirmButtonText: 'Yes, delete it',
            cancelButtonText: 'Cancel',
            confirmButtonColor: '#dc2626',  // red-600
            cancelButtonColor: '#6b7280',   // gray-500
            reverseButtons: true,
            focusCancel: true,
            ...swalTheme(),                 // ✅ dark mode bg + text
        });

        if (!confirmResult.isConfirmed) return;

        try {
            await contributionService.deleteRow('sss', id);

            // Optimistic local update
            allRows = allRows.filter(r => String(r.id) !== String(id));
            renderRows(allRows);
            updateCount(allRows.length);

            await showSaveToast(`${bracketLabel} deleted.`);
        } catch (e) {
            console.error('[SSS] delete failed:', e);
            await showSaveError(e, 'Delete failed');
        }
    }

    function mount() {
        loadTable();

        get('sssAddBracketButton')?.addEventListener('click', handleAddBracket);
        get('sssReloadButton')?.addEventListener('click', loadTable);

        const search = get('sssSearchInput');
        if (search) {
            let timer;
            search.addEventListener('input', (e) => {
                clearTimeout(timer);
                timer = setTimeout(() => filterRows(e.target.value), 150);
            });
        }

        const tbody = get('sssTableBody');
        if (tbody) {
            tbody.addEventListener('click', (e) => {
                const editBtn = e.target.closest('.sss-edit-btn');
                if (editBtn) {
                    const id = editBtn.dataset.id;
                    if (id) handleEditRow(id);
                    return;
                }
                const delBtn = e.target.closest('.sss-delete-btn');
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