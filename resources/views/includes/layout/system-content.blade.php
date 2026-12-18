{{-- resources/views/includes/layout/system-content.blade.php --}}
{{-- System Dashboard — dynamic content para sa user_type = 2 (Super Admin / System) --}}

@php
    $typeId = (int) Auth::user()->user_type;

    $displayName = Auth::user()->username
        ?? Auth::user()->email
        ?? 'User';

    $roleLabel = match ($typeId) {
        1 => 'Not Assigned',
        2 => 'Super Admin',
        3 => 'Admin',
        4 => 'HR',
        5 => 'Payroll',
        default => 'User',
    };

    $dashboardTitle = match ($typeId) {
        2 => 'System Dashboard',
        3 => 'Admin Dashboard',
        4 => 'HR Dashboard',
        5 => 'Payroll Dashboard',
        default => 'Dashboard',
    };

    $profilePhoto = Auth::user()->profile ?? null;
    $profileUrl = $profilePhoto
        ? \Storage::disk('public')->url($profilePhoto)
        : null;
@endphp

{{-- ✅ CENTRALIZED DASHBOARD HEADER --}}
<div class="container mx-auto px-3 sm:px-4 md:px-6 lg:px-8 pt-4 sm:pt-6 max-w-7xl">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 rounded-2xl px-4 sm:px-6 py-4">
        <div class="flex-1">
            <h1 class="text-2xl sm:text-3xl font-bold text-gray-800 dark:text-gray-100" id="dashboardTitle">
                {{ $dashboardTitle }}
            </h1>
            <p class="text-sm text-gray-500 dark:text-gray-300 mt-1" id="dashboardWelcome">
                Loading...
            </p>
        </div>

        <div class="flex items-center gap-3 shrink-0">
            <div class="text-right hidden sm:block">
                <p class="text-xl font-semibold text-gray-800 dark:text-gray-100" id="headerUserName">
                    {{ $displayName }}
                </p>
                <p class="text-xs text-gray-500 dark:text-gray-400" id="headerUserRole">
                    {{ $roleLabel }}
                </p>
            </div>
            <div class="w-24 h-24 rounded-full bg-green-100 dark:bg-green-900/30 flex items-center justify-center overflow-hidden border-2 border-green-500" id="headerAvatar">
                @if($profileUrl)
                    <img src="{{ $profileUrl }}"
                         alt="Profile"
                         class="w-full h-full object-cover"
                         onerror="this.style.display='none'; this.parentElement.innerHTML='<i class=\'fa-solid fa-user text-green-600 dark:text-green-400 text-xl\'></i>';">
                @else
                    <i class="fa-solid fa-user text-green-600 dark:text-green-400 text-xl"></i>
                @endif
            </div>
        </div>
    </div>
</div>

{{-- ✅ System Dashboard content --}}
<div class="container mx-auto px-3 sm:px-4 md:px-6 lg:px-8 py-6 sm:py-8 max-w-7xl" id="systemDashboardRoot">

    <!-- Dashboard Grid -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">

        <!-- Left Column -->
        <div class="flex flex-col gap-6">

            <!-- Active Users -->
            <div class="bg-white dark:bg-gray-700 rounded-2xl shadow-sm hover:shadow-lg transition-shadow duration-300 p-6 border border-gray-100 dark:border-gray-600">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-sm text-gray-500 dark:text-gray-300">Active System Users</p>
                        <h2 class="text-3xl font-bold text-gray-800 dark:text-gray-100 mt-2" id="systemActiveUsersCount">—</h2>
                    </div>
                    <div class="bg-green-100 dark:bg-green-900/30 text-green-600 dark:text-green-400 p-3 rounded-xl">
                        <i class="fa-solid fa-user-shield text-xl"></i>
                    </div>
                </div>
                <p class="text-xs text-green-600 dark:text-green-400 mt-4" id="systemActiveUsersStatus">All systems normal</p>
            </div>

            <!-- DB Size -->
            <div class="bg-white dark:bg-gray-700 rounded-2xl shadow-sm hover:shadow-lg transition-shadow duration-300 p-6 border border-gray-100 dark:border-gray-600">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-sm text-gray-500 dark:text-gray-300">Database Size</p>
                        <h2 class="text-3xl font-bold text-gray-800 dark:text-gray-100 mt-2" id="systemDatabaseSize">—</h2>
                    </div>
                    <div class="bg-blue-100 dark:bg-blue-900/30 text-blue-600 dark:text-blue-400 p-3 rounded-xl">
                        <i class="fa-solid fa-database text-xl"></i>
                    </div>
                </div>
                <p class="text-xs text-gray-500 dark:text-gray-300 mt-4" id="systemDatabaseSizeNote">Capacity usage</p>
            </div>

            <!-- Error Logs -->
            <div class="bg-white dark:bg-gray-700 rounded-2xl shadow-sm hover:shadow-lg transition-shadow duration-300 p-6 border border-gray-100 dark:border-gray-600">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-sm text-gray-500 dark:text-gray-300">System Errors</p>
                        <h2 class="text-3xl font-bold text-red-600 dark:text-red-400 mt-2" id="systemErrorCount">—</h2>
                    </div>
                    <div class="bg-red-100 dark:bg-red-900/30 text-red-600 dark:text-red-400 p-3 rounded-xl">
                        <i class="fa-solid fa-triangle-exclamation text-xl"></i>
                    </div>
                </div>
                <p class="text-xs text-red-500 dark:text-red-400 mt-4" id="systemErrorStatus">Requires attention</p>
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
</div>