{{-- resources/views/includes/layout/payroll-content.blade.php --}}
{{-- Payroll Dashboard — dynamic content para sa user_type = 5 (Payroll) --}}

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
                         onerror="this.onerror=null; this.style.display='none'; this.parentElement.innerHTML='<i class=&quot;fa-solid fa-user text-green-600 dark:text-green-400 text-xl&quot;></i>';">
                @else
                    <i class="fa-solid fa-user text-green-600 dark:text-green-400 text-xl"></i>
                @endif
            </div>
        </div>
    </div>
</div>

{{-- ✅ Payroll Dashboard content --}}
<div class="container mx-auto px-3 sm:px-4 md:px-6 lg:px-8 py-6 sm:py-8 max-w-7xl">

    <!-- Dashboard Grid — 3 left (maikli), 3 right (mahaba) -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">

        <!-- LEFT COLUMN — 3 cards -->
        <div class="flex flex-col gap-6">

            <!-- This Month Done Payroll -->
            <div class="bg-white dark:bg-gray-700 rounded-2xl shadow-sm hover:shadow-lg transition-shadow duration-300 p-6 border border-gray-100 dark:border-gray-600">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-sm text-gray-500 dark:text-gray-300">This Month Done Payroll</p>
                        <h2 class="text-3xl font-bold text-gray-800 dark:text-gray-100 mt-2" id="payrollThisMonthTotal">0</h2>
                        <p class="text-xs text-gray-400 dark:text-gray-500 mt-1" id="payrollThisMonthMonth">—</p>
                    </div>
                    <div class="bg-green-100 dark:bg-green-900/30 text-green-600 dark:text-green-400 p-3 rounded-xl">
                        <i class="fa-solid fa-money-bill-wave text-xl"></i>
                    </div>
                </div>
                <div class="mt-4 flex items-center justify-between">
                    <p class="text-xs text-gray-400 dark:text-gray-500" id="payrollThisMonthCount">0 clients</p>
                    <button type="button"
                            class="payroll-view-btn text-xs font-semibold text-blue-600 dark:text-blue-400 hover:underline"
                            data-view="this-month"
                            data-title="This Month Done Payroll">
                        View
                    </button>
                </div>
            </div>

            <!-- Active Employees -->
            <div class="bg-white dark:bg-gray-700 rounded-2xl shadow-sm hover:shadow-lg transition-shadow duration-300 p-6 border border-gray-100 dark:border-gray-600">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-sm text-gray-500 dark:text-gray-300">Active Employees</p>
                        <h2 class="text-3xl font-bold text-gray-800 dark:text-gray-100 mt-2" id="payrollActiveEmployeesTotal">0</h2>
                        <p class="text-xs text-gray-400 dark:text-gray-500 mt-1">All clients</p>
                    </div>
                    <div class="bg-blue-100 dark:bg-blue-900/30 text-blue-600 dark:text-blue-400 p-3 rounded-xl">
                        <i class="fa-solid fa-users text-xl"></i>
                    </div>
                </div>
                <div class="mt-4 flex items-center justify-between">
                    <p class="text-xs text-gray-400 dark:text-gray-500">Active employees</p>
                    <button type="button"
                            class="payroll-view-btn text-xs font-semibold text-blue-600 dark:text-blue-400 hover:underline"
                            data-view="active-employees"
                            data-title="Active Employees">
                        View
                    </button>
                </div>
            </div>

            <!-- Last Payroll Run -->
            <div class="bg-white dark:bg-gray-700 rounded-2xl shadow-sm hover:shadow-lg transition-shadow duration-300 p-6 border border-gray-100 dark:border-gray-600">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-sm text-gray-500 dark:text-gray-300">Last Payroll Run</p>
                        <h2 class="text-3xl font-bold text-gray-800 dark:text-gray-100 mt-2" id="payrollLastRunDate">—</h2>
                        <p class="text-xs text-gray-400 dark:text-gray-500 mt-1" id="payrollLastRunInfo">—</p>
                    </div>
                    <div class="bg-purple-100 dark:bg-purple-900/30 text-purple-600 dark:text-purple-400 p-3 rounded-xl">
                        <i class="fa-solid fa-clock-rotate-left text-xl"></i>
                    </div>
                </div>
                <div class="mt-4 flex items-center justify-between">
                    <p class="text-xs text-gray-400 dark:text-gray-500">Latest completed payroll</p>
                    <span class="text-xs text-gray-400 dark:text-gray-500">Latest</span>
                </div>
            </div>

        </div>

        <!-- RIGHT COLUMN — 3 cards (mahaba) -->
        <div class="lg:col-span-2 flex flex-col gap-6">

            <!-- Pending Cutoffs -->
            <div class="bg-white dark:bg-gray-700 rounded-2xl shadow-sm hover:shadow-lg transition-shadow duration-300 p-6 border border-gray-100 dark:border-gray-600">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-sm text-gray-500 dark:text-gray-300">Pending Cutoffs</p>
                        <h2 class="text-3xl font-bold text-gray-800 dark:text-gray-100 mt-2" id="payrollPendingCutoffsTotal">0</h2>
                        <p class="text-xs text-gray-400 dark:text-gray-500 mt-1">Open cutoffs</p>
                    </div>
                    <div class="bg-yellow-100 dark:bg-yellow-900/30 text-yellow-600 dark:text-yellow-400 p-3 rounded-xl">
                        <i class="fa-solid fa-calendar-clock text-xl"></i>
                    </div>
                </div>

                <!-- This Month / Overdue -->
                <div class="mt-4 grid grid-cols-2 gap-3">
                    <div class="rounded-xl bg-blue-50 px-4 py-3 dark:bg-blue-900/20">
                        <p class="text-xs text-blue-600 dark:text-blue-300">This Month Cutoff</p>
                        <p class="mt-1 text-xl font-bold text-blue-700 dark:text-blue-200" id="payrollPendingCutoffsThisMonth">0</p>
                    </div>
                    <div class="rounded-xl bg-red-50 px-4 py-3 dark:bg-red-900/20">
                        <p class="text-xs text-red-600 dark:text-red-300">Overdue</p>
                        <p class="mt-1 text-xl font-bold text-red-700 dark:text-red-200" id="payrollPendingCutoffsOverdue">0</p>
                    </div>
                </div>

                <div class="mt-4 flex items-center justify-between">
                    <p class="text-xs text-gray-400 dark:text-gray-500">Cutoffs still open</p>
                    <button type="button"
                            class="payroll-view-btn text-xs font-semibold text-blue-600 dark:text-blue-400 hover:underline"
                            data-view="pending-cutoffs"
                            data-title="Pending Cutoffs">
                        View
                    </button>
                </div>
            </div>

            <!-- Pending Employees -->
            <div class="bg-white dark:bg-gray-700 rounded-2xl shadow-sm hover:shadow-lg transition-shadow duration-300 p-6 border border-gray-100 dark:border-gray-600">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-sm text-gray-500 dark:text-gray-300">Pending Employees</p>
                        <h2 class="text-3xl font-bold text-gray-800 dark:text-gray-100 mt-2" id="payrollPendingEmployeesTotal">0</h2>
                        <p class="text-xs text-gray-400 dark:text-gray-500 mt-1">Across open cutoffs</p>
                    </div>
                    <div class="bg-orange-100 dark:bg-orange-900/30 text-orange-600 dark:text-orange-400 p-3 rounded-xl">
                        <i class="fa-solid fa-hourglass-half text-xl"></i>
                    </div>
                </div>

                <!-- This Month / Overdue -->
                <div class="mt-4 grid grid-cols-2 gap-3">
                    <div class="rounded-xl bg-blue-50 px-4 py-3 dark:bg-blue-900/20">
                        <p class="text-xs text-blue-600 dark:text-blue-300">This Month Cutoff</p>
                        <p class="mt-1 text-xl font-bold text-blue-700 dark:text-blue-200" id="payrollPendingEmployeesThisMonth">0</p>
                    </div>
                    <div class="rounded-xl bg-red-50 px-4 py-3 dark:bg-red-900/20">
                        <p class="text-xs text-red-600 dark:text-red-300">Overdue</p>
                        <p class="mt-1 text-xl font-bold text-red-700 dark:text-red-200" id="payrollPendingEmployeesOverdue">0</p>
                    </div>
                </div>

                <div class="mt-4 flex items-center justify-between">
                    <p class="text-xs text-gray-400 dark:text-gray-500">Pending payrolls</p>
                    <button type="button"
                            class="payroll-view-btn text-xs font-semibold text-blue-600 dark:text-blue-400 hover:underline"
                            data-view="pending-employees"
                            data-title="Pending Employees">
                        View
                    </button>
                </div>
            </div>

            <!-- Activity Logs (Payroll users lang) -->
            <div class="bg-white dark:bg-gray-700 rounded-2xl shadow-sm hover:shadow-lg transition-shadow duration-300 p-6 border border-gray-100 dark:border-gray-600">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-sm text-gray-500 dark:text-gray-300">Activity Logs</p>
                        {{-- ✅ Tinanggal ang <h2 id="payrollActivityTotal"> — wala nang total counter --}}
                        <p class="text-xs text-gray-400 dark:text-gray-500 mt-1">Payroll user activities</p>
                    </div>
                    <div class="bg-teal-100 dark:bg-teal-900/30 text-teal-600 dark:text-teal-400 p-3 rounded-xl">
                        <i class="fa-solid fa-clipboard-list text-xl"></i>
                    </div>
                </div>

                <!-- Latest 5 -->
                <div class="mt-4 space-y-2" id="payrollActivityList">
                    <p class="text-sm text-gray-500 dark:text-gray-300">Loading...</p>
                </div>

                <div class="mt-4 flex items-center justify-between">
                    <p class="text-xs text-gray-400 dark:text-gray-500">Latest 5 activities</p>
                    <button type="button"
                            class="payroll-view-btn text-xs font-semibold text-blue-600 dark:text-blue-400 hover:underline"
                            data-view="activity-logs"
                            data-title="Activity Logs">
                        View
                    </button>
                </div>
            </div>

        </div>
    </div>
</div>