
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="app-url" content="{{ url('/') }}">
    <meta name="auth-permissions-url" content="{{ route('api.auth.permissions') }}">
    <meta name="role-management-users-url" content="{{ route('api.admin.role-management.users') }}">
    <meta name="role-management-roles-url" content="{{ route('api.admin.role-management.roles') }}">
    <meta name="role-management-user-roles-url" content="{{ url('/api/admin/role-management/users') }}">
    <meta name="role-management-update-role-url" content="{{ url('/api/admin/role-management/users') }}">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>ePayroll - Dashboard</title>

    @vite(['resources/css/app.css', 'resources/js/app.js'])

    <link rel="stylesheet" href="{{ asset('fontawesome/css/all.min.css') }}">
</head>

<body class="bg-gray-100 dark:bg-gray-800 min-h-screen">

    <!-- Sidebar -->
    @include('includes.components.sidebar')

    <!-- Main Application Content -->
    <main id="mainContent" class="min-h-screen transition-all duration-300">

        <!-- Tab System -->
        <div id="tabSystem" class="min-h-screen">

            <!-- Tab Header -->
            <div id="tabHeader" class="sticky top-0 z-30 bg-white dark:bg-gray-700 border-b border-gray-200 dark:border-gray-500 shadow-sm">

                <div id="tabList" class="flex items-center overflow-x-auto">

                    <!-- Dashboard Tab -->
                    <button
                        type="button"
                        class="tab-item active flex items-center gap-3 px-5 py-4 text-base font-semibold text-green-600 border-b-2 border-green-600 whitespace-nowrap hover:bg-green-50 dark:hover:bg-green-900/20 transition-colors cursor-pointer"
                        data-tab-id="dashboard"
                        data-tab-title="Dashboard"
                        data-tab-icon="fa-solid fa-display"
                        data-page="/dashboard"
                    >

                        <i class="fa-solid fa-display text-lg"></i>

                        <span>Dashboard</span>

                    </button>

                </div>

            </div>

            <!-- Tab Content -->
            <div id="tabContent" class="min-h-[calc(100vh-57px)]">

                <!-- Dashboard Panel -->
                <div id="tab-dashboard" class="tab-panel">

                    <!-- Role-Based Dashboard Content -->
                    <!-- HR, Accounting, and Admin dashboard content will be included here -->

                </div>

            </div>

        </div>

    </main>

</body>
</html>
