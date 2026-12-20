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
};

function setText(id, value) {
    const el = document.getElementById(id);
    if (el) el.textContent = value ?? '';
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

function swalTheme() {
    const isDark = document.documentElement.classList.contains('dark');
    return {
        background: isDark ? '#1f2937' : '#ffffff',
        color: isDark ? '#e5e7eb' : '#111827',
    };
}

function updateCentralizedHeader(response) {
    const welcome = response.welcome || response.data?.welcome || {};

    if (welcome.message) {
        setText('dashboardWelcome', welcome.message);
    } else if (welcome.greeting && welcome.user_name) {
        setText('dashboardWelcome', `${welcome.greeting}, ${welcome.user_name}!`);
    }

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

function renderDashboard(data) {
    const d = data.data || {};

    if (d.this_month_payroll) {
        const m = d.this_month_payroll;
        setText('payrollThisMonthTotal', m.total ?? 0);
        setText('payrollThisMonthMonth', m.month || '—');
        setText('payrollThisMonthCount',
            `${m.client_count ?? 0} client${m.client_count === 1 ? '' : 's'}`);
    }

    if (d.pending_cutoffs) {
        setText('payrollPendingCutoffsTotal', d.pending_cutoffs.total ?? 0);
    }

    if (d.active_employees) {
        setText('payrollActiveEmployeesTotal', d.active_employees.total ?? 0);
    }

    if (d.pending_employees) {
        setText('payrollPendingEmployeesTotal', d.pending_employees.total ?? 0);
    }

    if (d.last_payroll_run) {
        setText('payrollLastRunDate', d.last_payroll_run.date || '—');
        setText('payrollLastRunInfo',
            d.last_payroll_run.total
                ? `${formatMoney(d.last_payroll_run.total)} (${d.last_payroll_run.count} employees)`
                : '—');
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
    }
}

function openViewModal(viewKey) {
    currentView = viewKey;
    currentPage = 1;
    showModalPage();
}

function getCurrentData() {
    const d = currentDashboardData?.data || {};
    const key = VIEW_KEY_MAP[currentView] || currentView;
    return d[key] || { total: 0, breakdown: [] };
}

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
            totalLabel = `Total: ${total} Done payroll(s) · ${data.client_count || 0} client(s)`;
            break;
        case 'pending-cutoffs':
            title = 'Pending Cutoffs';
            totalLabel = `Total: ${total} cutoff(s)`;
            break;
        case 'active-employees':
            title = 'Active Employees';
            totalLabel = `Total: ${total} employee(s)`;
            break;
        case 'pending-employees':
            title = 'Pending Employees';
            totalLabel = `Total: ${total} employee(s)`;
            break;
    }

    const listHtml = pageItems.length
        ? pageItems.map(item => {
            const name = escapeHtml(item.client_name || 'Unknown');
            let value;
            if (currentView === 'this-month') {
                value = `${item.payroll_count ?? 0} payroll(s)`;
            } else if (currentView === 'pending-cutoffs') {
                value = item.cutoff_count ?? 0;
            } else {
                value = item.employee_count ?? 0;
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
    title: escapeHtml(title),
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