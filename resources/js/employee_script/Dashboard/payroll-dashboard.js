// resources/js/employee_script/Dashboard/payroll-dashboard.js

import Swal from 'sweetalert2';

const APP_URL = (
    document.querySelector('meta[name="app-url"]')?.getAttribute('content') || ''
).replace(/\/+$/, '');

const API = {
    dashboard: document.querySelector('meta[name="dashboard-url"]')?.getAttribute('content')
        || `${APP_URL}/api/dashboard`,
};

let currentDashboardData = null;
let currentView = null;
let currentPage = 1;
const PER_PAGE = 10;

const VIEW_KEY_MAP = {
    'this-month': 'this_month_payroll',
    'pending-cutoffs': 'pending_cutoffs',
    'active-employees': 'active_employees',
    'pending-employees': 'pending_employees',
    'activity-logs': 'activity_logs',
};

function setText(id, value) {
    const el = document.getElementById(id);
    if (el) el.textContent = value ?? '';
}

function formatNumber(value) {
    return (Number(value) || 0).toLocaleString();
}

function escapeHtml(value) {
    return String(value ?? '').replace(/[&<>"']/g, c => (
        { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]
    ));
}

function formatMoney(value) {
    return new Intl.NumberFormat('en-PH', {
        style: 'currency',
        currency: 'PHP',
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    }).format(Number(value) || 0);
}

function formatDateTime(iso) {
    if (!iso) return '';
    const d = new Date(iso);
    if (Number.isNaN(d.getTime())) return '';
    return d.toLocaleString('en-PH', {
        year: 'numeric',
        month: 'short',
        day: '2-digit',
        hour: 'numeric',
        minute: '2-digit',
    });
}

// Greeting base sa local time ng browser (hindi sa server)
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

function updateCentralizedHeader(response) {
    const welcome = response.welcome || response.data?.welcome || {};

    const welcomeText = [getGreeting(), welcome.message]
        .filter(Boolean)
        .join(' · ');
    setText('dashboardWelcome', welcomeText || 'Welcome back!');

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

/* ---------- Activity Logs (card) ---------- */

function renderActivityCard(activity = {}) {
    const box = document.getElementById('payrollActivityList');
    if (!box) return;

    const items = activity.recent || [];

    if (!items.length) {
        box.innerHTML = '<p class="text-sm text-gray-500 dark:text-gray-300">No recent activities.</p>';
        return;
    }

    box.innerHTML = items.map(a => {
        const isError = a.action === 'error' || a.action === 'deleted';
        const actionLabel = (a.action || '').toUpperCase();
        const diffHtml = buildCollapsibleDiff(a);

        return `
            <div class="flex items-start gap-3 p-2.5 rounded-lg ${isError ? 'bg-red-50 dark:bg-red-900/20' : 'hover:bg-gray-50 dark:hover:bg-gray-600'} transition">
                <div class="bg-teal-100 dark:bg-teal-900/30 text-teal-600 dark:text-teal-400 p-2 rounded-lg shrink-0">
                    <i class="fa-solid fa-clipboard-list text-sm"></i>
                </div>
                <div class="flex-1 min-w-0">
                    <p class="text-sm font-medium text-gray-800 dark:text-gray-100 break-words">
                        <span class="${isError ? 'text-red-600' : 'text-green-600'} font-bold">[${escapeHtml(actionLabel)}]</span>
                        ${escapeHtml(a.description || a.action || 'Activity')}
                    </p>
                    <p class="text-xs text-gray-500 dark:text-gray-300 mt-0.5">
                        ${escapeHtml(a.user_name || 'System')} · ${escapeHtml(a.created_at_human || '')}
                    </p>
                    ${diffHtml}
                </div>
            </div>
        `;
    }).join('');
}

function renderDashboard(data) {
    const d = data.data || {};

    if (d.this_month_payroll) {
        const m = d.this_month_payroll;
        setText('payrollThisMonthTotal', formatNumber(m.total));
        setText('payrollThisMonthMonth', m.month || '—');
        setText('payrollThisMonthCount',
            `${m.client_count ?? 0} client${m.client_count === 1 ? '' : 's'}`);
    }

    if (d.pending_cutoffs) {
        setText('payrollPendingCutoffsTotal', formatNumber(d.pending_cutoffs.total));
        setText('payrollPendingCutoffsThisMonth', formatNumber(d.pending_cutoffs.this_month));
        setText('payrollPendingCutoffsOverdue', formatNumber(d.pending_cutoffs.overdue));
    }

    if (d.active_employees) {
        setText('payrollActiveEmployeesTotal', formatNumber(d.active_employees.total));
    }

    if (d.pending_employees) {
        setText('payrollPendingEmployeesTotal', formatNumber(d.pending_employees.total));
        setText('payrollPendingEmployeesThisMonth', formatNumber(d.pending_employees.this_month));
        setText('payrollPendingEmployeesOverdue', formatNumber(d.pending_employees.overdue));
    }

    if (d.last_payroll_run) {
        setText('payrollLastRunDate', d.last_payroll_run.date || '—');
        setText('payrollLastRunInfo',
            d.last_payroll_run.total
                ? `${formatMoney(d.last_payroll_run.total)} (${d.last_payroll_run.count} employees)`
                : '—');
    }

    if (d.activity_logs) {
        renderActivityCard(d.activity_logs);
    }
}

async function loadPayrollDashboard() {
    try {
        const res = await fetch(API.dashboard, {
            credentials: 'same-origin',
            headers: {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
        });

        if (!res.ok) throw new Error(`HTTP ${res.status}`);

        const data = await res.json();
        if (!data.success) throw new Error(data.message || 'Failed to load dashboard');

        currentDashboardData = data;
        updateCentralizedHeader(data);
        renderDashboard(data);
    } catch (err) {
        console.error('[Payroll Dashboard]', err);
        setText('dashboardWelcome', 'Unable to load dashboard.');

        const list = document.getElementById('payrollActivityList');
        if (list) {
            list.innerHTML = '<p class="text-sm text-red-500">Unable to load activities.</p>';
        }
    }
}

function openViewModal(viewKey) {
    currentView = viewKey;
    currentPage = 1;

    if (viewKey === 'activity-logs') {
        showActivityModal();
        return;
    }

    showModalPage();
}

function getCurrentData() {
    const d = currentDashboardData?.data || {};
    const key = VIEW_KEY_MAP[currentView] || currentView;
    return d[key] || { total: 0, breakdown: [] };
}

/* ---------- Activity Logs (modal) — may collapsible diff ---------- */

function showActivityModal() {
    const data = currentDashboardData?.data?.activity_logs || { total: 0, logs: [] };
    const logs = data.logs || [];

    const totalPages = Math.max(1, Math.ceil(logs.length / PER_PAGE));
    currentPage = Math.min(Math.max(1, currentPage), totalPages);

    const start = (currentPage - 1) * PER_PAGE;
    const pageItems = logs.slice(start, start + PER_PAGE);

    const listHtml = pageItems.length
        ? pageItems.map(a => {
            const isError = a.action === 'error' || a.action === 'deleted';
            const actionLabel = (a.action || '').toUpperCase();
            const diffHtml = buildCollapsibleDiff(a);

            return `
                <div class="px-4 py-3 border-b border-gray-100 dark:border-gray-700 last:border-b-0 ${isError ? 'bg-red-50 dark:bg-red-900/20' : ''}">
                    <div class="flex items-start justify-between gap-2">
                        <div class="flex-1 min-w-0">
                            <p class="text-sm font-medium text-gray-800 dark:text-gray-100 break-words">
                                <span class="${isError ? 'text-red-600' : 'text-green-600'} font-bold">[${escapeHtml(actionLabel)}]</span>
                                ${escapeHtml(a.description || a.action || 'Activity')}
                            </p>
                            <p class="text-xs text-gray-500 dark:text-gray-400 mt-1">
                                ${escapeHtml(a.user_name || 'System')}
                                · ${escapeHtml(formatDateTime(a.created_at))}
                                ${a.created_at_human ? `(${escapeHtml(a.created_at_human)})` : ''}
                            </p>
                            ${diffHtml}
                        </div>
                    </div>
                </div>
            `;
        }).join('')
        : `<div class="p-4 text-center text-sm text-gray-500 dark:text-gray-400">No activities yet.</div>`;

    const paginationHtml = totalPages > 1 ? `
        <div class="flex items-center justify-between mt-3 pt-3 border-t border-gray-200 dark:border-gray-700">
            <span class="text-xs text-gray-500 dark:text-gray-400">Page ${currentPage} of ${totalPages}</span>
            <div class="flex items-center gap-2">
                <button type="button" data-view-page="${currentPage - 1}"
                        ${currentPage <= 1 ? 'disabled' : ''}
                        class="px-3 py-1 rounded-lg bg-gray-100 dark:bg-gray-600 text-xs font-medium text-gray-700 dark:text-gray-200 hover:bg-gray-200 dark:hover:bg-gray-500 disabled:opacity-50 disabled:cursor-not-allowed cursor-pointer">
                    Prev
                </button>
                <button type="button" data-view-page="${currentPage + 1}"
                        ${currentPage >= totalPages ? 'disabled' : ''}
                        class="px-3 py-1 rounded-lg bg-gray-100 dark:bg-gray-600 text-xs font-medium text-gray-700 dark:text-gray-200 hover:bg-gray-200 dark:hover:bg-gray-500 disabled:opacity-50 disabled:cursor-not-allowed cursor-pointer">
                    Next
                </button>
            </div>
        </div>
    ` : '';

    const html = `
        <div class="text-left">
            <div class="border border-gray-200 dark:border-gray-700 rounded-lg overflow-hidden">
                ${listHtml}
            </div>
            ${paginationHtml}
        </div>
    `;

    Swal.fire({
        title: 'Activity Logs',
        html,
        width: 700,
        confirmButtonText: 'Close',
        confirmButtonColor: '#16a34a',
        ...swalTheme(),
        didOpen: () => {
            Swal.getPopup().querySelectorAll('[data-view-page]').forEach(btn => {
                btn.addEventListener('click', () => {
                    if (btn.disabled) return;
                    currentPage = parseInt(btn.dataset.viewPage, 10);
                    showActivityModal();
                });
            });
        },
    });
}

/* ---------- Breakdown modal (ibang cards) ---------- */

function showModalPage() {
    const data = getCurrentData();
    const breakdown = data.breakdown || [];
    const total = data.total || 0;

    const totalPages = Math.max(1, Math.ceil(breakdown.length / PER_PAGE));
    currentPage = Math.min(currentPage, totalPages);

    const start = (currentPage - 1) * PER_PAGE;
    const pageItems = breakdown.slice(start, start + PER_PAGE);

    let title = '';
    let totalLabel = '';

    switch (currentView) {
        case 'this-month':
            title = `This Month Done Payroll — ${data.month || ''}`;
            totalLabel = `Total: ${formatNumber(total)} Done payroll(s) · ${data.client_count || 0} client(s)`;
            break;
        case 'pending-cutoffs':
            title = 'Pending Cutoffs';
            totalLabel = `Total: ${formatNumber(total)} cutoff(s) · This month: ${formatNumber(data.this_month)} · Overdue: ${formatNumber(data.overdue)}`;
            break;
        case 'active-employees':
            title = 'Active Employees';
            totalLabel = `Total: ${formatNumber(total)} employee(s)`;
            break;
        case 'pending-employees':
            title = 'Pending Employees';
            totalLabel = `Total: ${formatNumber(total)} employee(s) · This month: ${formatNumber(data.this_month)} · Overdue: ${formatNumber(data.overdue)}`;
            break;
    }

    const listHtml = pageItems.length
        ? pageItems.map(item => {
            const name = escapeHtml(item.client_name || 'Unknown');
            let value;
            if (currentView === 'this-month') {
                value = `${formatNumber(item.payroll_count)} payroll(s)`;
            } else if (currentView === 'pending-cutoffs') {
                value = formatNumber(item.cutoff_count);
            } else {
                value = formatNumber(item.employee_count);
            }

            return `
                <div class="flex items-center justify-between px-4 py-2.5 border-b border-gray-100 dark:border-gray-700 last:border-b-0">
                    <span class="text-sm text-gray-700 dark:text-gray-200">${name}</span>
                    <span class="text-sm font-semibold text-gray-900 dark:text-gray-100">${value}</span>
                </div>
            `;
        }).join('')
        : `<div class="p-4 text-center text-sm text-gray-500 dark:text-gray-400">No data available.</div>`;

    const paginationHtml = totalPages > 1 ? `
        <div class="flex items-center justify-between mt-3 pt-3 border-t border-gray-200 dark:border-gray-700">
            <span class="text-xs text-gray-500 dark:text-gray-400">Page ${currentPage} of ${totalPages}</span>
            <div class="flex items-center gap-2">
                <button type="button" data-view-page="${currentPage - 1}"
                        ${currentPage <= 1 ? 'disabled' : ''}
                        class="px-3 py-1 rounded-lg bg-gray-100 dark:bg-gray-600 text-xs font-medium text-gray-700 dark:text-gray-200 hover:bg-gray-200 dark:hover:bg-gray-500 disabled:opacity-50 disabled:cursor-not-allowed cursor-pointer">
                    Prev
                </button>
                <button type="button" data-view-page="${currentPage + 1}"
                        ${currentPage >= totalPages ? 'disabled' : ''}
                        class="px-3 py-1 rounded-lg bg-gray-100 dark:bg-gray-600 text-xs font-medium text-gray-700 dark:text-gray-200 hover:bg-gray-200 dark:hover:bg-gray-500 disabled:opacity-50 disabled:cursor-not-allowed cursor-pointer">
                    Next
                </button>
            </div>
        </div>
    ` : '';

    const html = `
        <div class="text-left">
            <p class="text-sm text-gray-600 dark:text-gray-300 mb-3">${escapeHtml(totalLabel)}</p>
            <div class="border border-gray-200 dark:border-gray-700 rounded-lg overflow-hidden">
                ${listHtml}
            </div>
            ${paginationHtml}
        </div>
    `;

    Swal.fire({
        title,
        html,
        width: 500,
        confirmButtonText: 'Close',
        confirmButtonColor: '#16a34a',
        ...swalTheme(),
        didOpen: () => {
            Swal.getPopup().querySelectorAll('[data-view-page]').forEach(btn => {
                btn.addEventListener('click', () => {
                    if (btn.disabled) return;
                    currentPage = parseInt(btn.dataset.viewPage, 10);
                    showModalPage();
                });
            });
        },
    });
}

export function initPayrollDashboard() {
    loadPayrollDashboard();

    document.querySelectorAll('.payroll-view-btn').forEach(btn => {
        btn.addEventListener('click', () => {
            const viewKey = btn.dataset.view;
            openViewModal(viewKey);
        });
    });
}