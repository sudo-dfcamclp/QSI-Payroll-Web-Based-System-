// resources/js/employee_script/EmployeeBatch/importform.js
//
// Employee Batch Import — SweetAlert2 client selection + file upload + import.

import Swal from 'sweetalert2';
import { API } from './config.js';
import permissionManager from '../../components/permission-manager.js';

function isDark() {
    return document.documentElement.classList.contains('dark');
}

function swalTheme() {
    const dark = isDark();
    return {
        background: dark ? '#1f2937' : '#ffffff',
        color: dark ? '#f3f4f6' : '#1f2937',
    };
}

export function createEmployeeBatchImport({ panel, get }) {

    let fileInput = null;
    let fileNameEl = null;
    let uploadBtn = null;
    let templateBtn = null;
    let statusEl = null;
    let resultEl = null;
    let selectedFile = null;
    let clientsCache = null; // Cache ang client list para hindi ulit fetch

    // ---------------------------------------------------------
    // RENDER
    // ---------------------------------------------------------
    function render() {
        return `
            <div class="w-full min-h-80">

                <h4 class="text-base font-semibold text-gray-800 dark:text-gray-100">
                    Employee Import
                </h4>

                <p class="mt-2 text-sm text-gray-500 dark:text-gray-400">
                    Import employee records using the prepared template. The template
                    comes with <b>pre-filled Client IDs</b> so you don't need to type them.
                </p>

                <!-- Upload Card -->
                <div class="mt-5 rounded-xl border-2 border-dashed border-gray-300 dark:border-gray-600 bg-gray-50 dark:bg-gray-800/50 p-6 text-center">

                    <div class="mx-auto w-12 h-12 rounded-full bg-blue-100 dark:bg-blue-900/30 flex items-center justify-center mb-3">
                        <i class="fa-solid fa-file-arrow-up text-blue-600 dark:text-blue-400 text-xl"></i>
                    </div>

                    <p class="text-sm font-medium text-gray-700 dark:text-gray-200">
                        Choose a file to import
                    </p>
                    <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                        Max 10MB. Headers must match the template.
                    </p>

                    <div class="mt-4 flex items-center justify-center gap-2">
                        <label for="eb-import-file"
                               class="inline-flex items-center gap-2 px-4 py-2 rounded-lg bg-blue-600 text-white text-sm font-medium
                                      hover:bg-blue-700 transition-colors cursor-pointer">
                            <i class="fa-solid fa-folder-open text-xs"></i>
                            Choose File
                        </label>
                        <input id="eb-import-file" type="file" accept=".xlsx,.xls,.csv" class="hidden">
                    </div>

                    <p id="eb-import-filename" class="mt-3 text-xs text-gray-600 dark:text-gray-300 font-medium">
                        No file chosen.
                    </p>
                </div>

                <!-- Action buttons -->
                <div class="mt-4 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                    <button type="button" id="eb-import-template"
                            class="inline-flex items-center gap-2 px-4 py-2 rounded-lg border border-gray-300 dark:border-gray-600
                                   text-sm font-medium text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-800 transition-colors cursor-pointer">
                        <i class="fa-solid fa-download text-xs"></i>
                        Download Template
                    </button>

                    <button type="button" id="eb-import-upload" disabled
                            class="inline-flex items-center gap-2 px-5 py-2.5 rounded-lg bg-green-600 text-white text-sm font-medium
                                   hover:bg-green-700 disabled:bg-gray-300 disabled:text-gray-500 disabled:cursor-not-allowed
                                   dark:disabled:bg-gray-600 dark:disabled:text-gray-400 transition-colors cursor-pointer">
                        <i class="fa-solid fa-upload text-xs"></i>
                        Import File
                    </button>
                </div>

                <!-- Status / result -->
                <p id="eb-import-status" class="mt-3 text-sm text-gray-500 dark:text-gray-400"></p>

                <div id="eb-import-result" class="mt-3"></div>

            </div>
        `;
    }

    // ---------------------------------------------------------
    // MOUNT
    // ---------------------------------------------------------
    function mount() {
        fileInput  = get('eb-import-file');
        fileNameEl = get('eb-import-filename');
        uploadBtn  = get('eb-import-upload');
        templateBtn= get('eb-import-template');
        statusEl   = get('eb-import-status');
        resultEl   = get('eb-import-result');

        if (!fileInput || !uploadBtn) {
            console.warn('[Employee Batch Import] Required elements not found.');
            return;
        }

        fileInput.addEventListener('change', () => {
            selectedFile = fileInput.files?.[0] || null;

            if (selectedFile) {
                fileNameEl.textContent = selectedFile.name + ' (' + Math.round(selectedFile.size / 1024) + ' KB)';
                fileNameEl.classList.remove('text-gray-500');
                fileNameEl.classList.add('text-blue-600', 'dark:text-blue-400');
                uploadBtn.disabled = false;
            } else {
                fileNameEl.textContent = 'No file chosen.';
                uploadBtn.disabled = true;
            }
        });

        uploadBtn.addEventListener('click', doImport);
        templateBtn?.addEventListener('click', openTemplateModal);
    }

    // ---------------------------------------------------------
    // LOAD CLIENTS (cached)
    // ---------------------------------------------------------
    async function loadClients() {
        if (clientsCache) return clientsCache;

        const res = await fetch(API.clients, {
            credentials: 'same-origin',
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        });

        if (!res.ok) throw new Error('Unable to load clients.');

        const data = await res.json();
        clientsCache = data.clients || [];
        return clientsCache;
    }

    // ---------------------------------------------------------
    // 🆕 TEMPLATE MODAL — SweetAlert2 client selection
    // ---------------------------------------------------------
    async function openTemplateModal() {
        if (!permissionManager.can('employee-batch.import')) {
            Swal.fire({
                icon: 'error',
                title: 'Access Denied',
                text: 'You do not have permission to download the import template.',
                confirmButtonColor: '#dc2626',
                ...swalTheme(),
            });
            return;
        }

        let clients = [];
        try {
            clients = await loadClients();
        } catch (err) {
            Swal.fire({
                icon: 'error',
                title: 'Unable to Load Clients',
                text: err.message,
                confirmButtonColor: '#dc2626',
                ...swalTheme(),
            });
            return;
        }

        if (!clients.length) {
            Swal.fire({
                icon: 'info',
                title: 'No Clients',
                text: 'There are no clients available. Please add a client first.',
                confirmButtonColor: '#16a34a',
                ...swalTheme(),
            });
            return;
        }

        // Build client list HTML
        const clientRows = clients.map(c => `
            <label class="cursor-pointer flex items-center gap-3 px-4 py-2.5 hover:bg-gray-50 dark:hover:bg-gray-600 border-b border-gray-100 dark:border-gray-600 last:border-b-0 transition-colors">
                <input type="checkbox" class="tmpl-client-checkbox w-4 h-4 rounded cursor-pointer" value="${c.client_id}">
                <div class="min-w-0 flex-1">
                    <p class="text-sm font-medium text-gray-800 dark:text-gray-100 truncate">${escapeHtml(c.client_name)}</p>
                    <p class="text-xs text-gray-500 dark:text-gray-400">ID: ${c.client_id}</p>
                </div>
            </label>
        `).join('');

        const dark = isDark();

        const result = await Swal.fire({
            title: 'Download Import Template',
            html: `
                <div class="text-left">
                    <p class="text-sm text-gray-600 dark:text-gray-300 mb-3">
                        Select the client(s) to include. Only <b>active clients</b> are shown.
                        The template will have <b>Client IDs pre-filled</b> so you don't need to type them.
                    </p>

                    <div class="flex items-center justify-between mb-2">
                        <label class="flex items-center gap-2 text-sm font-medium text-gray-700 dark:text-gray-200 cursor-pointer">
                            <input type="checkbox" id="tmpl-select-all" class="w-4 h-4 rounded cursor-pointer">
                            <span>Select All Clients</span>
                        </label>
                        <span id="tmpl-count" class="text-xs text-gray-500 dark:text-gray-400">0 selected</span>
                    </div>

                    <div class="border border-gray-200 dark:border-gray-600 rounded-lg max-h-[50vh] overflow-y-auto bg-white dark:bg-gray-700">
                        ${clientRows}
                    </div>
                </div>
            `,
            width: 540,
            showCancelButton: true,
            confirmButtonText: 'Download Template',
            cancelButtonText: 'Cancel',
            confirmButtonColor: '#16a34a',
            cancelButtonColor: '#6b7280',
            focusConfirm: false,
            background: dark ? '#1f2937' : '#ffffff',
            color: dark ? '#f3f4f6' : '#1f2937',
            didOpen: popup => {
                const selectAll = popup.querySelector('#tmpl-select-all');
                const countEl = popup.querySelector('#tmpl-count');
                const checkboxes = popup.querySelectorAll('.tmpl-client-checkbox');

                const updateCount = () => {
                    const checked = popup.querySelectorAll('.tmpl-client-checkbox:checked');
                    countEl.textContent = `${checked.length} selected`;
                };

                selectAll?.addEventListener('change', () => {
                    checkboxes.forEach(cb => {
                        cb.checked = selectAll.checked;
                    });
                    updateCount();
                });

                checkboxes.forEach(cb => {
                    cb.addEventListener('change', () => {
                        const allChecked = Array.from(checkboxes).every(c => c.checked);
                        const anyChecked = Array.from(checkboxes).some(c => c.checked);
                        selectAll.checked = allChecked;
                        selectAll.indeterminate = anyChecked && !allChecked;
                        updateCount();
                    });
                });
            },
            preConfirm: () => {
                const popup = Swal.getPopup();
                const checked = popup.querySelectorAll('.tmpl-client-checkbox:checked');
                const ids = Array.from(checked).map(cb => Number(cb.value));

                if (!ids.length) {
                    Swal.showValidationMessage('Please select at least one client.');
                    return false;
                }
                return ids;
            },
        });

        if (!result.isConfirmed || !result.value) return;

        await downloadTemplate(result.value);
    }

    // ---------------------------------------------------------
    // DOWNLOAD TEMPLATE (with client IDs)
    // ---------------------------------------------------------
    async function downloadTemplate(clientIds) {
        const btn = templateBtn;
        const original = btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin text-xs"></i> Preparing...';

        try {
            const params = new URLSearchParams();
            clientIds.forEach(id => params.append('client_ids[]', id));

            const res = await fetch(`${API.importTemplate}?${params.toString()}`, {
                credentials: 'same-origin',
                headers: {
                    'Accept': 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                    'X-Requested-With': 'XMLHttpRequest',
                },
            });

            if (!res.ok) throw new Error('Unable to download template. HTTP ' + res.status);

            let name = 'employee-import-template.xlsx';
            const cd = res.headers.get('Content-Disposition') || '';
            const m = /filename\*?=(?:UTF-8'')?"?([^";]+)"?/i.exec(cd);
            if (m) name = decodeURIComponent(m[1]);

            const blob = await res.blob();
            const a = document.createElement('a');
            a.href = URL.createObjectURL(blob);
            a.download = name;
            document.body.appendChild(a);
            a.click();
            a.remove();
            setTimeout(() => URL.revokeObjectURL(a.href), 1000);

            setStatus(`Template downloaded. ${clientIds.length} client(s) included.`);
        } catch (err) {
            console.error('[Employee Batch Import] Template:', err);
            setStatus(err.message || 'Failed to download template.', true);
        } finally {
            btn.disabled = false;
            btn.innerHTML = original;
        }
    }

    // ---------------------------------------------------------
    // IMPORT
    // ---------------------------------------------------------
    async function doImport() {
        if (!permissionManager.can('employee-batch.import')) {
            Swal.fire({
                icon: 'error',
                title: 'Access Denied',
                text: 'You do not have permission to import employee batch.',
                confirmButtonColor: '#dc2626',
                ...swalTheme(),
            });
            return;
        }

        if (!selectedFile) {
            setStatus('Please choose a file first.', true);
            return;
        }

        const btn = uploadBtn;
        const original = btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin text-xs"></i> Importing...';

        setStatus('Uploading and importing...');
        resultEl.innerHTML = '';

        const progressSteps = [
            { pct: 10, delay: 0,    msg: 'Uploading file...' },
            { pct: 25, delay: 300,  msg: 'Reading spreadsheet...' },
            { pct: 50, delay: 800,  msg: 'Validating rows...' },
            { pct: 75, delay: 1400, msg: 'Inserting records...' },
            { pct: 90, delay: 2000, msg: 'Finalizing...' },
        ];

        Swal.fire({
            title: 'Importing Employee Batch...',
            html: renderProgressHtml(10, 'Uploading file...'),
            allowOutsideClick: false,
            allowEscapeKey: false,
            allowEnterKey: false,
            showConfirmButton: false,
            showCancelButton: false,
            ...swalTheme(),
        });

        const timers = progressSteps.map(step => setTimeout(() => {
            updateProgress(step.pct, step.msg);
        }, step.delay));

        const clearTimers = () => timers.forEach(clearTimeout);

        try {
            const formData = new FormData();
            formData.append('file', selectedFile);

            const res = await fetch(API.import, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
                },
                body: formData,
            });

            clearTimers();
            updateProgress(100, 'Done!');

            const data = await res.json().catch(() => ({}));

            await new Promise(r => setTimeout(r, 400));
            Swal.close();

            if (!res.ok || !data.success) {
                throw new Error(data.message || 'Import failed.');
            }

            setStatus(data.message || 'Import completed.');
            renderImportResult(data);

            // Reset file
            fileInput.value = '';
            selectedFile = null;
            fileNameEl.textContent = 'No file chosen.';
            fileNameEl.classList.remove('text-blue-600', 'dark:text-blue-400');
            fileNameEl.classList.add('text-gray-500');

            Swal.fire({
                icon: 'success',
                title: 'Import Complete',
                html: `
                    <div class="text-left text-sm space-y-1">
                        <p><b>Imported:</b> ${data.imported ?? 0}</p>
                        <p><b>Skipped:</b> ${data.skipped ?? 0}</p>
                        ${(data.errors || []).length ? `<p class="text-red-500 mt-2">See below for details.</p>` : ''}
                    </div>
                `,
                confirmButtonColor: '#16a34a',
                ...swalTheme(),
            });

        } catch (err) {
            clearTimers();
            Swal.close();
            console.error('[Employee Batch Import]', err);
            setStatus(err.message || 'Import failed.', true);
            resultEl.innerHTML = `
                <div class="rounded-lg border border-red-200 dark:border-red-800 bg-red-50 dark:bg-red-900/20 px-4 py-3 text-sm text-red-700 dark:text-red-300">
                    ${escapeHtml(err.message || 'Import failed.')}
                </div>
            `;
        } finally {
            btn.disabled = false;
            btn.innerHTML = original;
        }
    }

    // ---------------------------------------------------------
    // RESULT RENDER
    // ---------------------------------------------------------
    function renderImportResult(data) {
        if (!resultEl) return;

        const errors = data.errors || [];
        const imported = data.imported ?? 0;
        const skipped = data.skipped ?? 0;

        resultEl.innerHTML = `
            <div class="rounded-lg border border-gray-200 dark:border-gray-600 bg-white dark:bg-gray-800 overflow-hidden">
                <div class="grid grid-cols-2 divide-x divide-gray-200 dark:divide-gray-600">
                    <div class="p-3 text-center">
                        <p class="text-xs uppercase tracking-wide text-gray-500 dark:text-gray-400">Imported</p>
                        <p class="text-2xl font-bold text-green-600 dark:text-green-400">${imported}</p>
                    </div>
                    <div class="p-3 text-center">
                        <p class="text-xs uppercase tracking-wide text-gray-500 dark:text-gray-400">Skipped</p>
                        <p class="text-2xl font-bold text-orange-600 dark:text-orange-400">${skipped}</p>
                    </div>
                </div>
                ${errors.length ? `
                    <div class="border-t border-gray-200 dark:border-gray-600 p-3">
                        <p class="text-xs font-semibold text-red-600 dark:text-red-400 mb-2">
                            Errors / Skipped rows (${errors.length})
                        </p>
                        <ul class="text-xs text-gray-700 dark:text-gray-300 space-y-1 max-h-64 overflow-y-auto">
                            ${errors.map(e => `<li class="px-2 py-1 rounded bg-red-50 dark:bg-red-900/20">${escapeHtml(e)}</li>`).join('')}
                        </ul>
                    </div>
                ` : ''}
            </div>
        `;
    }

    // ---------------------------------------------------------
    // PROGRESS HELPERS
    // ---------------------------------------------------------
    function renderProgressHtml(percent, message) {
        const dark = isDark();
        const trackBg = dark ? '#374151' : '#e5e7eb';
        const barFrom = dark ? '#3b82f6' : '#2563eb';
        const barTo = dark ? '#60a5fa' : '#3b82f6';
        const textClr = dark ? '#9ca3af' : '#6b7280';

        return `
            <div style="text-align:left;width:100%;">
                <p id="ebProgressLabel" style="font-size:12px;margin-bottom:8px;color:${textClr};">${escapeHtml(message)}</p>
                <div style="width:100%;height:10px;border-radius:9999px;background:${trackBg};overflow:hidden;">
                    <div id="ebProgressBar" style="height:100%;width:${percent}%;border-radius:9999px;background:linear-gradient(90deg,${barFrom},${barTo});transition:width 0.25s ease;"></div>
                </div>
                <p id="ebProgressPercent" style="margin-top:8px;font-size:12px;font-weight:600;text-align:right;color:${dark ? '#e5e7eb' : '#374151'};">${percent}%</p>
            </div>
        `;
    }

    function updateProgress(percent, message) {
        const bar = document.getElementById('ebProgressBar');
        const pct = document.getElementById('ebProgressPercent');
        const lbl = document.getElementById('ebProgressLabel');
        if (bar) bar.style.width = `${percent}%`;
        if (pct) pct.textContent = `${percent}%`;
        if (lbl && message) lbl.textContent = message;
    }

    function setStatus(text, isError = false) {
        if (!statusEl) return;
        statusEl.textContent = text || '';
        statusEl.className = 'mt-3 text-sm ' + (isError
            ? 'text-red-600 dark:text-red-400'
            : 'text-gray-500 dark:text-gray-400');
    }

    function escapeHtml(value) {
        return String(value ?? '').replace(/[&<>"']/g, c => (
            { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]
        ));
    }

    return {
        render,
        mount
    };
}