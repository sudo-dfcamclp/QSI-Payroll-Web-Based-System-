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
                         onerror="this.style.display='none'; this.parentElement.innerHTML='<i class=\'fa-solid fa-user text-green-600 dark:text-green-400 text-xl\'></i>';">
                @else
                    <i class="fa-solid fa-user text-green-600 dark:text-green-400 text-xl"></i>
                @endif
            </div>
        </div>
    </div>
</div>

{{-- ✅ Payroll Dashboard content — walang static header --}}
<div class="container mx-auto px-6 py-10 max-w-7xl">

    <!-- Dashboard Grid -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <!-- Left Column -->
        <div class="flex flex-col gap-6">
            <!-- Total Payroll -->
            <div class="bg-white dark:bg-gray-700 rounded-2xl shadow-sm hover:shadow-lg transition-shadow duration-300 p-6 border border-gray-100 dark:border-gray-600">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-sm text-gray-500 dark:text-gray-300">Total Payroll (Current)</p>
                        <h2 class="text-3xl font-bold text-gray-800 dark:text-gray-100 mt-2">₱2.4M</h2>
                    </div>
                    <div class="bg-green-100 dark:bg-green-900/30 text-green-600 dark:text-green-400 p-3 rounded-xl">
                        <i class="fa-solid fa-money-bill-wave text-xl"></i>
                    </div>
                </div>
                <p class="text-xs text-green-600 dark:text-green-400 mt-4">Ready for release</p>
            </div>

            <!-- Pending Cutoffs -->
            <div class="bg-white dark:bg-gray-700 rounded-2xl shadow-sm hover:shadow-lg transition-shadow duration-300 p-6 border border-gray-100 dark:border-gray-600">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-sm text-gray-500 dark:text-gray-300">Pending Cutoffs</p>
                        <h2 class="text-3xl font-bold text-gray-800 dark:text-gray-100 mt-2">2</h2>
                    </div>
                    <div class="bg-yellow-100 dark:bg-yellow-900/30 text-yellow-600 dark:text-yellow-400 p-3 rounded-xl">
                        <i class="fa-solid fa-calendar-clock text-xl"></i>
                    </div>
                </div>
                <p class="text-xs text-gray-500 dark:text-gray-300 mt-4">Ends on Nov 30</p>
            </div>

            <!-- Gov Contributions -->
            <div class="bg-white dark:bg-gray-700 rounded-2xl shadow-sm hover:shadow-lg transition-shadow duration-300 p-6 border border-gray-100 dark:border-gray-600">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-sm text-gray-500 dark:text-gray-300">Gov't Contributions</p>
                        <h2 class="text-3xl font-bold text-gray-800 dark:text-gray-100 mt-2">₱450K</h2>
                    </div>
                    <div class="bg-blue-100 dark:bg-blue-900/30 text-blue-600 dark:text-blue-400 p-3 rounded-xl">
                        <i class="fa-solid fa-building-columns text-xl"></i>
                    </div>
                </div>
                <p class="text-xs text-gray-500 dark:text-gray-300 mt-4">Due this week</p>
            </div>
        </div>

        <!-- Right Column -->
        <div class="lg:col-span-2 flex flex-col gap-6">
            <!-- Recent Payroll Runs -->
            <div class="bg-white dark:bg-gray-700 rounded-2xl shadow-sm hover:shadow-lg transition-shadow duration-300 p-6 border border-gray-100 dark:border-gray-600">
                <div class="flex items-center justify-between mb-6">
                    <h3 class="text-lg font-semibold text-gray-800 dark:text-gray-100">Recent Payroll Runs</h3>
                    <button type="button" class="text-sm text-blue-600 dark:text-blue-400 hover:text-blue-700 dark:hover:text-blue-300 font-medium">View All</button>
                </div>
                <div class="space-y-4">
                    <div class="flex items-center justify-between p-3 hover:bg-gray-50 dark:hover:bg-gray-600 rounded-lg transition">
                        <div class="flex items-center gap-4">
                            <div class="bg-green-100 dark:bg-green-900/30 text-green-600 dark:text-green-400 p-2 rounded-lg"><i class="fa-solid fa-check"></i></div>
                            <div>
                                <p class="font-medium text-gray-800 dark:text-gray-100">Regular Payroll (Nov 15)</p>
                                <p class="text-xs text-gray-500 dark:text-gray-300">Processed by Admin</p>
                            </div>
                        </div>
                        <span class="text-sm font-bold text-gray-800 dark:text-gray-100">₱1,200,000</span>
                    </div>
                    <div class="flex items-center justify-between p-3 hover:bg-gray-50 dark:hover:bg-gray-600 rounded-lg transition">
                        <div class="flex items-center gap-4">
                            <div class="bg-green-100 dark:bg-green-900/30 text-green-600 dark:text-green-400 p-2 rounded-lg"><i class="fa-solid fa-check"></i></div>
                            <div>
                                <p class="font-medium text-gray-800 dark:text-gray-100">Regular Payroll (Oct 31)</p>
                                <p class="text-xs text-gray-500 dark:text-gray-300">Processed by Admin</p>
                            </div>
                        </div>
                        <span class="text-sm font-bold text-gray-800 dark:text-gray-100">₱1,250,000</span>
                    </div>
                </div>
            </div>

            <!-- Payroll Progress -->
            <div class="bg-white dark:bg-gray-700 rounded-2xl shadow-sm hover:shadow-lg transition-shadow duration-300 p-6 border border-gray-100 dark:border-gray-600">
                <div class="flex items-center justify-between mb-6">
                    <h3 class="text-lg font-semibold text-gray-800 dark:text-gray-100">Processing Status</h3>
                    <button type="button" class="text-sm text-blue-600 dark:text-blue-400 hover:text-blue-700 dark:hover:text-blue-300 font-medium">Details</button>
                </div>
                <div class="space-y-4">
                    <div>
                        <div class="flex justify-between mb-1">
                            <span class="text-sm font-medium text-gray-700 dark:text-gray-200">Payslips Generated</span>
                            <span class="text-sm text-gray-500 dark:text-gray-300">85%</span>
                        </div>
                        <div class="w-full bg-gray-200 dark:bg-gray-600 rounded-full h-2">
                            <div class="bg-green-600 h-2 rounded-full" style="width: 85%"></div>
                        </div>
                    </div>
                    <div>
                        <div class="flex justify-between mb-1">
                            <span class="text-sm font-medium text-gray-700 dark:text-gray-200">Bank Transfers</span>
                            <span class="text-sm text-gray-500 dark:text-gray-300">50%</span>
                        </div>
                        <div class="w-full bg-gray-200 dark:bg-gray-600 rounded-full h-2">
                            <div class="bg-yellow-500 h-2 rounded-full" style="width: 50%"></div>
                        </div>
                    </div>
                    <div>
                        <div class="flex justify-between mb-1">
                            <span class="text-sm font-medium text-gray-700 dark:text-gray-200">Tax Remittances</span>
                            <span class="text-sm text-gray-500 dark:text-gray-300">10%</span>
                        </div>
                        <div class="w-full bg-gray-200 dark:bg-gray-600 rounded-full h-2">
                            <div class="bg-red-500 h-2 rounded-full" style="width: 10%"></div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>