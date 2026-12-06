<div class="container mx-auto px-6 py-10 max-w-7xl">
    <!-- Page Header -->
    <div class="mb-8">
        <h1 class="text-3xl font-bold text-gray-800 dark:text-gray-100">Admin Office Dashboard</h1>
        <p class="text-gray-500 dark:text-gray-300 mt-1">Overview of client management, documents, and office tasks.</p>
    </div>

    <!-- Dashboard Grid -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <!-- Left Column -->
        <div class="flex flex-col gap-6">
            <!-- Total Clients -->
            <div class="bg-white dark:bg-gray-700 rounded-2xl shadow-sm hover:shadow-lg transition-shadow duration-300 p-6 border border-gray-100 dark:border-gray-600">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-sm text-gray-500 dark:text-gray-300">Active Clients</p>
                        <h2 class="text-3xl font-bold text-gray-800 dark:text-gray-100 mt-2">45</h2>
                    </div>
                    <div class="bg-teal-100 dark:bg-teal-900/30 text-teal-600 dark:text-teal-400 p-3 rounded-xl">
                        <i class="fa-solid fa-building text-xl"></i>
                    </div>
                </div>
                <p class="text-xs text-green-600 dark:text-green-400 mt-4">↑ 3 new this month</p>
            </div>

            <!-- Documents Processed -->
            <div class="bg-white dark:bg-gray-700 rounded-2xl shadow-sm hover:shadow-lg transition-shadow duration-300 p-6 border border-gray-100 dark:border-gray-600">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-sm text-gray-500 dark:text-gray-300">Documents Processed</p>
                        <h2 class="text-3xl font-bold text-gray-800 dark:text-gray-100 mt-2">128</h2>
                    </div>
                    <div class="bg-blue-100 dark:bg-blue-900/30 text-blue-600 dark:text-blue-400 p-3 rounded-xl">
                        <i class="fa-solid fa-folder-open text-xl"></i>
                    </div>
                </div>
                <p class="text-xs text-green-600 dark:text-green-400 mt-4">↑ 15% from last week</p>
            </div>

            <!-- Pending Approvals -->
            <div class="bg-white dark:bg-gray-700 rounded-2xl shadow-sm hover:shadow-lg transition-shadow duration-300 p-6 border border-gray-100 dark:border-gray-600">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-sm text-gray-500 dark:text-gray-300">Pending Approvals</p>
                        <h2 class="text-3xl font-bold text-gray-800 dark:text-gray-100 mt-2">12</h2>
                    </div>
                    <div class="bg-orange-100 dark:bg-orange-900/30 text-orange-600 dark:text-orange-400 p-3 rounded-xl">
                        <i class="fa-solid fa-file-signature text-xl"></i>
                    </div>
                </div>
                <p class="text-xs text-red-500 dark:text-red-400 mt-4">↓ 4 require urgent action</p>
            </div>
        </div>

        <!-- Right Column -->
        <div class="lg:col-span-2 flex flex-col gap-6">
            <!-- Recent Admin Activity -->
            <div class="bg-white dark:bg-gray-700 rounded-2xl shadow-sm hover:shadow-lg transition-shadow duration-300 p-6 border border-gray-100 dark:border-gray-600">
                <div class="flex items-center justify-between mb-6">
                    <h3 class="text-lg font-semibold text-gray-800 dark:text-gray-100">Recent Admin Activity</h3>
                    <button type="button" class="text-sm text-blue-600 dark:text-blue-400 hover:text-blue-700 dark:hover:text-blue-300 font-medium">View All</button>
                </div>
                <div class="space-y-4">
                    <div class="flex items-center gap-4 p-3 hover:bg-gray-50 dark:hover:bg-gray-600 rounded-lg transition">
                        <div class="bg-teal-100 dark:bg-teal-900/30 text-teal-600 dark:text-teal-400 p-2 rounded-lg"><i class="fa-solid fa-file-contract"></i></div>
                        <div class="flex-1">
                            <p class="font-medium text-gray-800 dark:text-gray-100">New contract uploaded for TechCorp</p>
                            <p class="text-xs text-gray-500 dark:text-gray-300">1 hour ago</p>
                        </div>
                    </div>
                    <div class="flex items-center gap-4 p-3 hover:bg-gray-50 dark:hover:bg-gray-600 rounded-lg transition">
                        <div class="bg-blue-100 dark:bg-blue-900/30 text-blue-600 dark:text-blue-400 p-2 rounded-lg"><i class="fa-solid fa-building-circle-check"></i></div>
                        <div class="flex-1">
                            <p class="font-medium text-gray-800 dark:text-gray-100">Client profile updated: Mega Retail Inc.</p>
                            <p class="text-xs text-gray-500 dark:text-gray-300">3 hours ago</p>
                        </div>
                    </div>
                    <div class="flex items-center gap-4 p-3 hover:bg-gray-50 dark:hover:bg-gray-600 rounded-lg transition">
                        <div class="bg-purple-100 dark:bg-purple-900/30 text-purple-600 dark:text-purple-400 p-2 rounded-lg"><i class="fa-solid fa-envelope-open-text"></i></div>
                        <div class="flex-1">
                            <p class="font-medium text-gray-800 dark:text-gray-100">Memo distributed to all staff</p>
                            <p class="text-xs text-gray-500 dark:text-gray-300">Yesterday</p>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Document Status -->
            <div class="bg-white dark:bg-gray-700 rounded-2xl shadow-sm hover:shadow-lg transition-shadow duration-300 p-6 border border-gray-100 dark:border-gray-600">
                <div class="flex items-center justify-between mb-6">
                    <h3 class="text-lg font-semibold text-gray-800 dark:text-gray-100">Document Status</h3>
                    <button type="button" class="text-sm text-blue-600 dark:text-blue-400 hover:text-blue-700 dark:hover:text-blue-300 font-medium">Details</button>
                </div>
                <div class="space-y-4">
                    <div>
                        <div class="flex justify-between mb-1">
                            <span class="text-sm font-medium text-gray-700 dark:text-gray-200">BIR Forms 2316</span>
                            <span class="text-sm text-gray-500 dark:text-gray-300">85% Complete</span>
                        </div>
                        <div class="w-full bg-gray-200 dark:bg-gray-600 rounded-full h-2">
                            <div class="bg-green-600 h-2 rounded-full" style="width: 85%"></div>
                        </div>
                    </div>
                    <div>
                        <div class="flex justify-between mb-1">
                            <span class="text-sm font-medium text-gray-700 dark:text-gray-200">SSS Loans</span>
                            <span class="text-sm text-gray-500 dark:text-gray-300">60% Complete</span>
                        </div>
                        <div class="w-full bg-gray-200 dark:bg-gray-600 rounded-full h-2">
                            <div class="bg-teal-600 h-2 rounded-full" style="width: 60%"></div>
                        </div>
                    </div>
                    <div>
                        <div class="flex justify-between mb-1">
                            <span class="text-sm font-medium text-gray-700 dark:text-gray-200">Pag-IBIG Applications</span>
                            <span class="text-sm text-gray-500 dark:text-gray-300">92% Complete</span>
                        </div>
                        <div class="w-full bg-gray-200 dark:bg-gray-600 rounded-full h-2">
                            <div class="bg-blue-600 h-2 rounded-full" style="width: 92%"></div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>