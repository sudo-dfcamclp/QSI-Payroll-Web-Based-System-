{{-- resources/views/includes/layout/system-content.blade.php --}}
{{-- System Dashboard — dynamic content para sa user_type = 2 (Super Admin / System) --}}

{{-- ✅ CENTRALIZED DASHBOARD HEADER (shared partial) --}}
@include('includes.layout.partials.dashboard-header')

{{-- ✅ System Dashboard content --}}
<div class="container mx-auto px-3 sm:px-4 md:px-6 lg:px-8 py-6 sm:py-8 max-w-7xl space-y-6" id="systemDashboardRoot">

    {{-- ROW 1 — Stat cards (pantay ang taas) --}}
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-6 items-stretch">

        <!-- Active Users -->
        <div class="h-full bg-white dark:bg-gray-700 rounded-2xl shadow-sm hover:shadow-lg hover:-translate-y-0.5 transition-all duration-300 p-6 border border-gray-100 dark:border-gray-600 flex flex-col justify-between">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm text-gray-500 dark:text-gray-300">Active System Users</p>
                    <h2 class="text-3xl font-bold text-gray-800 dark:text-gray-100 mt-2" id="systemActiveUsersCount">—</h2>
                </div>
                <div class="shrink-0 bg-green-100 dark:bg-green-900/30 text-green-600 dark:text-green-400 p-3 rounded-xl">
                    <i class="fa-solid fa-user-shield text-xl"></i>
                </div>
            </div>
            <p class="text-xs text-green-600 dark:text-green-400 mt-4" id="systemActiveUsersStatus">All systems normal</p>
        </div>

        <!-- DB Size -->
        <div class="h-full bg-white dark:bg-gray-700 rounded-2xl shadow-sm hover:shadow-lg hover:-translate-y-0.5 transition-all duration-300 p-6 border border-gray-100 dark:border-gray-600 flex flex-col justify-between">
            <div class="flex items-center justify-between">
                <div class="min-w-0">
                    <p class="text-sm text-gray-500 dark:text-gray-300">Database Size</p>
                    <h2 class="text-3xl font-bold text-gray-800 dark:text-gray-100 mt-2 truncate" id="systemDatabaseSize">—</h2>
                </div>
                <div class="shrink-0 bg-blue-100 dark:bg-blue-900/30 text-blue-600 dark:text-blue-400 p-3 rounded-xl">
                    <i class="fa-solid fa-database text-xl"></i>
                </div>
            </div>
            <p class="text-xs text-gray-500 dark:text-gray-300 mt-4" id="systemDatabaseSizeNote">Capacity usage</p>
        </div>

        <!-- Error Logs -->
        <div class="h-full sm:col-span-2 lg:col-span-1 bg-white dark:bg-gray-700 rounded-2xl shadow-sm hover:shadow-lg hover:-translate-y-0.5 transition-all duration-300 p-6 border border-gray-100 dark:border-gray-600 flex flex-col justify-between">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm text-gray-500 dark:text-gray-300">System Errors</p>
                    <h2 class="text-3xl font-bold text-red-600 dark:text-red-400 mt-2" id="systemErrorCount">—</h2>
                </div>
                <div class="shrink-0 bg-red-100 dark:bg-red-900/30 text-red-600 dark:text-red-400 p-3 rounded-xl">
                    <i class="fa-solid fa-triangle-exclamation text-xl"></i>
                </div>
            </div>
            <p class="text-xs text-red-500 dark:text-red-400 mt-4" id="systemErrorStatus">Requires attention</p>
        </div>
    </div>

    {{-- ROW 2 — Audit Logs + Server Health (pantay ang taas) --}}
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 items-stretch">

        <!-- Audit Logs -->
        <div class="h-full bg-white dark:bg-gray-700 rounded-2xl shadow-sm hover:shadow-lg transition-shadow duration-300 p-6 border border-gray-100 dark:border-gray-600 flex flex-col">
            <div class="flex items-center justify-between mb-6">
                <h3 class="text-lg font-semibold text-gray-800 dark:text-gray-100">System Audit Logs</h3>
                <button type="button" id="systemViewFullLogBtn"
                        class="text-sm text-blue-600 dark:text-blue-400 hover:text-blue-700 dark:hover:text-blue-300 font-medium cursor-pointer">
                    View Full Log →
                </button>
            </div>
          <div id="systemAuditLogsContainer" class="flex-1 min-h-[14rem] max-h-80 space-y-4 font-mono text-xs overflow-y-auto pr-2 [scrollbar-width:thin] [scrollbar-color:#d1d5db_transparent] dark:[scrollbar-color:#6b7280_transparent] [&_.overflow-y-auto]:overflow-visible [&_[class*='max-h-']]:max-h-none">
    <div class="p-3 rounded-lg bg-gray-50 dark:bg-gray-800 text-gray-500 dark:text-gray-400 border border-gray-200 dark:border-gray-600">
        Loading audit logs...
    </div>
</div>
        </div>

        <!-- Server Health -->
        <div class="h-full bg-white dark:bg-gray-700 rounded-2xl shadow-sm hover:shadow-lg transition-shadow duration-300 p-6 border border-gray-100 dark:border-gray-600 flex flex-col">
            <div class="flex items-center justify-between mb-6">
                <h3 class="text-lg font-semibold text-gray-800 dark:text-gray-100">Server Health</h3>
                <button type="button" id="systemDiagnosticsBtn"
                        class="text-sm text-blue-600 dark:text-blue-400 hover:text-blue-700 dark:hover:text-blue-300 font-medium cursor-pointer">
                    Diagnostics →
                </button>
            </div>

            <div class="flex-1 flex flex-col justify-around gap-6">

                <div>
                    <div class="flex justify-between mb-1">
                        <span class="text-sm font-medium text-gray-700 dark:text-gray-200">CPU Usage</span>
                        <span class="text-sm text-gray-500 dark:text-gray-300" id="systemCpuUsageText">0%</span>
                    </div>
                    <div class="w-full bg-gray-200 dark:bg-gray-600 rounded-full h-2">
                        <div id="systemCpuUsageBar" class="bg-green-600 h-2 rounded-full transition-all duration-300" style="width: 0%"></div>
                    </div>
                </div>

                <div>
                    <div class="flex justify-between mb-1">
                        <span class="text-sm font-medium text-gray-700 dark:text-gray-200">RAM Usage</span>
                        <span class="text-sm text-gray-500 dark:text-gray-300" id="systemRamUsageText">0%</span>
                    </div>
                    <div class="w-full bg-gray-200 dark:bg-gray-600 rounded-full h-2">
                        <div id="systemRamUsageBar" class="bg-orange-500 h-2 rounded-full transition-all duration-300" style="width: 0%"></div>
                    </div>
                </div>

                <div>
                    <div class="flex justify-between mb-1">
                        <span class="text-sm font-medium text-gray-700 dark:text-gray-200">Disk Space</span>
                        <span class="text-sm text-gray-500 dark:text-gray-300" id="systemDiskUsageText">0%</span>
                    </div>
                    <div class="w-full bg-gray-200 dark:bg-gray-600 rounded-full h-2">
                        <div id="systemDiskUsageBar" class="bg-blue-600 h-2 rounded-full transition-all duration-300" style="width: 0%"></div>
                    </div>
                </div>

            </div>
        </div>
    </div>
</div>