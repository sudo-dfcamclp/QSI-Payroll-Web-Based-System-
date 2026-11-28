import { contributionService } from './contributionservice.js';

export function createPhilhealthForm({ panel, get }) {
    function render() {
        return `
            <div class="space-y-4">
                <h4 class="text-base font-semibold text-gray-800 dark:text-gray-100">PhilHealth Configuration</h4>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Effective from</label>
                        <input type="date" id="philhealthEffectiveFrom" class="w-full h-11 px-3 rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 text-gray-800 dark:text-gray-200 text-sm">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Effective to (Blank = Open)</label>
                        <input type="date" id="philhealthEffectiveTo" class="w-full h-11 px-3 rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 text-gray-800 dark:text-gray-200 text-sm">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Deduction Schedule</label>
                        <input type="text" id="philhealthDeductionSchedule" placeholder="e.g. Monthly" class="w-full h-11 px-3 rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 text-gray-800 dark:text-gray-200 text-sm">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Premium Rate (%)</label>
                        <input type="number" id="philhealthPremiumRate" value="0.05" step="0.0001" class="w-full h-11 px-3 rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 text-gray-800 dark:text-gray-200 text-sm">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Salary Floor</label>
                        <input type="number" id="philhealthSalaryFloor" value="10000" step="0.01" class="w-full h-11 px-3 rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 text-gray-800 dark:text-gray-200 text-sm">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Salary Ceiling</label>
                        <input type="number" id="philhealthSalaryCeiling" value="100000" step="0.01" class="w-full h-11 px-3 rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 text-gray-800 dark:text-gray-200 text-sm">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Min total Contribution</label>
                        <input type="number" id="philhealthMinContribution" value="0" step="0.01" class="w-full h-11 px-3 rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 text-gray-800 dark:text-gray-200 text-sm">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Max total Contribution</label>
                        <input type="number" id="philhealthMaxContribution" value="0" step="0.01" class="w-full h-11 px-3 rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 text-gray-800 dark:text-gray-200 text-sm">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Employee share (%)</label>
                        <input type="number" id="philhealthEmployeeShare" value="0.025" step="0.0001" class="w-full h-11 px-3 rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 text-gray-800 dark:text-gray-200 text-sm">
                    </div>
                </div>
                <div class="flex justify-end pt-2">
                    <button type="button" id="philhealthSaveButton" class="px-4 py-2 rounded-lg bg-green-600 text-white text-sm font-medium hover:bg-green-700">Save PhilHealth</button>
                </div>
                <div class="border-t border-gray-200 dark:border-gray-700 pt-4 mt-4">
                    <h5 class="text-sm font-semibold text-gray-800 dark:text-gray-100 mb-3">Test Computation</h5>
                    <div class="space-y-4">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Monthly Salary</label>
                            <input type="number" id="philhealthTestSalary" value="0" step="0.01" class="w-full h-11 px-3 rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 text-gray-800 dark:text-gray-200 text-sm">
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

    async function handleSave() {
        const result = await Swal.fire({
            title: 'Save PhilHealth Configuration?',
            text: 'This will affect contribution results for future payroll computations.',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#16a34a',
            cancelButtonColor: '#6b7280',
            confirmButtonText: 'Yes, save it!',
            cancelButtonText: 'No',
        });
        if (!result.isConfirmed) return;

        const payload = {
            effective_from:       val('philhealthEffectiveFrom'),
            effective_to:         val('philhealthEffectiveTo') || null,
            deduction_frequency:  val('philhealthDeductionSchedule'),
            premium_rate:         parseFloat(val('philhealthPremiumRate')) || 0,
            minimum_salary:       parseFloat(val('philhealthSalaryFloor')) || 0,
            maximum_salary:       parseFloat(val('philhealthSalaryCeiling')) || 0,
            minimum_contribution: parseFloat(val('philhealthMinContribution')) || 0,
            maximum_contribution: parseFloat(val('philhealthMaxContribution')) || 0,
            employee_share_rate:  parseFloat(val('philhealthEmployeeShare')) || 0,
        };

        try {
            await contributionService.saveRow('philhealth', payload);
            Swal.fire({ icon: 'success', title: 'Saved', text: 'PhilHealth configuration updated.', timer: 1800, showConfirmButton: false });
        } catch (e) {
            const msg = e.data?.errors ? Object.values(e.data.errors).flat().join(', ') : e.message;
            Swal.fire({ icon: 'error', title: 'Save failed', text: msg });
        }
    }

    async function handleCompute() {
        const salary = parseFloat(val('philhealthTestSalary')) || 0;
        try {
            const r = await contributionService.compute('philhealth', salary);
            set('philhealthTestTotal', r.found ? peso(r.total) : 'No config');
            set('philhealthTestEe',    r.found ? peso(r.ee)    : '—');
            set('philhealthTestEr',    r.found ? peso(r.er)    : '—');
        } catch (e) {
            set('philhealthTestTotal', 'Error');
            set('philhealthTestEe', '');
            set('philhealthTestEr', '');
        }
    }

    function mount() {
        get('philhealthSaveButton')?.addEventListener('click', handleSave);
        get('philhealthTestSalary')?.addEventListener('input', handleCompute);
    }

    return { render, mount };
}

function val(id) { return document.getElementById(id)?.value ?? ''; }
function set(id, v) { const el = document.getElementById(id); if (el) el.textContent = v; }
function peso(n) { return 'PHP ' + Number(n).toFixed(2); }