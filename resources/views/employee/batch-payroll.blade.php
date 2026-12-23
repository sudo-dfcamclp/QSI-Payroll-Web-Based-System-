<div id="batchPayrollModule" class="container mx-auto max-w-7xl px-3 py-6 sm:px-6 lg:px-8">
    <h2 class="mb-4 text-xl font-bold text-gray-900 dark:text-white">Batch Payroll</h2>

    <div class="mb-4 grid gap-3 md:grid-cols-3">
        <input id="batchClientSearch" type="text" aria-label="Search client" placeholder="Search company..." class="rounded-lg border border-gray-200 bg-white px-3 py-2 text-sm text-gray-700 focus:outline-none focus:ring-2 focus:ring-green-500/30 disabled:opacity-50 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-200">
        <select id="batchClient" aria-label="Client" class="rounded-lg border border-gray-200 bg-white px-3 py-2 text-sm text-gray-700 focus:outline-none focus:ring-2 focus:ring-green-500/30 disabled:opacity-50 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-200"><option value="">Select client</option></select>
        <select id="batchCutoff" aria-label="Cutoff period" class="rounded-lg border border-gray-200 bg-white px-3 py-2 text-sm text-gray-700 focus:outline-none focus:ring-2 focus:ring-green-500/30 disabled:opacity-50 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-200" disabled><option value="">Select cutoff</option></select>
    </div>

    <div class="mb-4 flex flex-wrap items-center gap-2">
        <button type="button" id="batchDownload" class="inline-flex items-center justify-center gap-2 rounded-lg px-4 py-2 text-sm font-semibold cursor-pointer disabled:cursor-not-allowed disabled:opacity-50 border border-gray-200 text-gray-600 dark:border-gray-700 dark:text-gray-300" disabled><i class="fa-solid fa-file-arrow-down text-green-600"></i>Download Template</button>
        <button type="button" id="batchImport" class="inline-flex items-center justify-center gap-2 rounded-lg px-4 py-2 text-sm font-semibold cursor-pointer disabled:cursor-not-allowed disabled:opacity-50 border border-gray-200 text-gray-600 dark:border-gray-700 dark:text-gray-300" disabled><i class="fa-solid fa-file-arrow-up text-green-600"></i>Upload File</button>
        <input id="batchFile" type="file" accept=".xlsx,.xls,.csv" class="hidden">
        <label class="flex items-center gap-2 text-sm text-gray-600 dark:text-gray-300">
            <input id="batchIncludeDone" type="checkbox" class="h-4 w-4 rounded text-green-600">Include Done employees
        </label>
    </div>

    <div id="batchMessage" role="status" class="hidden"></div>

    <section class="rounded-xl border border-gray-200 bg-white p-4 dark:border-gray-700 dark:bg-gray-800">
        <div class="mb-3 flex flex-col gap-2 sm:flex-row">
            <input id="batchSearch" type="text" aria-label="Search employee" placeholder="Search employee..." class="rounded-lg border border-gray-200 bg-white px-3 py-2 text-sm text-gray-700 focus:outline-none focus:ring-2 focus:ring-green-500/30 disabled:opacity-50 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-200 flex-1">
            <select id="batchFilter" aria-label="Filter rows" class="rounded-lg border border-gray-200 bg-white px-3 py-2 text-sm text-gray-700 focus:outline-none focus:ring-2 focus:ring-green-500/30 disabled:opacity-50 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-200">
                <option value="all">All</option><option value="ready">Ready</option><option value="error">May error</option>
            </select>
        </div>
        <div class="max-h-[60vh] overflow-auto">
            <table class="w-full text-left text-sm text-gray-700 dark:text-gray-200">
                <thead id="batchHead" class="sticky top-0 z-10 bg-gray-50 text-xs text-gray-500 dark:bg-gray-900 dark:text-gray-300"></thead>
                <tbody id="batchBody" class="divide-y divide-gray-100 dark:divide-gray-700"></tbody>
            </table>
        </div>
        <div class="mt-3 flex items-center justify-between gap-2 text-xs text-gray-500 dark:text-gray-400">
            <span id="batchPageInfo"></span>
            <div class="flex gap-2">
                <button type="button" id="batchPrev" class="inline-flex items-center justify-center gap-2 rounded-lg px-4 py-2 text-sm font-semibold cursor-pointer disabled:cursor-not-allowed disabled:opacity-50 border border-gray-200 text-gray-600 dark:border-gray-700 dark:text-gray-300">Previous</button>
                <button type="button" id="batchNext" class="inline-flex items-center justify-center gap-2 rounded-lg px-4 py-2 text-sm font-semibold cursor-pointer disabled:cursor-not-allowed disabled:opacity-50 border border-gray-200 text-gray-600 dark:border-gray-700 dark:text-gray-300">Next</button>
            </div>
        </div>
    </section>

    <div class="mt-4 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <p id="batchSummary" class="text-sm font-medium text-gray-700 dark:text-gray-200"></p>
        <button type="button" id="batchSave" class="inline-flex items-center justify-center gap-2 rounded-lg px-4 py-2 text-sm font-semibold cursor-pointer disabled:cursor-not-allowed disabled:opacity-50 bg-green-600 text-white hover:bg-green-700" disabled><i class="fa-solid fa-floppy-disk"></i><span>Save Payroll</span></button>
    </div>

    <dialog id="batchMapping" class="m-auto w-[min(48rem,95vw)] rounded-xl bg-white p-5 text-sm text-gray-800 backdrop:bg-black/50 dark:bg-gray-800 dark:text-gray-100">
        <form method="dialog">
            <h3 class="font-semibold">I-match ang columns</h3>
            <p class="mb-3 text-xs text-gray-500 dark:text-gray-400">Oras o amount ba ang laman? Tingnan ang sample bago i-match.</p>
            <div class="mb-3 flex flex-wrap gap-3">
                <label>Sheet <select id="mapSheet" class="rounded-lg border border-gray-200 px-2 py-1 dark:border-gray-700 dark:bg-gray-900"></select></label>
                <label>Header row <input id="mapHeaderRow" type="number" min="1" class="w-20 rounded-lg border border-gray-200 px-2 py-1 dark:border-gray-700 dark:bg-gray-900"></label>
            </div>
            <div id="mapColumns" class="max-h-[55vh] divide-y divide-gray-100 overflow-y-auto dark:divide-gray-700"></div>
            <div class="mt-4 flex justify-end gap-2">
                <button value="no" class="cursor-pointer rounded-lg border border-gray-200 px-2 py-1 dark:border-gray-700 dark:bg-gray-900 px-4 py-2" formnovalidate>Cancel</button>
                <button value="yes" class="cursor-pointer rounded-lg bg-green-600 px-4 py-2 font-semibold text-white">Preview Payroll</button>
            </div>
        </form>
    </dialog>
</div>