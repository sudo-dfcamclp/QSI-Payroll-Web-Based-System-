{{-- resources/views/includes/layout/partials/dashboard-header.blade.php --}}
{{-- Shared dashboard header — ginagamit ng lahat ng user type dashboards --}}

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