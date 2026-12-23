import { PAGE_SIZE } from './config.js';
import { state, isReady } from './state.js';

export const $ = (id) => document.getElementById(id);

const esc = (v) => String(v ?? '').replace(/[&<>"']/g, (c) => `&#${c.charCodeAt(0)};`);
const peso = (v) => v === undefined ? '—' : '₱' + Number(v).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

export function notify(message, isError = false) {
    const el = $('batchMessage');
    el.textContent = message;
    el.className = `mb-4 rounded-lg px-4 py-3 text-sm ${isError ? 'bg-red-50 text-red-700 dark:bg-red-900/30 dark:text-red-300' : 'bg-green-50 text-green-700 dark:bg-green-900/30 dark:text-green-300'}`;
}

function status(r) {
    if (r.saved) return ['Saved', 'text-green-600'];
    if (r.errors.length) return [r.errors.join(' '), 'text-red-600'];
    if (r.done) return ['Done', 'text-gray-500'];
    if (!state.uploaded) return ['Pending', 'text-amber-600'];
    if (r.warnings?.length) return [r.warnings.join(' '), 'text-amber-600'];
    return r.net === undefined ? ['Computing…', 'text-gray-500'] : ['Ready', 'text-green-600'];
}

function filtered() {
    const q = state.search.toLowerCase();
    return state.rows.filter((r) =>
        `${r.name} ${r.employee_num}`.toLowerCase().includes(q) &&
        (state.filter === 'all' || (state.filter === 'error' ? r.errors.length : isReady(r))));
}

export function render() {
    const list = filtered();
    const pages = Math.max(1, Math.ceil(list.length / PAGE_SIZE));
    state.page = Math.min(state.page, pages);
    const slice = list.slice((state.page - 1) * PAGE_SIZE, state.page * PAGE_SIZE);

    // Mga column na may laman lang ang ipinapakita.
    const cols = state.columns.filter((c) => state.rows.some((r) => r.inputs?.[c.key] !== undefined));
    if (state.rows.some((r) => r.inputs?.other_deductions)) cols.push({ key: 'other_deductions', label: 'Other Deductions' });

    const cell = (r, c) => {
        const v = r.inputs?.[c.key];
        if (v === undefined) return '';
        if (Array.isArray(v)) return esc(v.map((d) => `${d.type} ${peso(d.amount)}`).join(', '));
        return typeof v === 'boolean' ? (v ? 'Y' : 'N') : v;
    };
    const th = (t, extra = '') => `<th class="whitespace-nowrap px-3 py-3 font-semibold ${extra}">${esc(t)}</th>`;
    const td = (v, extra = '') => `<td class="whitespace-nowrap px-3 py-2 ${extra}">${v}</td>`;
    const sticky = 'sticky left-0 bg-white dark:bg-gray-800';
    const totals = state.uploaded ? ['Gross Pay', 'Deductions', 'Net Pay'] : [];

    $('batchHead').innerHTML = `<tr>${th('Employee', 'sticky left-0 bg-gray-50 dark:bg-gray-900')}
        ${cols.map((c) => th(c.label, 'text-right')).join('')}${totals.map((t) => th(t, 'text-right')).join('')}${th('Status')}</tr>`;

    $('batchBody').innerHTML = slice.map((r) => {
        const [text, color] = status(r);
        return `<tr>
            ${td(`<div class="font-medium">${esc(r.name)}</div><div class="text-xs text-gray-400">${esc(r.employee_num)}</div>`, sticky)}
            ${cols.map((c) => td(cell(r, c), 'text-right tabular-nums')).join('')}
            ${totals.length ? [r.gross, r.deductions, r.net].map((v) => td(peso(v), 'text-right font-semibold tabular-nums')).join('') : ''}
            <td class="min-w-48 px-3 py-2 text-xs ${color}">${esc(text)}</td></tr>`;
    }).join('') || `<tr><td class="px-4 py-10 text-center text-gray-400" colspan="50">${state.periodId ? 'No matching employees' : 'Select a client and cutoff'}</td></tr>`;

    const ready = state.rows.filter(isReady);
    $('batchPageInfo').textContent = `${list.length} employees, page ${state.page} of ${pages}`;
    $('batchPrev').disabled = state.page <= 1;
    $('batchNext').disabled = state.page >= pages;

    $('batchSummary').textContent = state.uploaded
        ? `${ready.length} ready, ${state.rows.filter((r) => r.errors.length).length} may error. Total net: ${peso(ready.reduce((s, r) => s + r.net, 0))}`
        : '';

    $('batchClient').disabled = state.busy;
    $('batchCutoff').disabled = state.busy || !state.clientId;
    $('batchDownload').disabled = state.busy || !state.periodId;
    $('batchImport').disabled = state.busy || !state.periodId || state.closed;
    $('batchSave').disabled = state.busy || state.closed || !ready.length;
    $('batchSave').querySelector('span').textContent = `Save Payroll (${ready.length})`;
}