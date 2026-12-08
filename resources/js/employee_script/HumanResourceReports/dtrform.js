// resources/js/employee_script/HumanResourceReports/dtrform.js

import Swal from 'sweetalert2';
import { API } from './config.js';

export function createEmployeeDtr({ panel, get }) {

    const OPTIONS_URL  = API.dtrOptions;
    const GENERATE_URL = API.dtrGenerate;

    const selectCls = 'w-full rounded-lg border border-gray-300 dark:border-gray-500 bg-white dark:bg-gray-800 text-gray-800 dark:text-gray-100 text-sm px-3 py-2 focus:outline-none focus:ring-2 focus:ring-blue-500 disabled:opacity-60';
    const labelCls  = 'block mb-1 text-sm font-medium text-gray-700 dark:text-gray-200';

    // Mapping ng employment status codes sa buong pangalan
    const STATUS_LABELS = {
        'A': 'A - Absorb by Client',
        'B': 'B - Project Based',
        'C': 'C - Contractual',
        'P': 'P - Probationary',
        'R': 'R - Regular',
        'T': 'T - Terminated',
        'W': 'W - AWOL',
        'X': 'X - Resigned',
        'Y': 'Y - Early EOC',
        'Z': 'Z - End of Contract',
    };

    function isDarkMode() {
        return document.documentElement.classList.contains('dark');
    }

    function swalTheme() {
        const dark = isDarkMode();
        return {
            background: dark ? '#374151' : '#ffffff',  
            color: dark ? '#e5e7eb' : '#111827',   
        };
    }

    function render() {
        return `
            <div class="w-full min-h-80">

                <div class="mx-auto max-w-3xl">

                    <h4 class="text-base font-semibold text-gray-800 dark:text-gray-100">
                        DTR Summary
                    </h4>

                    <p class="mt-2 text-sm text-gray-500 dark:text-gray-400">
                        Generate the DTR checklist (Excel) for a client and cut-off.
                    </p>

                    <div class="mt-5 grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <label for="dtrClient" class="${labelCls}">Client</label>
                            <select id="dtrClient" class="${selectCls}">
                                <option value="">Loading...</option>
                            </select>
                        </div>

                        <div>
                            <label for="dtrPeriod" class="${labelCls}">Cut-Off</label>
                            <select id="dtrPeriod" class="${selectCls}" disabled>
                                <option value="">Select client first</option>
                            </select>
                        </div>
                    </div>

                    <div class="mt-5">
                        <div class="flex items-center justify-between">
                            <span class="${labelCls} mb-0">Employment Status</span>
                            <label class="inline-flex items-center gap-2 text-xs text-gray-500 dark:text-gray-400 cursor-pointer">
                                <input type="checkbox" id="dtrStatusAll" class="rounded" checked disabled>
                                Select all
                            </label>
                        </div>

                        <div id="dtrStatuses"
                             class="mt-2 grid grid-cols-2 sm:grid-cols-3 gap-2 rounded-lg border border-gray-200 dark:border-gray-600 p-3 min-h-14">
                            <span class="col-span-full text-sm text-gray-400">Select a client to load statuses.</span>
                        </div>
                    </div>

                    <div class="mt-6 flex items-center gap-3">
                        <button type="button" id="dtrGenerateBtn" disabled
                            class="inline-flex items-center gap-2 rounded-lg bg-blue-600 px-5 py-2 text-sm font-medium text-white hover:bg-blue-700 disabled:opacity-50 disabled:cursor-not-allowed transition-colors cursor-pointer">
                            <svg id="dtrSpinner" class="hidden h-4 w-4 animate-spin" viewBox="0 0 24 24" fill="none">
                                <circle cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" class="opacity-25"></circle>
                                <path d="M4 12a8 8 0 018-8" stroke="currentColor" stroke-width="4" class="opacity-75"></path>
                            </svg>
                            <span id="dtrGenerateLabel">Generate</span>
                        </button>

                        <p id="dtrMessage" class="text-sm"></p>
                    </div>

                </div>

            </div>
        `;
    }

    function mount() {
        const clientSel = get('#dtrClient');
        const periodSel = get('#dtrPeriod');
        const statusBox = get('#dtrStatuses');
        const allBox    = get('#dtrStatusAll');
        const btn       = get('#dtrGenerateBtn');
        const spinner   = get('#dtrSpinner');
        const btnLabel  = get('#dtrGenerateLabel');
        const message   = get('#dtrMessage');

        const csrf = document.querySelector('meta[name="csrf-token"]')?.content;
        const baseHeaders = { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' };

        const statusBoxes = () => [...statusBox.querySelectorAll('.dtr-status')];

        function setMessage(text, type = 'error') {
            message.textContent = text || '';
            message.className = 'text-sm ' + (type === 'error'
                ? 'text-red-600 dark:text-red-400'
                : 'text-green-600 dark:text-green-400');
        }

        function setBusy(busy) {
            spinner.classList.toggle('hidden', !busy);
            btnLabel.textContent = busy ? 'Generating...' : 'Generate';
            clientSel.disabled = busy;
            periodSel.disabled = busy || !clientSel.value;
            refreshButton(busy);
        }

        function refreshButton(busy = false) {
            const hasStatus = statusBoxes().some(cb => cb.checked);
            btn.disabled = busy || !clientSel.value || !periodSel.value || !hasStatus;
        }

        function syncSelectAll() {
            const boxes = statusBoxes();
            allBox.disabled = boxes.length === 0;
            allBox.checked = boxes.length > 0 && boxes.every(cb => cb.checked);
        }

        async function fetchOptions(clientId = null) {
            const url = OPTIONS_URL + (clientId ? `?client_id=${encodeURIComponent(clientId)}` : '');
            const res = await fetch(url, {
                headers: baseHeaders,
                credentials: 'same-origin',
            });
            if (!res.ok) throw new Error('Failed to load options.');
            return (await res.json()).data;
        }

        function resetClientDependent() {
            periodSel.replaceChildren(new Option('Select client first', ''));
            periodSel.disabled = true;
            statusBox.innerHTML = '<span class="col-span-full text-sm text-gray-400">Select a client to load statuses.</span>';
            syncSelectAll();
            refreshButton();
        }

        // ---------------------------------------------------------
        // Fake progress toast (10 → 25 → 50 → 80 → 100)
        // ---------------------------------------------------------

        function startGenerateToast() {
            let progress = 10;
            let finished = false;

            Swal.fire({
                toast: true,
                position: 'top-end',
                title: 'Generating DTR Summary',
                html: `
                    <div class="text-xs mt-1 mb-1">Preparing report...</div>
                    <div class="w-full bg-gray-200 dark:bg-gray-600 rounded-full h-1.5 overflow-hidden">
                        <div id="dtrProgressBar"
                             class="bg-blue-600 h-1.5 rounded-full transition-all duration-500 ease-out"
                             style="width: 10%"></div>
                    </div>
                `,
                showConfirmButton: false,
                showCancelButton: false,
                allowOutsideClick: false,
                allowEscapeKey: false,
                width: '320px',
                padding: '10px 14px',
                timer: undefined,
                didOpen: () => {
                    const bar = document.getElementById('dtrProgressBar');

                    const setBar = (pct) => {
                        if (!bar || finished) return;
                        bar.style.width = pct + '%';
                    };

                    setTimeout(() => { progress = 25; setBar(progress); }, 300);
                    setTimeout(() => { progress = 50; setBar(progress); }, 800);
                    setTimeout(() => { progress = 80; setBar(progress); }, 1400);
                    setTimeout(() => { progress = 100; setBar(progress); }, 1900);
                },
                ...swalTheme(),
            });

            return {
                close: () => {
                    finished = true;
                    Swal.close();
                },
            };
        }

        function showSuccessToast() {
            Swal.fire({
                toast: true,
                position: 'top-end',
                icon: 'success',
                title: 'DTR Summary generated successfully',
                showConfirmButton: false,
                timer: 2500,
                timerProgressBar: true,
                width: '320px',
                padding: '10px 14px',
                ...swalTheme(),
            });
        }

        function showErrorToast(msg) {
            Swal.fire({
                toast: true,
                position: 'top-end',
                icon: 'error',
                title: 'Generation failed',
                text: msg,
                showConfirmButton: false,
                timer: 3500,
                timerProgressBar: true,
                width: '360px',
                padding: '10px 14px',
                ...swalTheme(),
            });
        }

        // ---------- Load clients ----------
        (async () => {
            try {
                const { clients } = await fetchOptions();
                clientSel.replaceChildren(new Option('-- Select client --', ''));
                clients.forEach(c => clientSel.add(new Option(c.client_name, c.client_id)));
            } catch (e) {
                clientSel.replaceChildren(new Option('Failed to load clients', ''));
                setMessage(e.message);
            }
        })();

        // ---------- Client changed ----------
        clientSel.addEventListener('change', async () => {
            setMessage('');
            resetClientDependent();
            if (!clientSel.value) return;

            periodSel.replaceChildren(new Option('Loading...', ''));

            try {
                const { periods, statuses } = await fetchOptions(clientSel.value);

                periodSel.replaceChildren(new Option(
                    periods.length ? '-- Select cut-off --' : 'No cut-off found', ''
                ));
                periods.forEach(p => periodSel.add(new Option(p.label, p.period_id)));
                periodSel.disabled = periods.length === 0;

                statusBox.replaceChildren();
                if (!statuses.length) {
                    statusBox.innerHTML = '<span class="col-span-full text-sm text-gray-400">No employment statuses found for this client.</span>';
                }
                statuses.forEach(s => {
                    const label = document.createElement('label');
                    label.className = 'inline-flex items-center gap-2 text-sm text-gray-700 dark:text-gray-200 cursor-pointer';
                    
                    const cb = document.createElement('input');
                    cb.type = 'checkbox';
                    cb.value = s; // Value ay yung letter (e.g. 'A', 'B')
                    cb.checked = true;
                    cb.className = 'dtr-status rounded';
                    
                    // Dito natin kinukuha yung buong pangalan base sa letter, kung wala sa listahan, yung letter na lang
                    const displayLabel = STATUS_LABELS[s] || s;

                    label.append(cb, document.createTextNode(displayLabel));
                    statusBox.append(label);
                });

                syncSelectAll();
                refreshButton();
            } catch (e) {
                resetClientDependent();
                setMessage(e.message);
            }
        });

        periodSel.addEventListener('change', () => { setMessage(''); refreshButton(); });

        statusBox.addEventListener('change', (e) => {
            if (!e.target.classList.contains('dtr-status')) return;
            syncSelectAll();
            refreshButton();
        });

        allBox.addEventListener('change', () => {
            statusBoxes().forEach(cb => { cb.checked = allBox.checked; });
            refreshButton();
        });

        // ---------- Generate ----------
        btn.addEventListener('click', async () => {
            const statuses = statusBoxes().filter(cb => cb.checked).map(cb => cb.value);

            setMessage('');
            setBusy(true);

            const toast = startGenerateToast();

            try {
                const res = await fetch(GENERATE_URL, {
                    method: 'POST',
                    headers: { ...baseHeaders, 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf },
                    credentials: 'same-origin',
                    body: JSON.stringify({
                        client_id: clientSel.value,
                        period_id: periodSel.value,
                        statuses,
                    }),
                });

                if (!res.ok) {
                    const err = await res.json().catch(() => ({}));
                    const msg = err.message
                        || (err.errors && Object.values(err.errors).flat()[0])
                        || 'Failed to generate report.';
                    throw new Error(msg);
                }

                const blob = await res.blob();
                const cd = res.headers.get('Content-Disposition') || '';
                const filename = /filename="?([^";]+)"?/.exec(cd)?.[1] || 'DTR_Summary.xlsx';

                const a = document.createElement('a');
                a.href = URL.createObjectURL(blob);
                a.download = filename;
                document.body.append(a);
                a.click();
                a.remove();
                URL.revokeObjectURL(a.href);

                toast.close();
                showSuccessToast();

            } catch (e) {
                toast.close();
                showErrorToast(e.message);
            } finally {
                setBusy(false);
            }
        });
    }

    return {
        render,
        mount
    };
}