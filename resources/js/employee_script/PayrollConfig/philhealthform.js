// philhealthform.js
import { contributionService } from './contributionservice.js';
import { showSaveToast, showSaveError } from './addmodal.js';

export function createPhilhealthForm({ panel, get }) {
    function render() {
        return `
            <div class="space-y-4">
                <div class="flex items-center justify-between">
                    <h4 class="text-base font-semibold text-gray-800 dark:text-gray-100">PhilHealth Configuration</h4>
                    <div id="philhealthActions" class="flex items-center gap-2">
                        <button type="button" id="philhealthEditButton"
                            class="px-3 py-1.5 rounded-lg bg-blue-600 text-white text-sm font-medium hover:bg-blue-700 cursor-pointer">
                            Edit
                        </button>
                        <button type="button" id="philhealthSaveButton" style="display:none"
                            class="px-3 py-1.5 rounded-lg bg-green-600 text-white text-sm font-medium hover:bg-green-700">
                            Save
                        </button>
                        <button type="button" id="philhealthCancelButton" style="display:none"
                            class="px-3 py-1.5 rounded-lg bg-gray-500 text-white text-sm font-medium hover:bg-gray-600 cursor-pointer">
                            Cancel
                        </button>
                    </div>
                </div>

                <div id="philhealthConfigPanel" class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    ${phInput('philhealthEffectiveFrom', 'Effective from', 'date', '')}
                    ${phInput('philhealthEffectiveTo', 'Effective to (Blank = Open)', 'date', '')}
                    ${phInput('philhealthDeductionSchedule', 'Deduction Schedule', 'text', '', { placeholder: 'e.g. Monthly' })}
                    ${phInput('philhealthPremiumRate', 'Premium Rate (%)', 'number', '0', { step: '0.0001' })}
                    ${phInput('philhealthSalaryFloor', 'Salary Floor', 'number', '0', { step: '0.01' })}
                    ${phInput('philhealthSalaryCeiling', 'Salary Ceiling', 'number', '0', { step: '0.01' })}
                    ${phInput('philhealthMinContribution', 'Min total Contribution', 'number', '0', { step: '0.01' })}
                    ${phInput('philhealthMaxContribution', 'Max total Contribution', 'number', '0', { step: '0.01' })}
                    ${phInput('philhealthEmployeeShare', 'Employee share (%)', 'number', '0', { step: '0.0001' })}
                </div>

                <div class="border-t border-gray-200 dark:border-gray-700 pt-4 mt-4">
                    <h5 class="text-sm font-semibold text-gray-800 dark:text-gray-100 mb-3">Test Computation</h5>
                    <div class="space-y-4">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Monthly Salary</label>
                            <input type="number" id="philhealthTestSalary" value="0" step="0.01"
                                class="w-full h-11 px-3 rounded-lg border border-gray-300 dark:border-gray-600
                                       bg-white dark:bg-gray-800 text-gray-800 dark:text-gray-200 text-sm">
                        </div>
                        <div class="grid grid-cols-3 gap-3">
                            <div class="bg-blue-50 dark:bg-blue-900/20 border border-blue-200 dark:border-blue-800 rounded-lg p-3">
                                <div class="text-xs text-blue-600 dark:text-blue-400 mb-1">Total Premium</div>
                                <div id="philhealthTestTotal" class="text-lg font-semibold text-blue-900 dark:text-blue-100"></div>
                            </div>
                            <div class="bg-green-50 dark:bg-green-900/20 border border-green-200 dark:border-green-800 rounded-lg p-3">
                                <div class="text-xs text-green-600 dark:text-green-400 mb-1">Employee (EE)</div>
                                <div id="philhealthTestEe" class="text-lg font-semibold text-green-900 dark:text-green-100"></div>
                            </div>
                            <div class="bg-purple-50 dark:bg-purple-900/20 border border-purple-200 dark:border-purple-800 rounded-lg p-3">
                                <div class="text-xs text-purple-600 dark:text-purple-400 mb-1">Employer (ER)</div>
                                <div id="philhealthTestEr" class="text-lg font-semibold text-purple-900 dark:text-purple-100"></div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        `;
    }

    const CONFIG_IDS = [
        'philhealthEffectiveFrom',
        'philhealthEffectiveTo',
        'philhealthDeductionSchedule',
        'philhealthPremiumRate',
        'philhealthSalaryFloor',
        'philhealthSalaryCeiling',
        'philhealthMinContribution',
        'philhealthMaxContribution',
        'philhealthEmployeeShare',
    ];

    let editing = false;
    let snapshot = {};
    let currentId = null; // id ng active config row (para sa update)

    function setEditing(on) {
        editing = on;
        toggle('philhealthEditButton', !on);
        toggle('philhealthSaveButton', on);
        toggle('philhealthCancelButton', on);

        CONFIG_IDS.forEach(id => {
            const el = document.getElementById(id);
            if (!el) return;
            el.readOnly = !on;
            el.classList.toggle('opacity-70', !on);
            el.classList.toggle('cursor-not-allowed', !on);
        });
    }

    function snapshotValues() {
        const s = {};
        CONFIG_IDS.forEach(id => { s[id] = document.getElementById(id)?.value ?? ''; });
        return s;
    }

    function restoreValues(s) {
        CONFIG_IDS.forEach(id => {
            const el = document.getElementById(id);
            if (el) el.value = s[id] ?? '';
        });
    }

    function startEdit() {
        snapshot = snapshotValues();
        setEditing(true);
        document.getElementById('philhealthEffectiveFrom')?.focus();
    }

    function cancelEdit() {
        restoreValues(snapshot);
        setEditing(false);
    }

    async function loadConfig() {
        try {
            const { data } = await contributionService.fetchTable('philhealth');
            if (!data?.length) return;

            const today = new Date().toISOString().slice(0, 10);
            const sorted = [...data].sort((a, b) =>
                b.effective_from > a.effective_from ? 1
                : b.effective_from < a.effective_from ? -1 : 0
            );
            const active =
                sorted.find(r =>
                    r.effective_from <= today &&
                    (!r.effective_to || r.effective_to >= today)
                ) ?? sorted[0];

            if (!active) return;

            // Normalize date values to yyyy-MM-dd for <input type="date">
            setVal('philhealthEffectiveFrom', toDateInputValue(active.effective_from));
            setVal('philhealthEffectiveTo',   toDateInputValue(active.effective_to));
            setVal('philhealthDeductionSchedule', active.deduction_frequency ?? '');
            setVal('philhealthPremiumRate',   active.premium_rate ?? 0);
            setVal('philhealthSalaryFloor',   active.minimum_salary ?? 0);
            setVal('philhealthSalaryCeiling', active.maximum_salary ?? 0);
            setVal('philhealthMinContribution', active.minimum_contribution ?? 0);
            setVal('philhealthMaxContribution', active.maximum_contribution ?? 0);
            setVal('philhealthEmployeeShare', active.employee_share_rate ?? 0);

            currentId = active.id ?? null;
        } catch (e) {
            console.warn('Failed to load PhilHealth config:', e);
        }
    }

    async function handleSave() {
        const payload = {
            effective_from:       val('philhealthEffectiveFrom'),
            effective_to:         val('philhealthEffectiveTo') || null,
            deduction_frequency:  val('philhealthDeductionSchedule') || null,
            premium_rate:         parseFloat(val('philhealthPremiumRate')) || 0,
            minimum_salary:       parseFloat(val('philhealthSalaryFloor')) || 0,
            maximum_salary:       parseFloat(val('philhealthSalaryCeiling')) || 0,
            minimum_contribution: parseFloat(val('philhealthMinContribution')) || 0,
            maximum_contribution: parseFloat(val('philhealthMaxContribution')) || 0,
            employee_share_rate:  parseFloat(val('philhealthEmployeeShare')) || 0,
        };

        const errs = [];
        if (!payload.effective_from) errs.push('Effective from is required.');
        if (payload.maximum_salary > 0 && payload.maximum_salary < payload.minimum_salary)
            errs.push('Salary Ceiling must be ≥ Salary Floor (or 0 for no cap).');
        if (payload.premium_rate > 1) errs.push('Premium Rate must be ≤ 1 (e.g. 0.05 = 5%).');
        if (payload.employee_share_rate > 1) errs.push('Employee share must be ≤ 1.');
        if (errs.length) {
            await showSaveError({ message: errs.join(', ') }, 'Invalid input');
            return;
        }

        try {
            if (currentId) {
                await contributionService.updateRow('philhealth', currentId, payload);
            } else {
                const res = await contributionService.saveRow('philhealth', payload);
                currentId = res?.data?.id ?? null;
            }
            setEditing(false);
            await loadConfig();                       // refresh from DB
            await showSaveToast('Configuration Saved');
        } catch (e) {
            await showSaveError(e);
        }
    }

    async function handleCompute() {
        const salary = parseFloat(val('philhealthTestSalary')) || 0;
        try {
            const r = await contributionService.compute('philhealth', salary);
            set('philhealthTestTotal', r.found ? peso(r.total) : 'No config');
            set('philhealthTestEe',    r.found ? peso(r.ee)    : '—');
            set('philhealthTestEr',    r.found ? peso(r.er)    : '—');
        } catch {
            set('philhealthTestTotal', 'Error');
            set('philhealthTestEe', '');
            set('philhealthTestEr', '');
        }
    }

    function mount() {
        get('philhealthEditButton')?.addEventListener('click', startEdit);
        get('philhealthCancelButton')?.addEventListener('click', cancelEdit);
        get('philhealthSaveButton')?.addEventListener('click', handleSave);
        get('philhealthTestSalary')?.addEventListener('input', handleCompute);
        setEditing(false);
        loadConfig();                                 // ← load existing config from DB
        handleCompute();
    }

    return { render, mount };
}

function phInput(id, label, type, value = '', opts = {}) {
    const attrs = [
        type === 'number' ? `step="${opts.step ?? '0.01'}"` : '',
        value !== '' ? `value="${value}"` : '',
        opts.placeholder ? `placeholder="${opts.placeholder}"` : '',
    ].filter(Boolean).join(' ');
    return `
        <div>
            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">${label}</label>
            <input type="${type}" id="${id}" ${attrs}
                class="w-full h-11 px-3 rounded-lg border border-gray-300 dark:border-gray-600
                       bg-white dark:bg-gray-800 text-gray-800 dark:text-gray-200 text-sm
                       focus:outline-none focus:ring-2 focus:ring-green-500 transition-colors">
        </div>
    `;
}

function toggle(id, show) {
    const el = document.getElementById(id);
    if (el) el.style.display = show ? '' : 'none';
}
function val(id) { return document.getElementById(id)?.value ?? ''; }
function setVal(id, v) { const el = document.getElementById(id); if (el) el.value = v ?? ''; }
function set(id, v) { const el = document.getElementById(id); if (el) el.textContent = v; }
function peso(n) { return 'PHP ' + Number(n).toFixed(2); }

function toDateInputValue(v) {
    if (!v) return '';
    if (/^\d{4}-\d{2}-\d{2}$/.test(v)) return v;
    const m = /^(\d{4}-\d{2}-\d{2})/.exec(String(v));
    return m ? m[1] : '';
}