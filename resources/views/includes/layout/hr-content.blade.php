{{-- Shared header: title, welcome, username/role, profile picture --}}
@include('includes.layout.partials.dashboard-header')

<div class="container mx-auto px-3 sm:px-4 md:px-6 lg:px-8 py-6 max-w-7xl"
     id="hrDashboard"
     data-endpoint="{{ route('api.dashboard') }}">
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">

        {{-- Left column: stat cards --}}
        <div class="flex flex-col gap-6">
            {{-- Total Employees --}}
            <div class="bg-white dark:bg-gray-700 rounded-2xl shadow-sm hover:shadow-lg transition-shadow duration-300 p-6 border border-gray-100 dark:border-gray-600">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-sm text-gray-500 dark:text-gray-300">Total Employees</p>
                        <h2 class="text-3xl font-bold text-gray-800 dark:text-gray-100 mt-2" id="hrTotalEmployees">&mdash;</h2>
                    </div>
                    <div class="bg-blue-100 dark:bg-blue-900/30 text-blue-600 dark:text-blue-400 p-3 rounded-xl">
                        <i class="fa-solid fa-users text-xl"></i>
                    </div>
                </div>
                <p class="text-xs text-green-600 dark:text-green-400 mt-4" id="hrNewThisMonth">&nbsp;</p>
            </div>

            {{-- Contracts Expiring --}}
            <div class="bg-white dark:bg-gray-700 rounded-2xl shadow-sm hover:shadow-lg transition-shadow duration-300 p-6 border border-gray-100 dark:border-gray-600">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-sm text-gray-500 dark:text-gray-300">Contracts Expiring</p>
                        <h2 class="text-3xl font-bold text-gray-800 dark:text-gray-100 mt-2" id="hrContractsExpiring">&mdash;</h2>
                    </div>
                    <div class="bg-orange-100 dark:bg-orange-900/30 text-orange-600 dark:text-orange-400 p-3 rounded-xl">
                        <i class="fa-solid fa-triangle-exclamation text-xl"></i>
                    </div>
                </div>
                <p class="text-xs text-gray-500 dark:text-gray-300 mt-4" id="hrContractsExpiringNote">&nbsp;</p>
            </div>

            {{-- End of Contract This Month --}}
            <div class="bg-white dark:bg-gray-700 rounded-2xl shadow-sm hover:shadow-lg transition-shadow duration-300 p-6 border border-gray-100 dark:border-gray-600">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-sm text-gray-500 dark:text-gray-300">End of Contract This Month</p>
                        <h2 class="text-3xl font-bold text-gray-800 dark:text-gray-100 mt-2" id="hrEndOfContractTotal">&mdash;</h2>
                    </div>
                    <div class="bg-red-100 dark:bg-red-900/30 text-red-600 dark:text-red-400 p-3 rounded-xl">
                        <i class="fa-solid fa-calendar-xmark text-xl"></i>
                    </div>
                </div>
                <div class="flex items-center justify-between mt-4">
                    <p class="text-xs text-gray-500 dark:text-gray-300" id="hrEndOfContractMonth">&nbsp;</p>
                    <button type="button"
                            data-view="end-of-contract"
                            class="hr-view-btn text-sm text-blue-600 dark:text-blue-400 hover:text-blue-700 dark:hover:text-blue-300 font-medium cursor-pointer">
                        View
                    </button>
                </div>
            </div>
        </div>

        {{-- Right column: recent activities --}}
        <div class="lg:col-span-2 flex flex-col gap-6">
            <div class="bg-white dark:bg-gray-700 rounded-2xl shadow-sm hover:shadow-lg transition-shadow duration-300 p-6 border border-gray-100 dark:border-gray-600">
                <div class="flex items-center justify-between mb-6">
                    <h3 class="text-lg font-semibold text-gray-800 dark:text-gray-100">Recent HR Activities</h3>
                </div>

                <div class="space-y-4" id="hrActivities">
                    <p class="text-sm text-gray-500 dark:text-gray-300">Loading...</p>
                </div>
            </div>
        </div>

    </div>
</div>