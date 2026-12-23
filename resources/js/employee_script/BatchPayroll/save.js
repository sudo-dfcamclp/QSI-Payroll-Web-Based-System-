import { request } from './api.js';
import { ENDPOINTS, SAVE_CHUNK } from './config.js';
import { state, context, isReady } from './state.js';
import { render } from './payrollbatchform.js';
import { loading, result } from './swal.js';

export async function savePayroll() {
    const ready = state.rows.filter(isReady);
    state.busy = true;
    render();
    let saved = 0;

    try {
        for (let i = 0; i < ready.length; i += SAVE_CHUNK) {
            const chunk = ready.slice(i, i + SAVE_CHUNK);
            loading(`Saving ${i + chunk.length} of ${ready.length}… Huwag isara ang page.`);
            const { data } = await request(ENDPOINTS.save, {
                body: { ...context(), rows: chunk.map(({ emp_id, inputs }) => ({ emp_id, inputs })) },
            });
            data.forEach((res) => {
                const row = chunk.find((r) => r.emp_id === res.emp_id);
                if (res.saved) {
                    row.saved = true;
                    saved++;
                } else {
                    row.errors = [res.message];
                }
            });
            render();
        }
        result(saved < ready.length ? 'warning' : 'success', `Saved ${saved} of ${ready.length}`,
            saved < ready.length ? 'Tingnan ang "May error" filter.' : '');
    } catch (e) {
        result('error', 'Save stopped', `${e.message} Saved: ${saved}. Puwedeng i-click ulit ang Save.`);
    } finally {
        state.busy = false;
        render();
    }
}