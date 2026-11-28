export function createTaxForm({ panel, get }) {
    function render() {
        return `
            <div class="space-y-4">
                <h4 class="text-base font-semibold text-gray-800 dark:text-gray-100">Tax Configuration</h4>
                <p class="text-sm text-gray-500 dark:text-gray-400">Static BIR withholding tax settings. Backend wiring pending.</p>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Tax Exemption Ceiling</label>
                        <input type="number" id="taxExemptionCeiling" value="250000" step="0.01" class="w-full h-11 px-3 rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 text-gray-800 dark:text-gray-200 text-sm">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Base Tax Rate (%)</label>
                        <input type="number" id="taxBaseRate" value="0" step="0.01" class="w-full h-11 px-3 rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 text-gray-800 dark:text-gray-200 text-sm">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Excess Over Ceiling Rate (%)</label>
                        <input type="number" id="taxExcessRate" value="20" step="0.01" class="w-full h-11 px-3 rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 text-gray-800 dark:text-gray-200 text-sm">
                    </div>
                </div>
                <div class="flex justify-end pt-2">
                    <button type="button" id="taxSaveButton" class="px-4 py-2 rounded-lg bg-green-600 text-white text-sm font-medium hover:bg-green-700">Save Tax</button>
                </div>
            </div>
        `;
    }

    function mount() {
        get('taxSaveButton')?.addEventListener('click', () => {
            console.log('[Tax] Save clicked (static)');
        });
    }

    return { render, mount };
}