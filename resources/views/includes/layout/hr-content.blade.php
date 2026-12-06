<div class="container mx-auto px-6 py-10 max-w-7xl">
    <!-- Page Header -->
    <div class="mb-8">
        <h1 class="text-3xl font-bold text-gray-800 dark:text-gray-100">HR Dashboard</h1>
        <p class="text-gray-500 dark:text-gray-300 mt-1">Overview of employee management and recruitment.</p>
    </div>

    <!-- Dashboard Grid -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <!-- Left Column -->
        <div class="flex flex-col gap-6">
            <!-- Total Employees -->
            <div class="bg-white dark:bg-gray-700 rounded-2xl shadow-sm hover:shadow-lg transition-shadow duration-300 p-6 border border-gray-100 dark:border-gray-600">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-sm text-gray-500 dark:text-gray-300">Total Employees</p>
                        <h2 class="text-3xl font-bold text-gray-800 dark:text-gray-100 mt-2">1,248</h2>
                    </div>
                    <div class="bg-blue-100 dark:bg-blue-900/30 text-blue-600 dark:text-blue-400 p-3 rounded-xl">
                        <i class="fa-solid fa-users text-xl"></i>
                    </div>
                </div>
                <p class="text-xs text-green-600 dark:text-green-400 mt-4">↑ 12 new this month</p>
            </div>

            <!-- Pending Leaves -->
            <div class="bg-white dark:bg-gray-700 rounded-2xl shadow-sm hover:shadow-lg transition-shadow duration-300 p-6 border border-gray-100 dark:border-gray-600">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-sm text-gray-500 dark:text-gray-300">Pending Leaves</p>
                        <h2 class="text-3xl font-bold text-gray-800 dark:text-gray-100 mt-2">34</h2>
                    </div>
                    <div class="bg-orange-100 dark:bg-orange-900/30 text-orange-600 dark:text-orange-400 p-3 rounded-xl">
                        <i class="fa-solid fa-calendar-minus text-xl"></i>
                    </div>
                </div>
                <p class="text-xs text-red-500 dark:text-red-400 mt-4">↓ 5 need urgent approval</p>
            </div>

            <!-- New Applicants -->
            <div class="bg-white dark:bg-gray-700 rounded-2xl shadow-sm hover:shadow-lg transition-shadow duration-300 p-6 border border-gray-100 dark:border-gray-600">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-sm text-gray-500 dark:text-gray-300">New Applicants</p>
                        <h2 class="text-3xl font-bold text-gray-800 dark:text-gray-100 mt-2">12</h2>
                    </div>
                    <div class="bg-purple-100 dark:bg-purple-900/30 text-purple-600 dark:text-purple-400 p-3 rounded-xl">
                        <i class="fa-solid fa-user-plus text-xl"></i>
                    </div>
                </div>
                <p class="text-xs text-gray-500 dark:text-gray-300 mt-4">For initial interview</p>
            </div>
        </div>

        <!-- Right Column -->
        <div class="lg:col-span-2 flex flex-col gap-6">
            <!-- Recent HR Activity -->
            <div class="bg-white dark:bg-gray-700 rounded-2xl shadow-sm hover:shadow-lg transition-shadow duration-300 p-6 border border-gray-100 dark:border-gray-600">
                <div class="flex items-center justify-between mb-6">
                    <h3 class="text-lg font-semibold text-gray-800 dark:text-gray-100">Recent HR Activities</h3>
                    <button type="button" class="text-sm text-blue-600 dark:text-blue-400 hover:text-blue-700 dark:hover:text-blue-300 font-medium">View All</button>
                </div>
                <div class="space-y-4">
                    <div class="flex items-center gap-4 p-3 hover:bg-gray-50 dark:hover:bg-gray-600 rounded-lg transition">
                        <div class="bg-blue-100 dark:bg-blue-900/30 text-blue-600 dark:text-blue-400 p-2 rounded-lg"><i class="fa-solid fa-briefcase"></i></div>
                        <div class="flex-1">
                            <p class="font-medium text-gray-800 dark:text-gray-100">New employee onboarded: Maria Santos</p>
                            <p class="text-xs text-gray-500 dark:text-gray-300">Today at 9:30 AM</p>
                        </div>
                    </div>
                    <div class="flex items-center gap-4 p-3 hover:bg-gray-50 dark:hover:bg-gray-600 rounded-lg transition">
                        <div class="bg-green-100 dark:bg-green-900/30 text-green-600 dark:text-green-400 p-2 rounded-lg"><i class="fa-solid fa-check"></i></div>
                        <div class="flex-1">
                            <p class="font-medium text-gray-800 dark:text-gray-100">Leave request approved: John Doe</p>
                            <p class="text-xs text-gray-500 dark:text-gray-300">Yesterday at 3:15 PM</p>
                        </div>
                    </div>
                    <div class="flex items-center gap-4 p-3 hover:bg-gray-50 dark:hover:bg-gray-600 rounded-lg transition">
                        <div class="bg-orange-100 dark:bg-orange-900/30 text-orange-600 dark:text-orange-400 p-2 rounded-lg"><i class="fa-solid fa-triangle-exclamation"></i></div>
                        <div class="flex-1">
                            <p class="font-medium text-gray-800 dark:text-gray-100">3 Contracts expiring next week</p>
                            <p class="text-xs text-gray-500 dark:text-gray-300">Action required</p>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Recruitment Pipeline -->
            <div class="bg-white dark:bg-gray-700 rounded-2xl shadow-sm hover:shadow-lg transition-shadow duration-300 p-6 border border-gray-100 dark:border-gray-600">
                <div class="flex items-center justify-between mb-6">
                    <h3 class="text-lg font-semibold text-gray-800 dark:text-gray-100">Recruitment Pipeline</h3>
                    <button type="button" class="text-sm text-blue-600 dark:text-blue-400 hover:text-blue-700 dark:hover:text-blue-300 font-medium">Details</button>
                </div>
                <div class="space-y-4">
                    <div>
                        <div class="flex justify-between mb-1">
                            <span class="text-sm font-medium text-gray-700 dark:text-gray-200">Initial Screening</span>
                            <span class="text-sm text-gray-500 dark:text-gray-300">100%</span>
                        </div>
                        <div class="w-full bg-gray-200 dark:bg-gray-600 rounded-full h-2">
                            <div class="bg-blue-600 h-2 rounded-full" style="width: 100%"></div>
                        </div>
                    </div>
                    <div>
                        <div class="flex justify-between mb-1">
                            <span class="text-sm font-medium text-gray-700 dark:text-gray-200">Interview Stage</span>
                            <span class="text-sm text-gray-500 dark:text-gray-300">65%</span>
                        </div>
                        <div class="w-full bg-gray-200 dark:bg-gray-600 rounded-full h-2">
                            <div class="bg-purple-600 h-2 rounded-full" style="width: 65%"></div>
                        </div>
                    </div>
                    <div>
                        <div class="flex justify-between mb-1">
                            <span class="text-sm font-medium text-gray-700 dark:text-gray-200">Job Offer</span>
                            <span class="text-sm text-gray-500 dark:text-gray-300">25%</span>
                        </div>
                        <div class="w-full bg-gray-200 dark:bg-gray-600 rounded-full h-2">
                            <div class="bg-green-600 h-2 rounded-full" style="width: 25%"></div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>