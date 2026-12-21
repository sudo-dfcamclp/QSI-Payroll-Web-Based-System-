{{-- resources/views/includes/layout/admin-content.blade.php --}}
@include('includes.layout.partials.dashboard-header')

<div class="container mx-auto px-3 sm:px-4 md:px-6 lg:px-8 py-6 sm:py-8 max-w-7xl space-y-6">

    {{-- ROW 1 — Stat cards --}}
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-6 items-stretch">

        <!-- Total Clients -->
        <div class="h-full bg-white dark:bg-gray-700 rounded-2xl shadow-sm hover:shadow-lg hover:-translate-y-0.5 transition-all duration-300 p-6 border border-gray-100 dark:border-gray-600 flex flex-col justify-between">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm text-gray-500 dark:text-gray-300">Total Clients</p>
                    <h2 class="text-3xl font-bold text-gray-800 dark:text-gray-100 mt-2" id="adminActiveClientsTotal">0</h2>
                </div>
                <div class="shrink-0 bg-teal-100 dark:bg-teal-900/30 text-teal-600 dark:text-teal-400 p-3 rounded-xl">
                    <i class="fa-solid fa-building text-xl"></i>
                </div>
            </div>
            <p class="text-xs text-green-600 dark:text-green-400 mt-4" id="adminActiveClientsNew">—</p>
        </div>

        <!-- Total Employees with Deduction -->
        <div class="h-full bg-white dark:bg-gray-700 rounded-2xl shadow-sm hover:shadow-lg hover:-translate-y-0.5 transition-all duration-300 p-6 border border-gray-100 dark:border-gray-600 flex flex-col justify-between">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm text-gray-500 dark:text-gray-300">Employees with Deduction</p>
                    <h2 class="text-3xl font-bold text-gray-800 dark:text-gray-100 mt-2" id="adminTotalEmployeesWithDeduction">0</h2>
                </div>
                <div class="shrink-0 bg-purple-100 dark:bg-purple-900/30 text-purple-600 dark:text-purple-400 p-3 rounded-xl">
                    <i class="fa-solid fa-users text-xl"></i>
                </div>
            </div>
            <p class="text-xs text-gray-500 dark:text-gray-400 mt-4">Active employee deductions</p>
        </div>

        <!-- Employees with Upcoming Deduction -->
        <div class="h-full sm:col-span-2 lg:col-span-1 bg-white dark:bg-gray-700 rounded-2xl shadow-sm hover:shadow-lg hover:-translate-y-0.5 transition-all duration-300 p-6 border border-gray-100 dark:border-gray-600 flex flex-col justify-between">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm text-gray-500 dark:text-gray-300">Upcoming Deductions</p>
                    <h2 class="text-3xl font-bold text-gray-800 dark:text-gray-100 mt-2" id="adminUpcomingDeductionTotal">0</h2>
                </div>
                <div class="shrink-0 bg-orange-100 dark:bg-orange-900/30 text-orange-600 dark:text-orange-400 p-3 rounded-xl">
                    <i class="fa-solid fa-calendar-day text-xl"></i>
                </div>
            </div>
            <p class="text-xs text-gray-500 dark:text-gray-400 mt-4">Employees with upcoming deduction</p>
        </div>
    </div>

    {{-- ROW 2 — Upcoming + This Month (pantay ang taas) --}}
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 items-stretch">

        <!-- This Month Upcoming Deduction -->
        <div class="h-full bg-white dark:bg-gray-700 rounded-2xl shadow-sm hover:shadow-lg transition-shadow duration-300 p-6 border border-gray-100 dark:border-gray-600 flex flex-col">
            <div class="flex items-center justify-between mb-4">
                <div class="min-w-0">
                    <h3 class="text-lg font-semibold text-gray-800 dark:text-gray-100 truncate">This Month Upcoming Deduction</h3>
                    <p class="text-xs text-gray-400 dark:text-gray-500 mt-0.5" id="adminUpcomingDeductionMonth">—</p>
                </div>
                <div class="shrink-0 bg-orange-100 dark:bg-orange-900/30 text-orange-600 dark:text-orange-400 p-3 rounded-xl">
                    <i class="fa-solid fa-calendar-day text-xl"></i>
                </div>
            </div>

            <!-- Preview — 4 items -->
            <div class="flex-1 min-h-[14rem] space-y-2 overflow-y-auto pr-2 scrollbar-thin scrollbar-thumb scrollbar-thumb-gray-300 scrollbar-track-gray-100 dark:scrollbar-thumb-gray-600 dark:scrollbar-track-gray-800" id="adminUpcomingDeductionPreview">
                <p class="text-sm text-gray-500 dark:text-gray-300">Loading...</p>
            </div>

            <div class="mt-4 pt-4 border-t border-gray-100 dark:border-gray-600 flex items-center justify-between">
                <p class="text-xs text-gray-400 dark:text-gray-500">Latest 4 upcoming</p>
                <button type="button" id="adminViewAllUpcomingDeductionsBtn"
                        class="text-sm text-blue-600 dark:text-blue-400 hover:text-blue-700 dark:hover:text-blue-300 font-medium">
                    View All →
                </button>
            </div>
        </div>

        <!-- This Month Deduction -->
        <div class="h-full bg-white dark:bg-gray-700 rounded-2xl shadow-sm hover:shadow-lg transition-shadow duration-300 p-6 border border-gray-100 dark:border-gray-600 flex flex-col">
            <div class="flex items-center justify-between mb-4">
                <div class="min-w-0">
                    <h3 class="text-lg font-semibold text-gray-800 dark:text-gray-100 truncate">This Month Deduction</h3>
                    <p class="text-xs text-gray-400 dark:text-gray-500 mt-0.5" id="adminDeductionsMonth">—</p>
                </div>
                <div class="shrink-0 bg-red-100 dark:bg-red-900/30 text-red-600 dark:text-red-400 p-3 rounded-xl">
                    <i class="fa-solid fa-hand-holding-dollar text-xl"></i>
                </div>
            </div>

            <!-- Summary -->
            <div class="grid grid-cols-2 gap-3 mb-4">
                <div class="rounded-xl bg-blue-50 px-4 py-3 dark:bg-blue-900/20">
                    <p class="text-xs text-blue-600 dark:text-blue-300">Employees Deducted</p>
                    <p class="mt-1 text-xl font-bold text-blue-700 dark:text-blue-200" id="adminDeductionsTotalEmployees">0</p>
                </div>
                <div class="rounded-xl bg-red-50 px-4 py-3 dark:bg-red-900/20 min-w-0">
                    <p class="text-xs text-red-600 dark:text-red-300">Total Amount</p>
                    <p class="mt-1 text-xl font-bold text-red-700 dark:text-red-200 truncate" id="adminDeductionsTotalAmount">₱0.00</p>
                </div>
            </div>

            <!-- Preview — 4 items -->
            <div class="flex-1 min-h-[10rem] space-y-2 overflow-y-auto pr-2 scrollbar-thin scrollbar-thumb scrollbar-thumb-gray-300 scrollbar-track-gray-100 dark:scrollbar-thumb-gray-600 dark:scrollbar-track-gray-800" id="adminDeductionsBreakdown">
                <p class="text-sm text-gray-500 dark:text-gray-300">Loading...</p>
            </div>

            <div class="mt-4 pt-4 border-t border-gray-100 dark:border-gray-600 flex items-center justify-between">
                <p class="text-xs text-gray-400 dark:text-gray-500">Latest 4 deductions</p>
                <button type="button" id="adminViewAllDeductionsBtn"
                        class="text-sm text-blue-600 dark:text-blue-400 hover:text-blue-700 dark:hover:text-blue-300 font-medium">
                    View All →
                </button>
            </div>
        </div>
    </div>

    {{-- ROW 3 — Recent Admin Activity --}}
    <div class="bg-white dark:bg-gray-700 rounded-2xl shadow-sm hover:shadow-lg transition-shadow duration-300 p-6 border border-gray-100 dark:border-gray-600 flex flex-col">
        <div class="flex items-center justify-between mb-6">
            <h3 class="text-lg font-semibold text-gray-800 dark:text-gray-100">Recent Admin Activity</h3>
            <button type="button" id="adminViewAllActivityBtn"
                    class="text-sm text-blue-600 dark:text-blue-400 hover:text-blue-700 dark:hover:text-blue-300 font-medium">
                View All →
            </button>
        </div>
        <div class="space-y-4 max-h-80 overflow-y-auto pr-2 scrollbar-thin scrollbar-thumb scrollbar-thumb-gray-300 scrollbar-track-gray-100 dark:scrollbar-thumb-gray-600 dark:scrollbar-track-gray-800" id="adminRecentActivityList">
            <p class="text-sm text-gray-500 dark:text-gray-300">Loading...</p>
        </div>
    </div>
</div>