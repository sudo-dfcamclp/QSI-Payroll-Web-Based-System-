<div class="w-full max-w-5xl mx-auto px-4 sm:px-6 lg:px-8 py-5">
    <!-- Main Container -->
    <div class="bg-white dark:bg-gray-700 rounded-2xl border border-gray-100 dark:border-gray-600 shadow-sm p-6">
        
        <!-- Header -->
        <div class="flex items-center justify-between border-b border-gray-100 dark:border-gray-600 pb-4 mb-4">
            <div>
                <h2 class="text-lg font-semibold text-gray-800 dark:text-gray-100">Deduction Type</h2>
                <p class="text-sm text-gray-500 dark:text-gray-300 mt-1">Manage deduction categories.</p>
            </div>
            <!-- Add Button -->
            <button type="button" id="btnAddDeductionType" data-perm="deduction-type.create" class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-green-600 text-white text-sm font-medium hover:bg-green-700 transition-colors cursor-pointer">
                <i class="fa-solid fa-plus"></i>
                Add Deduction Type
            </button>
        </div>

        <!-- List Container -->
        <div id="deductionTypeList" class="space-y-2">
            <div class="text-center py-8 text-gray-500 dark:text-gray-400">
                <i class="fa-solid fa-spinner fa-spin mb-2"></i>
                <p>Loading deduction types...</p>
            </div>
        </div>
    </div>
</div>