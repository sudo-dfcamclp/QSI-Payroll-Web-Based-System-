import { request } from './api.js';
import { ENDPOINTS, COMPUTE_CHUNK } from './config.js';
import { state, context, isReady } from './state.js';
import { render } from './payrollbatchform.js';
import { askMapping } from './mapping.js';
import { loading, close, result, toast } from './swal.js';

// Paulit-ulit hanggang may rows na (template) o tapos na ang mapping.
async function readRows(file, extra = {}) {
    const body = new FormData();
    body.append('file', file);
    Object.entries({ ...context(), ...extra }).forEach(([k, v]) => body.append(k, v));

    loading('Reading file…');
    const response = await request(ENDPOINTS.upload, { body });
    if (response.data) return response.data;

    close(); // matatakpan ng mapping dialog ang Swal
    const choice = await askMapping(response.mapping);
    if (!choice) return null;
    const { reload, ...next } = choice;
    return readRows(file, next);
}

export async function uploadFile(file) {
    state.busy = true;
    render();

    try {
        const data = await readRows(file);
        if (!data) return toast('Upload cancelled.');
        Object.assign(state, { rows: data, uploaded: true, page: 1 });

        const valid = data.filter((r) => !r.errors.length && !r.done);
        for (let i = 0; i < valid.length; i += COMPUTE_CHUNK) {
            const chunk = valid.slice(i, i + COMPUTE_CHUNK);
            loading(`Computing ${i + chunk.length} of ${valid.length}…`);
            const result = await request(ENDPOINTS.compute, {
                body: { ...context(), rows: chunk.map(({ emp_id, inputs }) => ({ emp_id, inputs })) },
            });
            result.data.forEach((res) => {
                const row = chunk.find((r) => r.emp_id === res.emp_id);
                Object.assign(row, res);
                if (row.expected != null && row.gross !== undefined && Math.abs(row.gross - row.expected) > 0.01) {
                    row.warnings = [...row.warnings, `Iba sa expected gross (${row.expected}).`];
                }
            });
            render();
        }
        const errors = state.rows.filter((r) => r.errors.length).length;
        result(errors ? 'warning' : 'success', 'Preview ready',
            `${state.rows.filter(isReady).length} ready, ${errors} may error. I-review bago mag-save.`);
    } catch (e) {
        result('error', 'Upload failed', e.message);
    } finally {
        state.busy = false;
        render();
    }
}