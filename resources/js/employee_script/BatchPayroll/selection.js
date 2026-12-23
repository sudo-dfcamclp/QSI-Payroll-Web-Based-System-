import { request } from './api.js';
import { ENDPOINTS } from './config.js';
import { state, context, resetRows } from './state.js';
import { $, render, notify } from './payrollbatchform.js';

const date = (v) => new Date(v).toLocaleDateString('en-PH', { month: 'short', day: '2-digit', year: 'numeric' });

function fill(select, placeholder, options) {
    select.replaceChildren(new Option(placeholder, ''), ...options);
}

export async function loadClients(search = '') {
    try {
        const { data } = await request(ENDPOINTS.clients, { params: { search, per_page: 100 } });
        fill($('batchClient'), 'Select client', data.map((c) => new Option(`${c.client_id} - ${c.client_name}`, c.client_id)));
        $('batchClient').value = state.clientId;
    } catch (e) {
        notify(e.message, true);
    }
}

export async function selectClient(id) {
    Object.assign(state, { clientId: id, periodId: '', closed: false });
    resetRows();
    fill($('batchCutoff'), 'Select cutoff', []);
    render();
    if (!id) return;

    try {
        const { data } = await request(ENDPOINTS.cutoffs, { params: { client_id: id } });
        if (state.clientId !== id) return;
        fill($('batchCutoff'), 'Select cutoff', data.filter((p) => p.client_id !== null).map((p) => {
            const option = new Option(`${date(p.start_date)} - ${date(p.end_date)}${Number(p.status) === 1 ? ' (Closed)' : ''}`, p.period_id);
            option.dataset.closed = Number(p.status);
            return option;
        }));
    } catch (e) {
        notify(e.message, true);
    }
}

export async function selectCutoff() {
    const option = $('batchCutoff').selectedOptions[0];
    state.periodId = option.value;
    state.closed = option.dataset.closed === '1';
    resetRows();
    render();
    if (state.periodId) await loadEmployees();
}

export async function loadEmployees() {
    state.busy = true;
    render();
    try {
        const { data, columns } = await request(ENDPOINTS.employees, { params: context() });
        resetRows();
        state.columns = columns;
        state.rows = data.map((e) => ({ ...e, errors: [] }));
    } catch (e) {
        notify(e.message, true);
    } finally {
        state.busy = false;
        render();
    }
}