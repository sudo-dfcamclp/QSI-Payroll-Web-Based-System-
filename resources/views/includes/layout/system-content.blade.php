{{-- resources/views/includes/layout/system-content.blade.php --}}
{{-- System Dashboard — dynamic content para sa user_type = 2 (Super Admin / System) --}}

<div class="container mx-auto px-6 py-10 max-w-7xl" id="systemDashboardRoot">

    <!-- Page Header -->
    <div class="mb-8">
        <h1 class="text-3xl font-bold text-gray-800 dark:text-gray-100" id="systemDashboardTitle">
            System Dashboard
        </h1>
        <p class="text-gray-500 dark:text-gray-300 mt-1" id="systemDashboardWelcome">
            Loading...
        </p>
    </div>

    <!-- Dashboard Grid -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">

        <!-- Left Column -->
        <div class="flex flex-col gap-6">

            <!-- Active Users -->
            <div class="bg-white dark:bg-gray-700 rounded-2xl shadow-sm hover:shadow-lg transition-shadow duration-300 p-6 border border-gray-100 dark:border-gray-600">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-sm text-gray-500 dark:text-gray-300">Active System Users</p>
                        <h2 class="text-3xl font-bold text-gray-800 dark:text-gray-100 mt-2" id="systemActiveUsersCount">
                            —
                        </h2>
                    </div>
                    <div class="bg-green-100 dark:bg-green-900/30 text-green-600 dark:text-green-400 p-3 rounded-xl">
                        <i class="fa-solid fa-user-shield text-xl"></i>
                    </div>
                </div>
                <p class="text-xs text-green-600 dark:text-green-400 mt-4" id="systemActiveUsersStatus">
                    All systems normal
                </p>
            </div>

            <!-- DB Size -->
            <div class="bg-white dark:bg-gray-700 rounded-2xl shadow-sm hover:shadow-lg transition-shadow duration-300 p-6 border border-gray-100 dark:border-gray-600">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-sm text-gray-500 dark:text-gray-300">Database Size</p>
                        <h2 class="text-3xl font-bold text-gray-800 dark:text-gray-100 mt-2" id="systemDatabaseSize">
                            —
                        </h2>
                    </div>
                    <div class="bg-blue-100 dark:bg-blue-900/30 text-blue-600 dark:text-blue-400 p-3 rounded-xl">
                        <i class="fa-solid fa-database text-xl"></i>
                    </div>
                </div>
                <p class="text-xs text-gray-500 dark:text-gray-300 mt-4" id="systemDatabaseSizeNote">
                    Capacity usage
                </p>
            </div>

            <!-- Error Logs -->
            <div class="bg-white dark:bg-gray-700 rounded-2xl shadow-sm hover:shadow-lg transition-shadow duration-300 p-6 border border-gray-100 dark:border-gray-600">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-sm text-gray-500 dark:text-gray-300">System Errors</p>
                        <h2 class="text-3xl font-bold text-red-600 dark:text-red-400 mt-2" id="systemErrorCount">
                            —
                        </h2>
                    </div>
                    <div class="bg-red-100 dark:bg-red-900/30 text-red-600 dark:text-red-400 p-3 rounded-xl">
                        <i class="fa-solid fa-triangle-exclamation text-xl"></i>
                    </div>
                </div>
                <p class="text-xs text-red-500 dark:text-red-400 mt-4" id="systemErrorStatus">
                    Requires attention
                </p>
            </div>
        </div>

        <!-- Right Column -->
        <div class="lg:col-span-2 flex flex-col gap-6">

            <!-- Audit Logs -->
            <div class="bg-white dark:bg-gray-700 rounded-2xl shadow-sm hover:shadow-lg transition-shadow duration-300 p-6 border border-gray-100 dark:border-gray-600">
                <div class="flex items-center justify-between mb-6">
                    <h3 class="text-lg font-semibold text-gray-800 dark:text-gray-100">System Audit Logs</h3>
                    <button type="button" id="systemViewFullLogBtn"
                            class="text-sm text-blue-600 dark:text-blue-400 hover:text-blue-700 dark:hover:text-blue-300 font-medium cursor-pointer">
                        View Full Log
                    </button>
                </div>
                <div id="systemAuditLogsContainer" class="space-y-4 font-mono text-xs">
                    <div class="p-3 rounded-lg bg-gray-50 dark:bg-gray-800 text-gray-500 dark:text-gray-400 border border-gray-200 dark:border-gray-600">
                        Loading audit logs...
                    </div>
                </div>
            </div>

            <!-- Server Health -->
            <div class="bg-white dark:bg-gray-700 rounded-2xl shadow-sm hover:shadow-lg transition-shadow duration-300 p-6 border border-gray-100 dark:border-gray-600">
                <div class="flex items-center justify-between mb-6">
                    <h3 class="text-lg font-semibold text-gray-800 dark:text-gray-100">Server Health</h3>
                    <button type="button" id="systemDiagnosticsBtn"
                            class="text-sm text-blue-600 dark:text-blue-400 hover:text-blue-700 dark:hover:text-blue-300 font-medium cursor-pointer">
                        Diagnostics
                    </button>
                </div>
                <div class="space-y-4">

                    <!-- CPU -->
                    <div>
                        <div class="flex justify-between mb-1">
                            <span class="text-sm font-medium text-gray-700 dark:text-gray-200">CPU Usage</span>
                            <span class="text-sm text-gray-500 dark:text-gray-300" id="systemCpuUsageText">0%</span>
                        </div>
                        <div class="w-full bg-gray-200 dark:bg-gray-600 rounded-full h-2">
                            <div id="systemCpuUsageBar" class="bg-green-600 h-2 rounded-full transition-all duration-300" style="width: 0%"></div>
                        </div>
                    </div>

                    <!-- RAM -->
                    <div>
                        <div class="flex justify-between mb-1">
                            <span class="text-sm font-medium text-gray-700 dark:text-gray-200">RAM Usage</span>
                            <span class="text-sm text-gray-500 dark:text-gray-300" id="systemRamUsageText">0%</span>
                        </div>
                        <div class="w-full bg-gray-200 dark:bg-gray-600 rounded-full h-2">
                            <div id="systemRamUsageBar" class="bg-orange-500 h-2 rounded-full transition-all duration-300" style="width: 0%"></div>
                        </div>
                    </div>

                    <!-- Disk -->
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
</div>