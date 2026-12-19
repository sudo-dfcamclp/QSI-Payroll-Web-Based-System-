// resources/js/employee_script/Dashboard/system-dashboard.js

import Swal from 'sweetalert2';

const APP_URL = (
    document.querySelector('meta[name="app-url"]')?.getAttribute('content') || ''
).replace(/\/+$/, '');

const API = {
    dashboard: document.querySelector('meta[name="dashboard-url"]')?.getAttribute('content')
        || `${APP_URL}/api/dashboard`,
    auditLogs: document.querySelector('meta[name="dashboard-audit-logs-url"]')?.getAttribute('content')
        || `${APP_URL}/api/dashboard/audit-logs`,
};

let refreshInterval = null;
let isLoading = false;
let headerInitialized = false;
const REFRESH_INTERVAL_MS = 10000;

// =========================================================
// ✅ MAIN INIT
// =========================================================

export function initSystemDashboard() {
    loadSystemDashboard();
    startAutoRefresh();

    document.getElementById('systemRefreshBtn')?.addEventListener('click', () => {
        if (!isLoading) {
            headerInitialized = false;
            loadSystemDashboard();
        }
    });

    document.getElementById('systemViewFullLogBtn')?.addEventListener('click', openAuditLogsModal);

    document.addEventListener('visibilitychange', () => {
        if (document.hidden) {
            stopAutoRefresh();
        } else {
            headerInitialized = false;
            loadSystemDashboard();
            startAutoRefresh();
        }
    });
}

function startAutoRefresh() {
    stopAutoRefresh();
    refreshInterval = setInterval(() => {
        if (!document.hidden && !isLoading) loadSystemDashboard();
    }, REFRESH_INTERVAL_MS);
}

function stopAutoRefresh() {
    if (refreshInterval) {
        clearInterval(refreshInterval);
        refreshInterval = null;
    }
}

// =========================================================
// ✅ FETCH + RENDER
// =========================================================

async function loadSystemDashboard() {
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

        const data = await res.json();
        if (!data.success) throw new Error(data.message || 'Failed to load dashboard');

        renderSystemDashboard(data);

        if (!headerInitialized) {
            updateCentralizedHeader(data);
            headerInitialized = true;
        }
    } catch (err) {
        console.error('[System Dashboard]', err);
        setText('dashboardWelcome', 'Unable to load dashboard.');
        renderAuditLogsError();
    } finally {
        isLoading = false;
    }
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
                     onerror="this.style.display='none'; this.parentElement.innerHTML='<i class=\\'fa-solid fa-user text-green-600 dark:text-green-400 text-2xl\\'></i>';">
            `;
        }
    }
}

function renderSystemDashboard(response) {
    const data = response.data || {};

    if (data.active_users !== undefined) {
        setText('systemActiveUsersCount', data.active_users);
        setText('systemActiveUsersStatus',
            data.active_users > 0 ? 'All systems normal' : 'No active users');
    }

    if (data.database_size !== undefined) {
        setText('systemDatabaseSize', data.database_size);
        setText('systemDatabaseSizeNote', 'Capacity usage');
    }

    if (data.error_count !== undefined) {
        setText('systemErrorCount', data.error_count);
        setText('systemErrorStatus',
            data.error_count > 0 ? 'Requires attention' : 'No errors');
    }

    if (data.audit_logs) {
        renderAuditLogs(data.audit_logs);
    }

    if (data.server_health) {
        updateHealthBar('systemCpu', data.server_health.cpu);
        updateHealthBar('systemRam', data.server_health.ram);
        updateHealthBar('systemDisk', data.server_health.disk);
    }
}

// =========================================================
// ✅ AUDIT LOG DIFF BUILDER
// =========================================================

/**
 * ✅ Build diff HTML — old_values → new_values
 *    Only shows changed fields (where old !== new)
 */
function buildDiffHtml(log) {
    if (log.action !== 'updated') {
        return '';
    }

    const oldValues = log.old_values || {};
    const newValues = log.new_values || {};

    const changedKeys = Object.keys(newValues).filter(
        key => oldValues[key] !== newValues[key] && newValues[key] !== undefined
    );

    if (!changedKeys.length) {
        return '';
    }

    const rows = changedKeys.map(key => {
        const oldVal = formatDiffValue(oldValues[key]);
        const newVal = formatDiffValue(newValues[key]);

        return `
            <div class="flex items-start gap-2 py-0.5">
                <span class="font-semibold text-gray-600 dark:text-gray-300 min-w-[140px]">${escapeHtml(key)}:</span>
                <span class="text-red-600 dark:text-red-400 line-through">${escapeHtml(oldVal)}</span>
                <span class="text-gray-400 dark:text-gray-500">→</span>
                <span class="text-green-600 dark:text-green-400">${escapeHtml(newVal)}</span>
            </div>
        `;
    }).join('');

    return `
        <div class="mt-2 pl-4 border-l-2 border-blue-300 dark:border-blue-600 space-y-0.5">
            ${rows}
        </div>
    `;
}

/**
 * ✅ Build collapsible diff — naka-collapse by default — may "Show changes (N)" summary
 */
function buildCollapsibleDiff(log) {
    if (log.action !== 'updated') {
        return '';
    }

    const oldValues = log.old_values || {};
    const newValues = log.new_values || {};

    const changedKeys = Object.keys(newValues).filter(
        key => oldValues[key] !== newValues[key] && newValues[key] !== undefined
    );

    if (!changedKeys.length) {
        return '';
    }

    const rows = changedKeys.map(key => {
        const oldVal = formatDiffValue(oldValues[key]);
        const newVal = formatDiffValue(newValues[key]);

        return `
            <div class="flex items-start gap-2 py-0.5">
                <span class="font-semibold text-gray-600 dark:text-gray-300 min-w-[140px]">${escapeHtml(key)}:</span>
                <span class="text-red-600 dark:text-red-400 line-through">${escapeHtml(oldVal)}</span>
                <span class="text-gray-400 dark:text-gray-500">→</span>
                <span class="text-green-600 dark:text-green-400">${escapeHtml(newVal)}</span>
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

/**
 * ✅ Format a diff value — handle null, arrays, objects, booleans
 */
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

    return String(value);
}

// =========================================================
// ✅ AUDIT LOGS — DASHBOARD (6 lang) — collapsible diff
// =========================================================

function renderAuditLogs(logs) {
    const container = document.getElementById('systemAuditLogsContainer');
    if (!container) return;

    if (!logs.length) {
        container.innerHTML = `
            <div class="p-3 rounded-lg bg-gray-50 dark:bg-gray-800 text-gray-500 dark:text-gray-400 border border-gray-200 dark:border-gray-600">
                No audit logs yet.
            </div>
        `;
        return;
    }

    container.innerHTML = `
        <div class="space-y-2 max-h-[400px] overflow-y-auto pr-2 scrollbar-thin scrollbar-thumb-gray-300 scrollbar-track-gray-100 dark:scrollbar-thumb-gray-600 dark:scrollbar-track-gray-800">
            ${logs.map(log => {
                const isError = log.action === 'error' || log.action === 'deleted';
                const actionLabel = (log.action || '').toUpperCase();
                const diffHtml = buildCollapsibleDiff(log);

                return `
                    <div class="p-3 rounded-lg ${isError ? 'bg-red-50 dark:bg-red-900/20 text-red-700 dark:text-red-300 border-red-200 dark:border-red-900/50' : 'bg-gray-50 dark:bg-gray-800 text-gray-700 dark:text-gray-300 border-gray-200 dark:border-gray-600'} border">
                        <div class="flex items-start justify-between gap-2">
                            <div class="flex-1 min-w-0">
                                <div>
                                    <span class="${isError ? 'text-red-600' : 'text-green-600'} font-bold">[${escapeHtml(actionLabel)}]</span>
                                    ${escapeHtml(log.description || `${log.model || 'System'} — ${log.action}`)}
                                    ${log.user_name ? `<span class="text-gray-400 dark:text-gray-500 ml-2">by ${escapeHtml(log.user_name)}</span>` : ''}
                                </div>
                                ${diffHtml}
                            </div>
                            <span class="text-xs text-gray-400 whitespace-nowrap">${escapeHtml(log.created_at_human || '')}</span>
                        </div>
                    </div>
                `;
            }).join('')}
        </div>
    `;
}

function renderAuditLogsError() {
    const container = document.getElementById('systemAuditLogsContainer');
    if (!container) return;

    container.innerHTML = `
        <div class="p-3 rounded-lg bg-red-50 dark:bg-red-900/20 text-red-700 dark:text-red-300 border border-red-200 dark:border-red-900/50 text-sm">
            Unable to load audit logs.
        </div>
    `;
}

// =========================================================
// ✅ VIEW FULL LOGS MODAL
// =========================================================

async function openAuditLogsModal() {
    const isDark = document.documentElement.classList.contains('dark');
    const theme = {
        background: isDark ? '#1f2937' : '#ffffff',
        color: isDark ? '#f3f4f6' : '#1f2937',
    };

    Swal.fire({
        title: 'System Audit Logs',
        html: `
            <div id="auditModalContainer" class="text-left">
                <div class="flex justify-center py-8">
                    <i class="fa-solid fa-spinner fa-spin text-2xl text-blue-600"></i>
                </div>
            </div>
        `,
        width: 800,
        showCancelButton: true,
        confirmButtonText: 'Refresh',
        cancelButtonText: 'Close',
        confirmButtonColor: '#3b82f6',
        cancelButtonColor: '#6b7280',
        ...theme,
        didOpen: () => {
            loadAuditLogsModal(1);
        },
        preConfirm: () => {
            loadAuditLogsModal(1);
            return false;
        },
    });
}

let auditModalListenerAttached = false;
function attachAuditModalPagination() {
    if (auditModalListenerAttached) return;
    auditModalListenerAttached = true;

    document.addEventListener('click', (event) => {
        const btn = event.target.closest('[data-audit-page]');
        if (!btn) return;

        const page = parseInt(btn.getAttribute('data-audit-page'), 10);
        if (page && page > 0) {
            loadAuditLogsModal(page);
        }
    });
}

async function loadAuditLogsModal(page = 1, perPage = 20) {
    const container = document.getElementById('auditModalContainer');
    if (!container) return;

    container.innerHTML = `
        <div class="flex justify-center py-8">
            <i class="fa-solid fa-spinner fa-spin text-2xl text-blue-600"></i>
        </div>
    `;

    try {
        const res = await fetch(`${API.auditLogs}?page=${page}&per_page=${perPage}`, {
            credentials: 'same-origin',
            headers: {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
        });

        if (!res.ok) throw new Error(`HTTP ${res.status}`);

        const data = await res.json();
        if (!data.success) throw new Error(data.message || 'Failed to load logs');

        renderAuditLogsModal(data);
    } catch (err) {
        console.error('[Audit Logs Modal]', err);
        container.innerHTML = `
            <div class="p-4 rounded-lg bg-red-50 dark:bg-red-900/20 text-red-700 dark:text-red-300 text-sm text-center">
                Unable to load audit logs: ${escapeHtml(err.message)}
            </div>
        `;
    }
}

function renderAuditLogsModal(data) {
    const container = document.getElementById('auditModalContainer');
    if (!container) return;

    const logs = data.logs || [];
    const pagination = data.pagination || {};

    if (!logs.length) {
        container.innerHTML = `
            <div class="p-4 rounded-lg bg-gray-50 dark:bg-gray-800 text-gray-500 dark:text-gray-400 border border-gray-200 dark:border-gray-600 text-center">
                No audit logs found.
            </div>
        `;
        return;
    }

    const logsHtml = logs.map(log => {
        const isError = log.action === 'error' || log.action === 'deleted';
        const actionLabel = (log.action || '').toUpperCase();
        const diffHtml = buildCollapsibleDiff(log);

        return `
            <div class="p-3 rounded-lg ${isError ? 'bg-red-50 dark:bg-red-900/20 text-red-700 dark:text-red-300 border-red-200 dark:border-red-900/50' : 'bg-gray-50 dark:bg-gray-800 text-gray-700 dark:text-gray-300 border-gray-200 dark:border-gray-600'} border text-xs font-mono">
                <div class="flex items-start justify-between gap-2">
                    <div class="flex-1 min-w-0">
                        <div>
                            <span class="${isError ? 'text-red-600' : 'text-green-600'} font-bold">[${escapeHtml(actionLabel)}]</span>
                            ${escapeHtml(log.description || `${log.model || 'System'} — ${log.action}`)}
                            ${log.user_name ? `<span class="text-gray-400 ml-2">by ${escapeHtml(log.user_name)}</span>` : ''}
                        </div>
                        ${diffHtml}
                    </div>
                    <span class="text-gray-400 whitespace-nowrap">${escapeHtml(log.created_at_human || '')}</span>
                </div>
            </div>
        `;
    }).join('');

    const paginationHtml = `
        <div class="flex items-center justify-between mt-4 pt-4 border-t border-gray-200 dark:border-gray-600">
            <div class="text-xs text-gray-500 dark:text-gray-400">
                Showing ${pagination.from || 0}–${pagination.to || 0} of ${pagination.total || 0}
            </div>
            <div class="flex items-center gap-2">
                <button type="button" data-audit-page="${(pagination.current_page || 1) - 1}"
                        ${(pagination.current_page || 1) <= 1 ? 'disabled' : ''}
                        class="px-3 py-1 rounded-lg bg-gray-100 dark:bg-gray-600 text-xs font-medium text-gray-700 dark:text-gray-200 hover:bg-gray-200 dark:hover:bg-gray-500 disabled:opacity-50 disabled:cursor-not-allowed cursor-pointer">
                    <i class="fa-solid fa-chevron-left"></i> Prev
                </button>
                <span class="text-xs text-gray-600 dark:text-gray-300">
                    Page ${pagination.current_page || 1} of ${pagination.last_page || 1}
                </span>
                <button type="button" data-audit-page="${(pagination.current_page || 1) + 1}"
                        ${(pagination.current_page || 1) >= (pagination.last_page || 1) ? 'disabled' : ''}
                        class="px-3 py-1 rounded-lg bg-gray-100 dark:bg-gray-600 text-xs font-medium text-gray-700 dark:text-gray-200 hover:bg-gray-200 dark:hover:bg-gray-500 disabled:opacity-50 disabled:cursor-not-allowed cursor-pointer">
                    Next <i class="fa-solid fa-chevron-right"></i>
                </button>
            </div>
        </div>
    `;

    container.innerHTML = `
        <div class="space-y-2 max-h-[60vh] overflow-y-auto">
            ${logsHtml}
        </div>
        ${paginationHtml}
    `;
}

// =========================================================
// ✅ HELPERS
// =========================================================

function updateHealthBar(prefix, value) {
    const bar = document.getElementById(`${prefix}UsageBar`);
    const text = document.getElementById(`${prefix}UsageText`);
    const pct = Math.max(0, Math.min(100, Number(value) || 0));

    if (bar) bar.style.width = `${pct}%`;
    if (text) text.textContent = `${pct}%`;

    if (bar) {
        bar.classList.remove('bg-green-600', 'bg-orange-500', 'bg-red-600');
        if (pct >= 80) {
            bar.classList.add('bg-red-600');
        } else if (pct >= 60) {
            bar.classList.add('bg-orange-500');
        } else {
            bar.classList.add('bg-green-600');
        }
    }
}

function setText(id, value) {
    const el = document.getElementById(id);
    if (el) el.textContent = value ?? '';
}

function escapeHtml(value) {
    return String(value ?? '').replace(/[&<>"']/g, c => (
        { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]
    ));
}

// Attach pagination listener once on module load
attachAuditModalPagination();