<div id="employeeBatchView" class="container mx-auto px-3 sm:px-4 md:px-6 lg:px-8 py-5 sm:py-6 lg:py-10 max-w-7xl">
  <div class="w-full max-w-6xl mx-auto bg-white dark:bg-gray-700 rounded-2xl border border-gray-100 dark:border-gray-600 shadow-sm overflow-hidden">

    <div class="flex w-full border-b border-gray-200 dark:border-gray-600">
        <button type="button" id="employeeImportTab"
                data-perm="employee-batch.import"
                data-subtab="1"
                class="employee-batch-tab flex-1 text-center px-5 py-3 text-sm font-medium border-b-2 border-blue-600 bg-white dark:bg-gray-700 text-blue-600 dark:text-blue-400 transition-colors cursor-pointer">
            Import
        </button>
        <button type="button" id="employeeExportTab"
                data-perm="employee-batch.create"
                data-subtab="1"
                class="employee-batch-tab flex-1 text-center px-5 py-3 text-sm font-medium border-b-2 border-transparent bg-gray-100 dark:bg-gray-800 text-gray-500 dark:text-gray-400 hover:text-gray-800 dark:hover:text-gray-200 transition-colors cursor-pointer">
            Export
        </button>
    </div>

    <div class="w-full p-5 sm:p-6">
      <div id="employeeImportContent" class="w-full"></div>
      <div id="employeeExportContent" class="hidden w-full"></div>
    </div>
  </div>
</div>