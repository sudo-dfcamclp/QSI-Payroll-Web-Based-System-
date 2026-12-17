// resources/js/employee_script/HumanResourceReports/contractform.js
//
// Employee Contract — End of Contract (read-only report, realtime AJAX).

import Swal from 'sweetalert2';
import { API } from './config.js';
import { createClientSelect } from './client.js';

export function createEmployeeContract({ panel, get }) {

    // Mga ID ay may prefix na "ec-" para hindi mag clash sa ibang forms sa iisang page
    const $ = (id) => document.getElementById(id);

    let clientSelect = null;
    let controller = null;   // AbortController ng kasalukuyang request
    let seq = 0;             // iwas lumang response na mag-overwrite ng bago
    let timer = null;        // debounce
    let rows = [];

    // ------------------------------------------------------------
    // DARK MODE HELPER
    // ------------------------------------------------------------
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

    // ------------------------------------------------------------
    // RENDER
    // ------------------------------------------------------------
    function render() {
        const input = 'w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm text-gray-800 '
            + 'focus:border-blue-500 focus:outline-none focus:ring-1 focus:ring-blue-500 '
            + 'dark:border-gray-600 dark:bg-gray-800 dark:text-gray-100';
        const label = 'mb-1 block text-xs font-medium text-gray-600 dark:text-gray-300';

        return `
            <div class="w-full min-h-80">

                <h4 class="text-base font-semibold text-gray-800 dark:text-gray-100">
                    Employee Contract
                </h4>
                <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                    Employees whose contract ends within the selected dates.
                </p>

                <!-- FILTERS -->
                <div class="mt-4 grid grid-cols-1 gap-3 md:grid-cols-12 md:items-end">
                    <div class="md:col-span-4">
                        <label for="ec-client" class="${label}">Client</label>
                        <select id="ec-client" class="${input}"></select>
                    </div>

                    <div class="md:col-span-2">
                        <label for="ec-preset" class="${label}">Quick range</label>
                        <select id="ec-preset" class="${input}">
                            <option value="this_month">This Month</option>
                            <option value="next_month">Next Month</option>
                            <option value="next_30">Next 30 Days</option>
                            <option value="this_year">This Year</option>
                            <option value="custom">Custom</option>
                        </select>
                    </div>

                    <div class="md:col-span-2">
                        <label for="ec-from" class="${label}">From</label>
                        <input id="ec-from" type="date" class="${input}">
                    </div>

                    <div class="md:col-span-2">
                        <label for="ec-to" class="${label}">To</label>
                        <input id="ec-to" type="date" class="${input}">
                    </div>

                    <div class="md:col-span-2">
                        <button id="ec-export" type="button"
                                class="w-full rounded-lg bg-green-600 px-4 py-2 text-sm font-medium text-white
                                       hover:bg-green-700 disabled:cursor-not-allowed disabled:opacity-50 cursor-pointer">
                            Export
                        </button>
                    </div>
                </div>

                <p id="ec-message" class="mt-2 min-h-5 text-sm text-gray-500 dark:text-gray-400"></p>

                <!-- SUMMARY -->
                <div class="mt-2 flex flex-wrap gap-2 text-xs">
                    <span class="rounded-full bg-gray-100 px-3 py-1 text-gray-700 dark:bg-gray-700 dark:text-gray-200">
                        Total: <b id="ec-total">0</b>
                    </span>
                    <span class="rounded-full bg-red-100 px-3 py-1 text-red-700 dark:bg-red-900/40 dark:text-red-300">
                        Red (10 days or less / ended): <b id="ec-red">0</b>
                    </span>
                    <span class="rounded-full bg-orange-100 px-3 py-1 text-orange-700 dark:bg-orange-900/40 dark:text-orange-300">
                        Orange (11–20 days): <b id="ec-orange">0</b>
                    </span>
                    <span class="rounded-full bg-green-100 px-3 py-1 text-green-700 dark:bg-green-900/40 dark:text-green-300">
                        Green (21+ days): <b id="ec-green">0</b>
                    </span>
                </div>

                <!-- TABLE -->
                <div class="mt-3 overflow-x-auto rounded-lg border border-gray-200 dark:border-gray-700">
                    <table class="min-w-full text-sm">
                        <thead class="bg-gray-100 text-left text-xs uppercase text-gray-600 dark:bg-gray-700 dark:text-gray-200">
                            <tr>
                                <th class="px-3 py-2">No.</th>
                                <th class="px-3 py-2">Client</th>
                                <th class="px-3 py-2">Employee ID</th>
                                <th class="px-3 py-2">Employee Name</th>
                                <th class="px-3 py-2">Start Contract</th>
                                <th class="px-3 py-2">End Contract</th>
                                <th class="px-3 py-2">Status</th>
                            </tr>
                        </thead>
                        <tbody id="ec-body" class="divide-y divide-gray-100 text-gray-800 dark:divide-gray-700 dark:text-gray-100"></tbody>
                    </table>
                </div>

            </div>
        `;
    }

    // ------------------------------------------------------------
    // MOUNT
    // ------------------------------------------------------------
    async function mount() {
        const elClient = $('ec-client');
        const elPreset = $('ec-preset');
        const elFrom = $('ec-from');
        const elTo = $('ec-to');
        const btnExport = $('ec-export');
        if (!elClient || !elPreset || !elFrom || !elTo || !btnExport) return;

        clientSelect = createClientSelect({
            select: elClient,
            url: API.eocOptions,
            onChange: () => schedule(),
        });

        // Default: This Month
        applyPreset('this_month');
        renderBody([], 'Pumili ng client para makita ang listahan.');

        try {
            await clientSelect.load();
        } catch (e) {
            setMessage('Hindi na-load ang listahan ng clients.', true);
        }

        elPreset.addEventListener('change', () => {
            if (elPreset.value !== 'custom') applyPreset(elPreset.value);
            schedule();
        });

        // Kapag manual na binago ang petsa -> Custom
        [elFrom, elTo].forEach(el => el.addEventListener('change', () => {
            elPreset.value = 'custom';
            schedule();
        }));

        btnExport.addEventListener('click', doExport);
    }

    // ------------------------------------------------------------
    // DATE HELPERS (local time, walang timezone shift)
    // ------------------------------------------------------------
    function ymd(d) {
        const m = String(d.getMonth() + 1).padStart(2, '0');
        const day = String(d.getDate()).padStart(2, '0');
        return `${d.getFullYear()}-${m}-${day}`;
    }

    function applyPreset(name) {
        const now = new Date();
        const y = now.getFullYear();
        const m = now.getMonth();
        let from, to;

        switch (name) {
            case 'next_month':
                from = new Date(y, m + 1, 1);
                to = new Date(y, m + 2, 0);
                break;
            case 'next_30':
                from = new Date(y, m, now.getDate());
                to = new Date(y, m, now.getDate() + 30);
                break;
            case 'this_year':
                from = new Date(y, 0, 1);
                to = new Date(y, 11, 31);
                break;
            case 'this_month':
            default:
                from = new Date(y, m, 1);
                to = new Date(y, m + 1, 0);
        }

        $('ec-preset').value = name;
        $('ec-from').value = ymd(from);
        $('ec-to').value = ymd(to);
    }

    function fmtDate(iso) {
        if (!iso) return '';
        const [y, m, d] = iso.split('-');
        return `${m}/${d}/${y}`; // MM/dd/yyyy (parity sa legacy)
    }

    // ------------------------------------------------------------
    // REALTIME LOAD
    // ------------------------------------------------------------
    function params() {
        const p = new URLSearchParams();
        p.set('date_from', $('ec-from').value);
        p.set('date_to', $('ec-to').value);
        if (clientSelect.isAll()) {
            p.set('all', '1');
        } else if (clientSelect.getClientId()) {
            p.set('client_id', clientSelect.getClientId());
        }
        return p;
    }

    function validate() {
        if (!clientSelect.getValue()) return 'Pumili ng client o All Clients.';
        const from = $('ec-from').value;
        const to = $('ec-to').value;
        if (!from || !to) return 'Piliin ang From at To na petsa.';
        if (from > to) return 'Ang "From" ay hindi pwedeng mas huli sa "To".';
        return null;
    }

    function schedule() {
        clearTimeout(timer);
        timer = setTimeout(load, 250); // debounce
    }

    async function load() {
        const problem = validate();
        if (problem) {
            abortCurrent();
            setSummary(0, 0, 0, 0);
            renderBody([], problem);
            setMessage(clientSelect.getValue() ? problem : '', !!clientSelect.getValue());
            return;
        }

        abortCurrent();
        controller = new AbortController();
        const mine = ++seq;

        setMessage('');
        renderBody([], 'Loading...');

        try {
            const res = await fetch(`${API.eocList}?${params().toString()}`, {
                signal: controller.signal,
                credentials: 'same-origin',
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            });

            if (!res.ok) throw new Error(await errorMessage(res, 'Hindi ma-load ang data.'));

            const json = await res.json();
            if (mine !== seq) return;

            rows = json.rows || [];
            setSummary(
                json.count ?? rows.length,
                json.meta?.red ?? 0,
                json.meta?.orange ?? 0,
                json.meta?.green ?? 0
            );
            renderBody(rows, 'Walang empleyadong mag-e-end ang contract sa napiling petsa.');
        } catch (e) {
            if (e.name === 'AbortError' || mine !== seq) return;
            rows = [];
            setSummary(0, 0, 0, 0);
            renderBody([], 'Hindi ma-load ang data.');
            setMessage(e.message, true);
        }
    }

    function abortCurrent() {
        if (controller) controller.abort();
        controller = null;
    }

    // ------------------------------------------------------------
    // RENDER TABLE
    // ------------------------------------------------------------
    function renderBody(list, emptyText) {
        const body = $('ec-body');
        if (!body) return;

        if (!list.length) {
            body.innerHTML = `<tr><td colspan="7" class="px-3 py-8 text-center text-gray-400">${esc(emptyText)}</td></tr>`;
            return;
        }

        body.innerHTML = list.map((r, i) => {
            // Pula = 10 days o mas kaunti (kasama ang tapos na), Orange = 11–20 days, Berde = 21+ days
            const endCls = {
                red:    'text-red-600 dark:text-red-400',
                orange: 'text-orange-500 dark:text-orange-400',
                green:  'text-green-600 dark:text-green-400',
            }[r.urgency] || 'text-gray-700 dark:text-gray-200';
            const hint = r.days_left === null ? ''
                : (r.days_left < 0 ? `${Math.abs(r.days_left)} day(s) ago`
                    : (r.days_left === 0 ? 'Today' : `${r.days_left} day(s) left`));

            return `
                <tr class="hover:bg-gray-50 dark:hover:bg-gray-800/60">
                    <td class="px-3 py-2">${i + 1}</td>
                    <td class="px-3 py-2">${esc(r.client_name)}</td>
                    <td class="px-3 py-2">${esc(r.employee_id)}</td>
                    <td class="px-3 py-2">${esc(r.employee_name)}</td>
                    <td class="px-3 py-2">${fmtDate(r.start_contract)}</td>
                    <td class="px-3 py-2 font-medium ${endCls}" title="${esc(hint)}">${fmtDate(r.end_contract)}</td>
                    <td class="px-3 py-2">${esc(r.employment_status)} - ${esc(r.status_label)}</td>
                </tr>`;
        }).join('');
    }

    function setSummary(total, red, orange, green) {
        if ($('ec-total')) $('ec-total').textContent = total;
        if ($('ec-red')) $('ec-red').textContent = red;
        if ($('ec-orange')) $('ec-orange').textContent = orange;
        if ($('ec-green')) $('ec-green').textContent = green;
    }

    function setMessage(text, isError = false) {
        const el = $('ec-message');
        if (!el) return;
        el.textContent = text || '';
        el.className = 'mt-2 min-h-5 text-sm ' + (isError
            ? 'text-red-600 dark:text-red-400'
            : 'text-gray-500 dark:text-gray-400');
    }

    // ------------------------------------------------------------
    // PROGRESS MODAL HELPERS
    // ------------------------------------------------------------
    function progressHtml(percent, message) {
        const dark = isDark();
        const trackBg = dark ? '#374151' : '#e5e7eb';
        const barFrom = dark ? '#3b82f6' : '#2563eb';
        const barTo = dark ? '#60a5fa' : '#3b82f6';
        const textClr = dark ? '#9ca3af' : '#6b7280';
        const pctClr = dark ? '#e5e7eb' : '#374151';

        return `
            <div style="text-align:left;width:100%;">
                <p id="ecProgressLabel" style="font-size:12px;margin-bottom:8px;color:${textClr};">
                    ${esc(message)}
                </p>
                <div style="width:100%;height:10px;border-radius:9999px;background:${trackBg};overflow:hidden;">
                    <div id="ecProgressBar"
                         style="height:100%;width:${percent}%;border-radius:9999px;
                                background:linear-gradient(90deg,${barFrom},${barTo});
                                transition:width 0.25s ease;"></div>
                </div>
                <p id="ecProgressPercent"
                   style="margin-top:8px;font-size:12px;font-weight:600;color:${pctClr};text-align:right;">
                    ${percent}%
                </p>
            </div>
        `;
    }

    function updateProgress(percent, message) {
        const bar = document.getElementById('ecProgressBar');
        const pct = document.getElementById('ecProgressPercent');
        const lbl = document.getElementById('ecProgressLabel');
        if (bar) bar.style.width = `${percent}%`;
        if (pct) pct.textContent = `${percent}%`;
        if (lbl && message) lbl.textContent = message;
    }

    // ------------------------------------------------------------
    // EXPORT (spreadsheet with progress modal)
    // ------------------------------------------------------------
    async function doExport() {
        const problem = validate();
        if (problem) {
            setMessage(problem, true);
            return;
        }

        const btn = $('ec-export');
        const original = btn.textContent;
        btn.disabled = true;
        btn.textContent = 'Generating...';
        setMessage('');

        // 🆕 Open SweetAlert2 progress modal at 10%
        Swal.fire({
            title: 'Generating Excel...',
            html: progressHtml(10, 'Preparing query...'),
            allowOutsideClick: false,
            allowEscapeKey: false,
            allowEnterKey: false,
            showConfirmButton: false,
            showCancelButton: false,
            ...swalTheme(),
        });

        // 🆕 Step timer: 10 → 25 → 50 → 75 → 90 while request is in-flight
        const steps = [
            { percent: 25, delay: 400,  msg: 'Fetching employees...' },
            { percent: 50, delay: 900,  msg: 'Formatting rows...' },
            { percent: 75, delay: 1500, msg: 'Building workbook...' },
            { percent: 90, delay: 2200, msg: 'Applying styles...' },
        ];

        const timers = steps.map(step => setTimeout(() => {
            updateProgress(step.percent, step.msg);
        }, step.delay));

        const clearTimers = () => timers.forEach(clearTimeout);

        try {
            const res = await fetch(`${API.eocExport}?${params().toString()}`, {
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet, application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
            });

            if (!res.ok) throw new Error(await errorMessage(res, 'Hindi na-export ang file.'));

            clearTimers();

            // 🆕 Jump to 100%
            updateProgress(100, 'Finalizing download...');

            let name = 'end-of-contract.xlsx';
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

            // Brief pause so user sees 100%
            await new Promise(resolve => setTimeout(resolve, 400));

            Swal.close();

            setMessage('Na-download na ang spreadsheet.');
        } catch (e) {
            clearTimers();
            Swal.close();
            setMessage(e.message, true);
        } finally {
            btn.disabled = false;
            btn.textContent = original;
        }
    }

    // ------------------------------------------------------------
    // UTILS
    // ------------------------------------------------------------
    async function errorMessage(res, fallback) {
        try {
            const j = await res.json();
            if (j.errors) return Object.values(j.errors).flat().join(' ');
            return j.message || fallback;
        } catch (e) {
            return `${fallback} (HTTP ${res.status})`;
        }
    }

    function esc(value) {
        return String(value ?? '').replace(/[&<>"']/g, c => (
            { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]
        ));
    }

    return {
        render,
        mount
    };
}