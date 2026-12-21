{{-- Shared header: title, welcome, username/role, profile picture --}}
@include('includes.layout.partials.dashboard-header')

<div class="container mx-auto px-3 sm:px-4 md:px-6 lg:px-8 py-6 max-w-7xl space-y-6"
     id="hrDashboard"
     data-endpoint="{{ route('api.dashboard') }}">

    {{-- ROW 1 — Stat cards (pantay ang taas) --}}
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-6 items-stretch">

        {{-- Total Employees --}}
        <div class="h-full bg-white dark:bg-gray-700 rounded-2xl shadow-sm hover:shadow-lg hover:-translate-y-0.5 transition-all duration-300 p-6 border border-gray-100 dark:border-gray-600 flex flex-col justify-between">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm text-gray-500 dark:text-gray-300">Total Employees</p>
                    <h2 class="text-3xl font-bold text-gray-800 dark:text-gray-100 mt-2" id="hrTotalEmployees">&mdash;</h2>
                </div>
                <div class="shrink-0 bg-blue-100 dark:bg-blue-900/30 text-blue-600 dark:text-blue-400 p-3 rounded-xl">
                    <i class="fa-solid fa-users text-xl"></i>
                </div>
            </div>
            <p class="text-xs text-green-600 dark:text-green-400 mt-4 min-h-4" id="hrNewThisMonth">&nbsp;</p>
        </div>

        {{-- Contracts Expiring --}}
        <div class="h-full bg-white dark:bg-gray-700 rounded-2xl shadow-sm hover:shadow-lg hover:-translate-y-0.5 transition-all duration-300 p-6 border border-gray-100 dark:border-gray-600 flex flex-col justify-between">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm text-gray-500 dark:text-gray-300">Contracts Expiring</p>
                    <h2 class="text-3xl font-bold text-gray-800 dark:text-gray-100 mt-2" id="hrContractsExpiring">&mdash;</h2>
                </div>
                <div class="shrink-0 bg-orange-100 dark:bg-orange-900/30 text-orange-600 dark:text-orange-400 p-3 rounded-xl">
                    <i class="fa-solid fa-triangle-exclamation text-xl"></i>
                </div>
            </div>
            <p class="text-xs text-gray-500 dark:text-gray-300 mt-4 min-h-4" id="hrContractsExpiringNote">&nbsp;</p>
        </div>

        {{-- End of Contract This Month --}}
        <div class="h-full sm:col-span-2 lg:col-span-1 bg-white dark:bg-gray-700 rounded-2xl shadow-sm hover:shadow-lg hover:-translate-y-0.5 transition-all duration-300 p-6 border border-gray-100 dark:border-gray-600 flex flex-col justify-between">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm text-gray-500 dark:text-gray-300">End of Contract This Month</p>
                    <h2 class="text-3xl font-bold text-gray-800 dark:text-gray-100 mt-2" id="hrEndOfContractTotal">&mdash;</h2>
                </div>
                <div class="shrink-0 bg-red-100 dark:bg-red-900/30 text-red-600 dark:text-red-400 p-3 rounded-xl">
                    <i class="fa-solid fa-calendar-xmark text-xl"></i>
                </div>
            </div>
            <div class="flex items-center justify-between mt-4">
                <p class="text-xs text-gray-500 dark:text-gray-300 min-h-4" id="hrEndOfContractMonth">&nbsp;</p>
                <button type="button"
                        data-view="end-of-contract"
                        class="hr-view-btn text-sm text-blue-600 dark:text-blue-400 hover:text-blue-700 dark:hover:text-blue-300 font-medium cursor-pointer">
                    View →
                </button>
            </div>
        </div>
    </div>

    {{-- ROW 2 — Recent HR Activities --}}
    <div class="bg-white dark:bg-gray-700 rounded-2xl shadow-sm hover:shadow-lg transition-shadow duration-300 p-6 border border-gray-100 dark:border-gray-600 flex flex-col">
        <div class="flex items-center justify-between mb-6">
            <h3 class="text-lg font-semibold text-gray-800 dark:text-gray-100">Recent HR Activities</h3>
        </div>

        <div class="space-y-4 max-h-96 min-h-[12rem] overflow-y-auto pr-2 [scrollbar-width:thin] [scrollbar-color:#d1d5db_transparent] dark:[scrollbar-color:#6b7280_transparent]" id="hrActivities">
            <p class="text-sm text-gray-500 dark:text-gray-300">Loading...</p>
        </div>
    </div>
</div>