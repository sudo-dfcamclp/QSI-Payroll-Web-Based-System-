
@include('includes.layout.partials.dashboard-header')

{{-- ✅ Payroll Dashboard content --}}
<div class="container mx-auto px-3 sm:px-4 md:px-6 lg:px-8 py-6 sm:py-8 max-w-7xl space-y-6">

    {{-- ROW 1 — Stat cards (pantay ang taas) --}}
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-6 items-stretch">

        <!-- This Month Done Payroll -->
        <div class="h-full bg-white dark:bg-gray-700 rounded-2xl shadow-sm hover:shadow-lg hover:-translate-y-0.5 transition-all duration-300 p-6 border border-gray-100 dark:border-gray-600 flex flex-col justify-between">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm text-gray-500 dark:text-gray-300">This Month Done Payroll</p>
                    <h2 class="text-3xl font-bold text-gray-800 dark:text-gray-100 mt-2" id="payrollThisMonthTotal">0</h2>
                    <p class="text-xs text-gray-400 dark:text-gray-500 mt-1" id="payrollThisMonthMonth">—</p>
                </div>
                <div class="shrink-0 bg-green-100 dark:bg-green-900/30 text-green-600 dark:text-green-400 p-3 rounded-xl">
                    <i class="fa-solid fa-money-bill-wave text-xl"></i>
                </div>
            </div>
            <div class="mt-4 pt-4 border-t border-gray-100 dark:border-gray-600 flex items-center justify-between">
                <p class="text-xs text-gray-400 dark:text-gray-500" id="payrollThisMonthCount">0 clients</p>
                <button type="button"
                        class="payroll-view-btn text-xs font-semibold text-blue-600 dark:text-blue-400 hover:underline"
                        data-view="this-month"
                        data-title="This Month Done Payroll">
                    View →
                </button>
            </div>
        </div>

        <!-- Active Employees -->
        <div class="h-full bg-white dark:bg-gray-700 rounded-2xl shadow-sm hover:shadow-lg hover:-translate-y-0.5 transition-all duration-300 p-6 border border-gray-100 dark:border-gray-600 flex flex-col justify-between">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm text-gray-500 dark:text-gray-300">Active Employees</p>
                    <h2 class="text-3xl font-bold text-gray-800 dark:text-gray-100 mt-2" id="payrollActiveEmployeesTotal">0</h2>
                    <p class="text-xs text-gray-400 dark:text-gray-500 mt-1">All clients</p>
                </div>
                <div class="shrink-0 bg-blue-100 dark:bg-blue-900/30 text-blue-600 dark:text-blue-400 p-3 rounded-xl">
                    <i class="fa-solid fa-users text-xl"></i>
                </div>
            </div>
            <div class="mt-4 pt-4 border-t border-gray-100 dark:border-gray-600 flex items-center justify-between">
                <p class="text-xs text-gray-400 dark:text-gray-500">Active employees</p>
                <button type="button"
                        class="payroll-view-btn text-xs font-semibold text-blue-600 dark:text-blue-400 hover:underline"
                        data-view="active-employees"
                        data-title="Active Employees">
                    View →
                </button>
            </div>
        </div>

        <!-- Last Payroll Run -->
        <div class="h-full sm:col-span-2 lg:col-span-1 bg-white dark:bg-gray-700 rounded-2xl shadow-sm hover:shadow-lg hover:-translate-y-0.5 transition-all duration-300 p-6 border border-gray-100 dark:border-gray-600 flex flex-col justify-between">
            <div class="flex items-center justify-between">
                <div class="min-w-0">
                    <p class="text-sm text-gray-500 dark:text-gray-300">Last Payroll Run</p>
                    <h2 class="text-3xl font-bold text-gray-800 dark:text-gray-100 mt-2 truncate" id="payrollLastRunDate">—</h2>
                    <p class="text-xs text-gray-400 dark:text-gray-500 mt-1" id="payrollLastRunInfo">—</p>
                </div>
                <div class="shrink-0 bg-purple-100 dark:bg-purple-900/30 text-purple-600 dark:text-purple-400 p-3 rounded-xl">
                    <i class="fa-solid fa-clock-rotate-left text-xl"></i>
                </div>
            </div>
            <div class="mt-4 pt-4 border-t border-gray-100 dark:border-gray-600 flex items-center justify-between">
                <p class="text-xs text-gray-400 dark:text-gray-500">Latest completed payroll</p>
                <span class="text-xs text-gray-400 dark:text-gray-500">Latest</span>
            </div>
        </div>
    </div>

    {{-- ROW 2 — Pending Cutoffs + Pending Employees (pantay ang taas) --}}
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 items-stretch">

        <!-- Pending Cutoffs -->
        <div class="h-full bg-white dark:bg-gray-700 rounded-2xl shadow-sm hover:shadow-lg transition-shadow duration-300 p-6 border border-gray-100 dark:border-gray-600 flex flex-col">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm text-gray-500 dark:text-gray-300">Pending Cutoffs</p>
                    <h2 class="text-3xl font-bold text-gray-800 dark:text-gray-100 mt-2" id="payrollPendingCutoffsTotal">0</h2>
                    <p class="text-xs text-gray-400 dark:text-gray-500 mt-1">Open cutoffs</p>
                </div>
                <div class="shrink-0 bg-yellow-100 dark:bg-yellow-900/30 text-yellow-600 dark:text-yellow-400 p-3 rounded-xl">
                    <i class="fa-solid fa-calendar-clock text-xl"></i>
                </div>
            </div>

            <!-- This Month / Overdue -->
            <div class="mt-4 grid grid-cols-2 gap-3 flex-1">
                <div class="rounded-xl bg-blue-50 px-4 py-3 dark:bg-blue-900/20">
                    <p class="text-xs text-blue-600 dark:text-blue-300">This Month Cutoff</p>
                    <p class="mt-1 text-xl font-bold text-blue-700 dark:text-blue-200" id="payrollPendingCutoffsThisMonth">0</p>
                </div>
                <div class="rounded-xl bg-red-50 px-4 py-3 dark:bg-red-900/20">
                    <p class="text-xs text-red-600 dark:text-red-300">Overdue</p>
                    <p class="mt-1 text-xl font-bold text-red-700 dark:text-red-200" id="payrollPendingCutoffsOverdue">0</p>
                </div>
            </div>

            <div class="mt-4 pt-4 border-t border-gray-100 dark:border-gray-600 flex items-center justify-between">
                <p class="text-xs text-gray-400 dark:text-gray-500">Cutoffs still open</p>
                <button type="button"
                        class="payroll-view-btn text-xs font-semibold text-blue-600 dark:text-blue-400 hover:underline"
                        data-view="pending-cutoffs"
                        data-title="Pending Cutoffs">
                    View →
                </button>
            </div>
        </div>

        <!-- Pending Employees -->
        <div class="h-full bg-white dark:bg-gray-700 rounded-2xl shadow-sm hover:shadow-lg transition-shadow duration-300 p-6 border border-gray-100 dark:border-gray-600 flex flex-col">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm text-gray-500 dark:text-gray-300">Pending Employees</p>
                    <h2 class="text-3xl font-bold text-gray-800 dark:text-gray-100 mt-2" id="payrollPendingEmployeesTotal">0</h2>
                    <p class="text-xs text-gray-400 dark:text-gray-500 mt-1">Across open cutoffs</p>
                </div>
                <div class="shrink-0 bg-orange-100 dark:bg-orange-900/30 text-orange-600 dark:text-orange-400 p-3 rounded-xl">
                    <i class="fa-solid fa-hourglass-half text-xl"></i>
                </div>
            </div>

            <!-- This Month / Overdue -->
            <div class="mt-4 grid grid-cols-2 gap-3 flex-1">
                <div class="rounded-xl bg-blue-50 px-4 py-3 dark:bg-blue-900/20">
                    <p class="text-xs text-blue-600 dark:text-blue-300">This Month Cutoff</p>
                    <p class="mt-1 text-xl font-bold text-blue-700 dark:text-blue-200" id="payrollPendingEmployeesThisMonth">0</p>
                </div>
                <div class="rounded-xl bg-red-50 px-4 py-3 dark:bg-red-900/20">
                    <p class="text-xs text-red-600 dark:text-red-300">Overdue</p>
                    <p class="mt-1 text-xl font-bold text-red-700 dark:text-red-200" id="payrollPendingEmployeesOverdue">0</p>
                </div>
            </div>

            <div class="mt-4 pt-4 border-t border-gray-100 dark:border-gray-600 flex items-center justify-between">
                <p class="text-xs text-gray-400 dark:text-gray-500">Pending payrolls</p>
                <button type="button"
                        class="payroll-view-btn text-xs font-semibold text-blue-600 dark:text-blue-400 hover:underline"
                        data-view="pending-employees"
                        data-title="Pending Employees">
                    View →
                </button>
            </div>
        </div>
    </div>

    {{-- ROW 3 — Activity Logs (Payroll users lang) --}}
    <div class="bg-white dark:bg-gray-700 rounded-2xl shadow-sm hover:shadow-lg transition-shadow duration-300 p-6 border border-gray-100 dark:border-gray-600 flex flex-col">
        <div class="flex items-center justify-between">
            <div>
                <p class="text-sm text-gray-500 dark:text-gray-300">Activity Logs</p>
                {{-- ✅ Tinanggal ang <h2 id="payrollActivityTotal"> — wala nang total counter --}}
                <p class="text-xs text-gray-400 dark:text-gray-500 mt-1">Payroll user activities</p>
            </div>
            <div class="shrink-0 bg-teal-100 dark:bg-teal-900/30 text-teal-600 dark:text-teal-400 p-3 rounded-xl">
                <i class="fa-solid fa-clipboard-list text-xl"></i>
            </div>
        </div>

        <!-- Latest 5 -->
        <div class="mt-4 space-y-2 min-h-[10rem] max-h-80 overflow-y-auto pr-2 scrollbar-thin scrollbar-thumb scrollbar-thumb-gray-300 scrollbar-track-gray-100 dark:scrollbar-thumb-gray-600 dark:scrollbar-track-gray-800" id="payrollActivityList">
            <p class="text-sm text-gray-500 dark:text-gray-300">Loading...</p>
        </div>

        <div class="mt-4 pt-4 border-t border-gray-100 dark:border-gray-600 flex items-center justify-between">
            <p class="text-xs text-gray-400 dark:text-gray-500">Latest 5 activities</p>
            <button type="button"
                    class="payroll-view-btn text-xs font-semibold text-blue-600 dark:text-blue-400 hover:underline"
                    data-view="activity-logs"
                    data-title="Activity Logs">
                View →
            </button>
        </div>
    </div>
</div>