// resources/js/employee_script/Dashboard/admin-dashboard.js

import Swal from 'sweetalert2';

const APP_URL = (
    document.querySelector('meta[name="app-url"]')?.getAttribute('content') || ''
).replace(/\/+$/, '');

const API = {
    dashboard: document.querySelector('meta[name="dashboard-url"]')?.getAttribute('content')
        || `${APP_URL}/api/dashboard`,
};

let currentDashboardData = null;
let refreshInterval = null;
let isLoading = false;
const REFRESH_INTERVAL_MS = 10000; // 10s — realtime AJAX

/* ---------- Helpers ---------- */

function setText(id, value) {
    const el = document.getElementById(id);
    if (el) el.textContent = value ?? '';
}

function formatNumber(value) {
    return (Number(value) || 0).toLocaleString();
}

function formatMoney(value) {
    return new Intl.NumberFormat('en-PH', {
        style: 'currency',
        currency: 'PHP',
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    }).format(Number(value) || 0);
}

function escapeHtml(value) {
    return String(value ?? '').replace(/[&<>"']/g, c => (
        { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]
    ));
}

function getGreeting() {
    const hour = new Date().getHours();
    if (hour < 12) return 'Good morning';
    if (hour < 18) return 'Good afternoon';
    return 'Good evening';
}

function swalTheme() {
    const isDark = document.documentElement.classList.contains('dark');
    return {
        background: isDark ? '#1f2937' : '#ffffff',
        color: isDark ? '#e5e7eb' : '#111827',
    };
}

/* ---------- Diff helpers (date-aware, MM/DD/YYYY) ---------- */

function isDateLike(value) {
    if (typeof value !== 'string') return false;
    return /^\d{4}-\d{2}-\d{2}([T\s]\d{2}:\d{2}:\d{2}(\.\d+)?(Z|[+-]\d{2}:?\d{2})?)?$/.test(value.trim());
}

function formatReadableDate(value) {
    const str = String(value).trim();

    if (/^\d{4}-\d{2}-\d{2}$/.test(str)) {
        const [y, m, d] = str.split('-').map(Number);
        const dt = new Date(y, m - 1, d);
        return dt.toLocaleDateString('en-US', {
            year: 'numeric',
            month: '2-digit',
            day: '2-digit',
        });
    }

    const normalized = str.includes('T') ? str : str.replace(' ', 'T') + 'Z';
    const dt = new Date(normalized);

    if (Number.isNaN(dt.getTime())) {
        return str;
    }

    return dt.toLocaleDateString('en-US', {
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
    });
}

function formatDiffValue(value) {
    if (value === null || value === undefined || value === '') {
        return '—';
    }
    if (typeof value === 'boolean') {
        return value ? 'true' : 'false';
    }
    if (typeof value === 'object') {
        return JSON.stringify(value);
    }
    if (typeof value === 'string' && isDateLike(value)) {
        return formatReadableDate(value);
    }
    return String(value);
}

function normalizeForCompare(value) {
    if (value === null || value === undefined || value === '') {
        return '';
    }
    if (typeof value === 'string' && isDateLike(value)) {
        const str = value.trim();
        if (/^\d{4}-\d{2}-\d{2}$/.test(str)) {
            return str;
        }
        const normalized = str.includes('T') ? str : str.replace(' ', 'T') + 'Z';
        const dt = new Date(normalized);
        if (!Number.isNaN(dt.getTime())) {
            return dt.toISOString().slice(0, 10);
        }
    }
    return String(value);
}

function buildCollapsibleDiff(log) {
    if (log.action !== 'updated') {
        return '';
    }

    const oldValues = log.old_values || {};
    const newValues = log.new_values || {};

    const changedKeys = Object.keys(newValues).filter(key => {
        const oldNorm = normalizeForCompare(oldValues[key]);
        const newNorm = normalizeForCompare(newValues[key]);
        return oldNorm !== newNorm && newValues[key] !== undefined;
    });

    if (!changedKeys.length) {
        return '';
    }

    const rows = changedKeys.map(key => {
        const oldVal = formatDiffValue(oldValues[key]);
        const newVal = formatDiffValue(newValues[key]);

        return `
            <div class="flex items-start gap-2 py-0.5">
                <span class="font-semibold text-gray-600 dark:text-gray-300 min-w-[120px] break-words">${escapeHtml(key)}:</span>
                <span class="text-red-600 dark:text-red-400 line-through break-words">${escapeHtml(oldVal)}</span>
                <span class="text-gray-400 dark:text-gray-500">→</span>
                <span class="text-green-600 dark:text-green-400 break-words">${escapeHtml(newVal)}</span>
            </div>
        `;
    }).join('');

    return `
        <details class="mt-2 group">
            <summary class="text-xs text-blue-600 dark:text-blue-400 cursor-pointer hover:underline select-none list-none flex items-center gap-1">
                <i class="fa-solid fa-chevron-right text-[10px] transition-transform group-open:rotate-90"></i>
                <span>Show changes (${changedKeys.length})</span>
            </summary>
            <div class="mt-1 pl-4 border-l-2 border-blue-300 dark:border-blue-600 space-y-0.5">
                ${rows}
            </div>
        </details>
    `;
}

/* ---------- Header (Good Morning + Welcome + Name) ---------- */

function updateCentralizedHeader(response) {
    const welcome = response.welcome || response.data?.welcome || {};

    const greeting = getGreeting();
    const name = welcome.user_name || 'Admin';
    const welcomeText = [greeting, `Welcome back, ${name}!`]
        .filter(Boolean)
        .join(' · ');

    setText('dashboardWelcome', welcomeText);

    if (welcome.user_name) {
        setText('headerUserName', welcome.user_name);
    }

    if (welcome.role_label) {
        setText('headerUserRole', welcome.role_label);
    }

    if (welcome.profile_url) {
        const avatar = document.getElementById('headerAvatar');
        if (avatar) {
            avatar.innerHTML = `
                <img src="${escapeHtml(welcome.profile_url)}"
                     alt="Profile"
                     class="w-full h-full object-cover"
                     onerror="this.onerror=null; this.style.display='none'; this.parentElement.innerHTML='<i class=&quot;fa-solid fa-user text-green-600 dark:text-green-400 text-2xl&quot;></i>';">
            `;
        }
    }
}

/* ---------- Renderers ---------- */

function renderActiveClients(data = {}) {
    setText('adminActiveClientsTotal', formatNumber(data.total));

    const newCount = Number(data.new_this_month ?? 0);
    const newEl = document.getElementById('adminActiveClientsNew');
    if (newEl) {
        newEl.textContent = newCount > 0
            ? `↑ ${formatNumber(newCount)} new this month`
            : 'No new clients this month';
        newEl.className = newCount > 0
            ? 'text-xs text-green-600 dark:text-green-400 mt-4'
            : 'text-xs text-gray-500 dark:text-gray-400 mt-4';
    }
}

function renderTotalEmployeesWithDeduction(data = {}) {
    setText('adminTotalEmployeesWithDeduction', formatNumber(data.total));
}

function renderUpcomingDeduction(data = {}) {
    setText('adminUpcomingDeductionTotal', formatNumber(data.total));
    setText('adminUpcomingDeductionMonth', data.month || '—');

    const box = document.getElementById('adminUpcomingDeductionPreview');
    if (!box) return;

    const preview = data.preview || [];

    if (!preview.length) {
        box.innerHTML = '<p class="text-sm text-gray-500 dark:text-gray-300">No upcoming deductions this month.</p>';
        return;
    }

    box.innerHTML = preview.map(item => `
        <div class="flex items-start gap-3 p-3 rounded-lg hover:bg-gray-50 dark:hover:bg-gray-600 transition">
            <div class="bg-orange-100 dark:bg-orange-900/30 text-orange-600 dark:text-orange-400 p-2 rounded-lg shrink-0">
                <i class="fa-solid fa-calendar-day"></i>
            </div>
            <div class="flex-1 min-w-0">
                <p class="text-sm font-medium text-gray-800 dark:text-gray-100 break-words">
                    ${escapeHtml(item.employee_name)}
                </p>
                <p class="text-xs text-gray-500 dark:text-gray-300 mt-0.5">
                    ${escapeHtml(item.client_name)} · ${escapeHtml(item.deduction_type_title)}
                </p>
            </div>
            <span class="text-sm font-semibold text-orange-600 dark:text-orange-400 whitespace-nowrap">
                ${formatMoney(item.total_payment)}
            </span>
        </div>
    `).join('');
}

function renderRecentActivities(items = []) {
    const box = document.getElementById('adminRecentActivityList');
    if (!box) return;

    if (!items.length) {
        box.innerHTML = '<p class="text-sm text-gray-500 dark:text-gray-300">No recent activities.</p>';
        return;
    }

    box.innerHTML = items.map(a => {
        const isError = a.action === 'error' || a.action === 'deleted';
        const actionLabel = (a.action || '').toUpperCase();
        const diffHtml = buildCollapsibleDiff(a);

        return `
            <div class="flex items-start gap-3 p-3 rounded-lg ${isError ? 'bg-red-50 dark:bg-red-900/20' : 'hover:bg-gray-50 dark:hover:bg-gray-600'} transition">
                <div class="bg-teal-100 dark:bg-teal-900/30 text-teal-600 dark:text-teal-400 p-2 rounded-lg shrink-0">
                    <i class="fa-solid fa-clipboard-list"></i>
                </div>
                <div class="flex-1 min-w-0">
                    <p class="font-medium text-gray-800 dark:text-gray-100 break-words">
                        <span class="${isError ? 'text-red-600' : 'text-green-600'} font-bold">[${escapeHtml(actionLabel)}]</span>
                        ${escapeHtml(a.description ?? a.action)}
                    </p>
                    <p class="text-xs text-gray-500 dark:text-gray-300 mt-0.5">
                        ${escapeHtml(a.user_name ?? 'System')} · ${escapeHtml(a.created_at_human ?? '')}
                    </p>
                    ${diffHtml}
                </div>
            </div>
        `;
    }).join('');
}

function renderThisMonthDeductions(data = {}) {
    setText('adminDeductionsMonth', data.month || '—');
    setText('adminDeductionsTotalEmployees', formatNumber(data.total_employees));
    setText('adminDeductionsTotalAmount', formatMoney(data.total_amount));

    const box = document.getElementById('adminDeductionsBreakdown');
    if (!box) return;

    const preview = data.preview || [];

    if (!preview.length) {
        box.innerHTML = '<p class="text-sm text-gray-500 dark:text-gray-300">No deductions this month.</p>';
        return;
    }

    box.innerHTML = preview.map(item => `
        <div class="flex items-start gap-3 p-3 rounded-lg hover:bg-gray-50 dark:hover:bg-gray-600 transition">
            <div class="bg-red-100 dark:bg-red-900/30 text-red-600 dark:text-red-400 p-2 rounded-lg shrink-0">
                <i class="fa-solid fa-hand-holding-dollar"></i>
            </div>
            <div class="flex-1 min-w-0">
                <p class="text-sm font-medium text-gray-800 dark:text-gray-100 break-words">
                    ${escapeHtml(item.employee_name)}
                </p>
                <p class="text-xs text-gray-500 dark:text-gray-300 mt-0.5">
                    ${escapeHtml(item.client_name)} · ${escapeHtml(item.deduction_type_title)}
                </p>
            </div>
            <span class="text-sm font-semibold text-red-600 dark:text-red-400 whitespace-nowrap">
                ${formatMoney(item.total_deducted)}
            </span>
        </div>
    `).join('');
}

/* ---------- Modal: View All Deductions ---------- */

function showAllDeductionsModal() {
    const data = currentDashboardData?.data?.this_month_deductions || {};
    const breakdown = data.breakdown || [];
    const month = data.month || '';

    if (!breakdown.length) {
        Swal.fire({
            icon: 'info',
            title: 'This Month Deduction',
            text: 'No deductions this month.',
            confirmButtonColor: '#16a34a',
            ...swalTheme(),
        });
        return;
    }

    const listHtml = breakdown.map(item => {
        const employees = item.employees || [];
        const employeesHtml = employees.length
            ? employees.map(e => `
                <div class="flex items-center justify-between px-4 py-2 border-b border-gray-100 dark:border-gray-700 last:border-b-0">
                    <div class="min-w-0">
                        <p class="text-sm font-medium text-gray-800 dark:text-gray-100 break-words">${escapeHtml(e.employee_name)}</p>
                        <p class="text-xs text-gray-500 dark:text-gray-400">${escapeHtml(e.client_name || '—')}</p>
                    </div>
                    <span class="text-sm font-semibold text-gray-900 dark:text-gray-100 whitespace-nowrap">${formatMoney(e.total_deducted)}</span>
                </div>
            `).join('')
            : '<div class="px-4 py-2 text-sm text-gray-500 dark:text-gray-400">No employees.</div>';

        return `
            <details class="group border border-gray-200 dark:border-gray-700 rounded-lg overflow-hidden">
                <summary class="flex items-center justify-between cursor-pointer hover:bg-gray-50 dark:hover:bg-gray-600 px-4 py-3 list-none">
                    <div class="flex items-center gap-2">
                        <i class="fa-solid fa-chevron-right text-xs text-gray-400 transition-transform group-open:rotate-90"></i>
                        <span class="text-sm font-semibold text-gray-800 dark:text-gray-100">${escapeHtml(item.deduction_type_title)}</span>
                        <span class="text-xs text-gray-500 dark:text-gray-400">(${formatNumber(item.employee_count)} employee${item.employee_count === 1 ? '' : 's'})</span>
                    </div>
                    <span class="text-sm font-bold text-red-600 dark:text-red-400">${formatMoney(item.total_amount)}</span>
                </summary>
                <div class="border-t border-gray-200 dark:border-gray-700">
                    ${employeesHtml}
                </div>
            </details>
        `;
    }).join('');

    const html = `
        <div class="text-left">
            <p class="text-sm text-gray-600 dark:text-gray-300 mb-3">
                Total: ${formatNumber(data.total_employees)} employee(s) · ${formatMoney(data.total_amount)}
            </p>
            <div class="space-y-2 max-h-[60vh] overflow-y-auto scrollbar-thin scrollbar-thumb scrollbar-thumb-gray-300 scrollbar-track-gray-100 dark:scrollbar-thumb-gray-600 dark:scrollbar-track-gray-800">
                ${listHtml}
            </div>
        </div>
    `;

    Swal.fire({
        title: `This Month Deduction — ${month}`,
        html,
        width: 700,
        confirmButtonText: 'Close',
        confirmButtonColor: '#16a34a',
        ...swalTheme(),
    });
}

/* ---------- Modal: View All Upcoming Deductions ---------- */

function showAllUpcomingDeductionsModal() {
    const data = currentDashboardData?.data?.this_month_upcoming_deduction || {};
    const employees = data.employees || [];
    const month = data.month || '';

    if (!employees.length) {
        Swal.fire({
            icon: 'info',
            title: 'This Month Upcoming Deduction',
            text: 'No upcoming deductions this month.',
            confirmButtonColor: '#16a34a',
            ...swalTheme(),
        });
        return;
    }

    const listHtml = employees.map(e => `
        <div class="flex items-center justify-between px-4 py-3 border-b border-gray-100 dark:border-gray-700 last:border-b-0">
            <div class="min-w-0">
                <p class="text-sm font-medium text-gray-800 dark:text-gray-100 break-words">${escapeHtml(e.employee_name)}</p>
                <p class="text-xs text-gray-500 dark:text-gray-400">${escapeHtml(e.client_name || '—')} · ${escapeHtml(e.deduction_type_title)}</p>
            </div>
            <span class="text-sm font-semibold text-gray-900 dark:text-gray-100 whitespace-nowrap">${formatMoney(e.total_payment)}</span>
        </div>
    `).join('');

    const html = `
        <div class="text-left">
            <p class="text-sm text-gray-600 dark:text-gray-300 mb-3">
                Total: ${formatNumber(data.total)} employee(s)
            </p>
            <div class="border border-gray-200 dark:border-gray-700 rounded-lg overflow-hidden max-h-[60vh] overflow-y-auto scrollbar-thin scrollbar-thumb scrollbar-thumb-gray-300 scrollbar-track-gray-100 dark:scrollbar-thumb-gray-600 dark:scrollbar-track-gray-800">
                ${listHtml}
            </div>
        </div>
    `;

    Swal.fire({
        title: `This Month Upcoming Deduction — ${month}`,
        html,
        width: 700,
        confirmButtonText: 'Close',
        confirmButtonColor: '#16a34a',
        ...swalTheme(),
    });
}

/* ---------- Main fetch + render (realtime AJAX) ---------- */

async function loadAdminDashboard() {
    if (isLoading) return;
    isLoading = true;

    try {
        const res = await fetch(API.dashboard, {
            credentials: 'same-origin',
            headers: {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
        });

        if (!res.ok) throw new Error(`HTTP ${res.status}`);

        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'Failed to load dashboard');

        currentDashboardData = json;

        const data = json.data || {};

        updateCentralizedHeader(json);
        renderActiveClients(data.active_clients);
        renderTotalEmployeesWithDeduction(data.total_employees_with_deduction);
        renderUpcomingDeduction(data.this_month_upcoming_deduction);
        renderRecentActivities(data.recent_activities);
        renderThisMonthDeductions(data.this_month_deductions);
    } catch (err) {
        console.error('[Admin Dashboard]', err);
        setText('dashboardWelcome', 'Unable to load dashboard.');

        const list = document.getElementById('adminRecentActivityList');
        if (list) {
            list.innerHTML = '<p class="text-sm text-red-500">Unable to load activities.</p>';
        }
    } finally {
        isLoading = false;
    }
}

function startAutoRefresh() {
    stopAutoRefresh();
    refreshInterval = setInterval(() => {
        if (!document.hidden && !isLoading) {
            loadAdminDashboard();
        }
    }, REFRESH_INTERVAL_MS);
}

function stopAutoRefresh() {
    if (refreshInterval) {
        clearInterval(refreshInterval);
        refreshInterval = null;
    }
}

/* ---------- Modal: View All Activity ---------- */

function showAllActivitiesModal() {
    const data = currentDashboardData?.data || {};
    const items = data.recent_activities || [];

    const listHtml = items.length
        ? items.map(a => {
            const isError = a.action === 'error' || a.action === 'deleted';
            const actionLabel = (a.action || '').toUpperCase();
            const diffHtml = buildCollapsibleDiff(a);

            return `
                <div class="px-4 py-3 border-b border-gray-100 dark:border-gray-700 last:border-b-0 ${isError ? 'bg-red-50 dark:bg-red-900/20' : ''}">
                    <p class="text-sm font-medium text-gray-800 dark:text-gray-100 break-words">
                        <span class="${isError ? 'text-red-600' : 'text-green-600'} font-bold">[${escapeHtml(actionLabel)}]</span>
                        ${escapeHtml(a.description || a.action || 'Activity')}
                    </p>
                    <p class="text-xs text-gray-500 dark:text-gray-400 mt-1">
                        ${escapeHtml(a.user_name || 'System')} · ${escapeHtml(a.created_at_human || '')}
                    </p>
                    ${diffHtml}
                </div>
            `;
        }).join('')
        : `<div class="p-4 text-center text-sm text-gray-500 dark:text-gray-400">No activities yet.</div>`;

    const html = `
        <div class="text-left">
            <div class="border border-gray-200 dark:border-gray-700 rounded-lg overflow-hidden max-h-[60vh] overflow-y-auto scrollbar-thin scrollbar-thumb scrollbar-thumb-gray-300 scrollbar-track-gray-100 dark:scrollbar-thumb-gray-600 dark:scrollbar-track-gray-800">
                ${listHtml}
            </div>
        </div>
    `;

    Swal.fire({
        title: 'Recent Admin Activities',
        html,
        width: 700,
        confirmButtonText: 'Close',
        confirmButtonColor: '#16a34a',
        ...swalTheme(),
    });
}

/* ---------- Init ---------- */

export function initAdminDashboard() {
    loadAdminDashboard();
    startAutoRefresh();

    document.getElementById('adminViewAllActivityBtn')?.addEventListener('click', showAllActivitiesModal);
    document.getElementById('adminViewAllDeductionsBtn')?.addEventListener('click', showAllDeductionsModal);
    document.getElementById('adminViewAllUpcomingDeductionsBtn')?.addEventListener('click', showAllUpcomingDeductionsModal);

    document.addEventListener('visibilitychange', () => {
        if (document.hidden) {
            stopAutoRefresh();
        } else {
            loadAdminDashboard();
            startAutoRefresh();
        }
    });
}