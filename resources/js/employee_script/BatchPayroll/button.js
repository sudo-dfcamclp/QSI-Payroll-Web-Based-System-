import { url, ENDPOINTS } from './config.js';
import { state, context, isReady } from './state.js';
import { $, render } from './payrollbatchform.js';
import { loadClients, selectClient, selectCutoff } from './selection.js';
import { uploadFile } from './upload.js';
import { savePayroll } from './save.js';
import { confirmSave, toast } from './swal.js';

let guarded = false;

export function bindButtons() {
    let timer;
    $('batchClientSearch').addEventListener('input', (e) => {
        clearTimeout(timer);
        timer = setTimeout(() => loadClients(e.target.value.trim()), 300);
    });
    $('batchClient').addEventListener('change', (e) => selectClient(e.target.value));
    $('batchCutoff').addEventListener('change', selectCutoff);

    $('batchDownload').addEventListener('click', () => {
        toast('Preparing template…');
        window.location.href = url(ENDPOINTS.template, {
            ...context(), include_done: $('batchIncludeDone').checked ? 1 : 0,
        });
    });

    $('batchImport').addEventListener('click', () => $('batchFile').click());
    $('batchFile').addEventListener('change', (e) => {
        const file = e.target.files[0];
        e.target.value = '';
        if (file) uploadFile(file);
    });

    $('batchSave').addEventListener('click', async () => {
        if (await confirmSave(state.rows.filter(isReady).length)) savePayroll();
    });

    $('batchSearch').addEventListener('input', (e) => { state.search = e.target.value; state.page = 1; render(); });
    $('batchFilter').addEventListener('change', (e) => { state.filter = e.target.value; state.page = 1; render(); });
    $('batchPrev').addEventListener('click', () => { state.page--; render(); });
    $('batchNext').addEventListener('click', () => { state.page++; render(); });

    // Isang beses lang, kahit ilang beses buksan ang tab.
    if (!guarded) {
        guarded = true;
        window.addEventListener('beforeunload', (e) => {
            if (state.busy || (state.uploaded && state.rows.some(isReady))) e.preventDefault();
        });
    }
}