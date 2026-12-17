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

    {{-- ✅ NEW: user-type meta tag — para sa dashboard dispatch --}}
    @auth
        <meta name="user-type" content="{{ Auth::user()->user_type }}">
    @endauth

    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ePayroll</title>

    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <link rel="stylesheet" href="{{ asset('fontawesome/css/all.min.css') }}">
</head>

<body class="bg-gray-100 dark:bg-gray-800 min-h-screen">

    @include('includes.components.sidebar')

    <main id="mainContent" class="min-h-screen transition-all duration-300">
        <div id="tabSystem" class="min-h-screen">
            <div id="tabHeader" class="sticky top-0 z-30 bg-white dark:bg-gray-700 border-b border-gray-200 dark:border-gray-500 shadow-sm">
                <div id="tabList" class="flex items-center overflow-x-auto scrollbar-thin scrollbar-thumb-gray-300 scrollbar-track-gray-100 dark:scrollbar-thumb-gray-600 dark:scrollbar-track-gray-800">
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

            <div id="tabContent" class="min-h-[calc(100vh-57px)]">
                <div id="tab-dashboard" class="tab-panel">
                    @auth
                        @php
                            $typeId = (int) Auth::user()->user_type;
                        @endphp

                        {{-- ID 2: Super Admin (System/IT) --}}
                        @if($typeId == 2)
                            @include('includes.layout.system-content')

                        {{-- ID 3: Admin (Administrative Office) --}}
                        @elseif($typeId == 3)
                            @include('includes.layout.admin-content')

                        {{-- ID 4: HR --}}
                        @elseif($typeId == 4)
                            @include('includes.layout.hr-content')

                        {{-- ID 5: Payroll --}}
                        @elseif($typeId == 5)
                            @include('includes.layout.payroll-content')

                        {{-- ID 1: Not Assigned / Fallback --}}
                        @else
                            <div class="flex flex-col items-center justify-center h-[60vh] text-center px-4">
                                <div class="w-16 h-16 rounded-full bg-gray-100 dark:bg-gray-700 flex items-center justify-center mb-4">
                                    <i class="fa-solid fa-user-tag text-gray-400 text-2xl"></i>
                                </div>
                                <h2 class="text-xl font-bold text-gray-800 dark:text-gray-100">No Dashboard Assigned</h2>
                                <p class="text-gray-500 dark:text-gray-400 mt-2">Your account is set to "Not Assigned". Please contact the Super Admin to assign your user type.</p>
                            </div>
                        @endif
                    @else
                        <script>window.location.href = "{{ route('login') }}";</script>
                    @endauth
                </div>
            </div>
        </div>
    </main>

</body>
</html>