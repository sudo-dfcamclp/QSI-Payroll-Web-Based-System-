// resources/js/employee_script/Dashboard/system-dashboard.js
//
// System Dashboard — dynamic data para sa Super Admin / System (user_type = 2)

const APP_URL = (
    document.querySelector('meta[name="app-url"]')?.getAttribute('content') || ''
).replace(/\/+$/, '');

const API = {
    dashboard: `${APP_URL}/api/dashboard`,
};

/**
 * ✅ Main init — tinatawag ng index.js
 */
export function initSystemDashboard() {
    loadSystemDashboard();
}

/**
 * ✅ Fetch at render
 */
async function loadSystemDashboard() {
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
    } catch (err) {
        console.error('[System Dashboard]', err);
        setText('systemDashboardWelcome', 'Unable to load dashboard.');
        renderAuditLogsError();
    }
}

/**
 * ✅ Render lahat ng data
 */
function renderSystemDashboard(response) {
    const data = response.data || {};

    // Welcome
    if (data.welcome) {
        setText('systemDashboardWelcome',
            `${data.welcome.greeting}, ${data.welcome.user_name}! — ${data.welcome.date}`);
    }

    // Active users
    if (data.active_users !== undefined) {
        setText('systemActiveUsersCount', data.active_users);
        setText('systemActiveUsersStatus',
            data.active_users > 0 ? 'All systems normal' : 'No active users');
    }

    // Database size
    if (data.database_size !== undefined) {
        setText('systemDatabaseSize', data.database_size);
        setText('systemDatabaseSizeNote', 'Capacity usage');
    }

    // Error count
    if (data.error_count !== undefined) {
        setText('systemErrorCount', data.error_count);
        setText('systemErrorStatus',
            data.error_count > 0 ? 'Requires attention' : 'No errors');
    }

    // Audit logs
    if (data.audit_logs) {
        renderAuditLogs(data.audit_logs);
    }

    // Server health
    if (data.server_health) {
        updateHealthBar('systemCpu', data.server_health.cpu);
        updateHealthBar('systemRam', data.server_health.ram);
        updateHealthBar('systemDisk', data.server_health.disk);
    }
}

/**
 * ✅ Render audit logs
 */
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

    container.innerHTML = logs.map(log => {
        const isError = log.action === 'error' || log.action === 'deleted';
        const actionLabel = (log.action || '').toUpperCase();

        return `
            <div class="p-3 rounded-lg ${isError ? 'bg-red-50 dark:bg-red-900/20 text-red-700 dark:text-red-300 border-red-200 dark:border-red-900/50' : 'bg-gray-50 dark:bg-gray-800 text-gray-700 dark:text-gray-300 border-gray-200 dark:border-gray-600'} border">
                <div class="flex items-start justify-between gap-2">
                    <div class="flex-1">
                        <span class="${isError ? 'text-red-600' : 'text-green-600'} font-bold">[${escapeHtml(actionLabel)}]</span>
                        ${escapeHtml(log.description || `${log.model || 'System'} — ${log.action}`)}
                    </div>
                    <span class="text-xs text-gray-400 whitespace-nowrap">${escapeHtml(log.created_at_human || '')}</span>
                </div>
            </div>
        `;
    }).join('');
}

/**
 * ✅ Error state sa audit logs container
 */
function renderAuditLogsError() {
    const container = document.getElementById('systemAuditLogsContainer');
    if (!container) return;

    container.innerHTML = `
        <div class="p-3 rounded-lg bg-red-50 dark:bg-red-900/20 text-red-700 dark:text-red-300 border border-red-200 dark:border-red-900/50 text-sm">
            Unable to load audit logs.
        </div>
    `;
}

/**
 * ✅ Update health bar (CPU/RAM/Disk)
 */
function updateHealthBar(prefix, value) {
    const bar = document.getElementById(`${prefix}UsageBar`);
    const text = document.getElementById(`${prefix}UsageText`);
    const pct = Math.max(0, Math.min(100, Number(value) || 0));

    if (bar) bar.style.width = `${pct}%`;
    if (text) text.textContent = `${pct}%`;

    // Color based sa value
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

/**
 * ✅ Helper — set text content
 */
function setText(id, value) {
    const el = document.getElementById(id);
    if (el) el.textContent = value ?? '';
}

/**
 * ✅ Escape HTML
 */
function escapeHtml(value) {
    return String(value ?? '').replace(/[&<>"']/g, c => (
        { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]
    ));
}