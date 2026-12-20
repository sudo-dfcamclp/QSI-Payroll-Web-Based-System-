// resources/js/employee_script/Dashboard/hr-dashboard.js

import Swal from 'sweetalert2';

const $ = (id) => document.getElementById(id);

// Kinukuha ang URL mula sa blade (route('api.dashboard')) para laging tama ang base path.
const getEndpoint = () =>
    $('hrDashboard')?.dataset.endpoint || '/api/dashboard';

const PER_PAGE = 10;
let dashboardData = null;
let currentPage = 1;

const escapeHtml = (v) =>
    String(v ?? '').replace(/[&<>"']/g, (c) => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;',
    }[c]));

const formatNumber = (n) => Number(n ?? 0).toLocaleString();

// Greeting base sa local time ng browser (hindi sa server)
const getGreeting = () => {
    const hour = new Date().getHours();
    if (hour < 12) return 'Good morning';
    if (hour < 18) return 'Good afternoon';
    return 'Good evening';
};

function swalTheme() {
    const isDark = document.documentElement.classList.contains('dark');
    return {
        background: isDark ? '#1f2937' : '#ffffff',
        color: isDark ? '#e5e7eb' : '#111827',
    };
}

function renderWelcome(welcome = {}) {
    const el = $('dashboardWelcome');
    if (!el) return;

    el.textContent = [getGreeting(), welcome.message]
        .filter(Boolean)
        .join(' · ') || 'Welcome back!';
}

function renderStats(data = {}) {
    if ($('hrTotalEmployees')) {
        $('hrTotalEmployees').textContent = formatNumber(data.total_employees);
    }

    if ($('hrNewThisMonth')) {
        const n = Number(data.new_this_month ?? 0);
        $('hrNewThisMonth').textContent = n > 0
            ? `↑ ${formatNumber(n)} new this month`
            : 'No new employees this month';
    }

    const exp = data.contracts_expiring ?? { count: 0, days: 30 };

    if ($('hrContractsExpiring')) {
        $('hrContractsExpiring').textContent = formatNumber(exp.count);
    }
    if ($('hrContractsExpiringNote')) {
        $('hrContractsExpiringNote').textContent = `Within the next ${exp.days} days`;
    }

    const eoc = data.end_of_contract_month ?? { total: 0, month: '' };

    if ($('hrEndOfContractTotal')) {
        $('hrEndOfContractTotal').textContent = formatNumber(eoc.total);
    }
    if ($('hrEndOfContractMonth')) {
        $('hrEndOfContractMonth').textContent = eoc.month || '';
    }
}

function renderActivities(items = []) {
    const box = $('hrActivities');
    if (!box) return;

    if (!items.length) {
        box.innerHTML = '<p class="text-sm text-gray-500 dark:text-gray-300">No recent activities.</p>';
        return;
    }

    box.innerHTML = items.map((a) => `
        <div class="flex items-center gap-4 p-3 hover:bg-gray-50 dark:hover:bg-gray-600 rounded-lg transition">
            <div class="bg-blue-100 dark:bg-blue-900/30 text-blue-600 dark:text-blue-400 p-2 rounded-lg">
                <i class="fa-solid fa-briefcase"></i>
            </div>
            <div class="flex-1">
                <p class="font-medium text-gray-800 dark:text-gray-100">${escapeHtml(a.description ?? a.action)}</p>
                <p class="text-xs text-gray-500 dark:text-gray-300">
                    ${escapeHtml(a.user_name ?? 'System')} · ${escapeHtml(a.created_at_human ?? '')}
                </p>
            </div>
        </div>
    `).join('');
}

/* ---------- End of Contract modal ---------- */

function showEndOfContractModal() {
    const data = dashboardData?.end_of_contract_month ?? { total: 0, month: '', employees: [] };
    const employees = data.employees ?? [];

    const totalPages = Math.max(1, Math.ceil(employees.length / PER_PAGE));
    currentPage = Math.min(Math.max(1, currentPage), totalPages);

    const start = (currentPage - 1) * PER_PAGE;
    const pageItems = employees.slice(start, start + PER_PAGE);

    const rowsHtml = pageItems.length
        ? pageItems.map((e) => `
            <tr class="border-b border-gray-100 dark:border-gray-700 last:border-b-0">
                <td class="px-3 py-2.5 text-sm text-gray-800 dark:text-gray-100">${escapeHtml(e.employee_name)}</td>
                <td class="px-3 py-2.5 text-sm text-gray-600 dark:text-gray-300">${escapeHtml(e.client_name)}</td>
                <td class="px-3 py-2.5 text-sm font-semibold text-gray-900 dark:text-gray-100 whitespace-nowrap">${escapeHtml(e.end_contract)}</td>
            </tr>
        `).join('')
        : `<tr><td colspan="3" class="p-4 text-center text-sm text-gray-500 dark:text-gray-400">No employees with end of contract this month.</td></tr>`;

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
            <p class="text-sm text-gray-600 dark:text-gray-300 mb-3">
                Total: ${formatNumber(data.total)} employee(s)
            </p>
            <div class="border border-gray-200 dark:border-gray-700 rounded-lg overflow-hidden">
                <table class="w-full">
                    <thead class="bg-gray-50 dark:bg-gray-700">
                        <tr>
                            <th class="px-3 py-2 text-left text-xs font-semibold uppercase text-gray-500 dark:text-gray-300">Employee</th>
                            <th class="px-3 py-2 text-left text-xs font-semibold uppercase text-gray-500 dark:text-gray-300">Client</th>
                            <th class="px-3 py-2 text-left text-xs font-semibold uppercase text-gray-500 dark:text-gray-300">End of Contract</th>
                        </tr>
                    </thead>
                    <tbody>${rowsHtml}</tbody>
                </table>
            </div>
            ${paginationHtml}
        </div>
    `;

    Swal.fire({
        title: `End of Contract — ${data.month || ''}`,
        html,
        width: 700,
        confirmButtonText: 'Close',
        confirmButtonColor: '#16a34a',
        ...swalTheme(),
        didOpen: () => {
            Swal.getPopup().querySelectorAll('[data-view-page]').forEach((btn) => {
                btn.addEventListener('click', () => {
                    if (btn.disabled) return;
                    currentPage = parseInt(btn.dataset.viewPage, 10);
                    showEndOfContractModal();
                });
            });
        },
    });
}

function bindViewButtons() {
    document.querySelectorAll('.hr-view-btn').forEach((btn) => {
        btn.addEventListener('click', () => {
            if (btn.dataset.view === 'end-of-contract') {
                currentPage = 1;
                showEndOfContractModal();
            }
        });
    });
}

export async function initHRDashboard() {
    const endpoint = getEndpoint();

    bindViewButtons();

    try {
        const res = await fetch(endpoint, {
            credentials: 'same-origin',
            headers: {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
        });

        const contentType = res.headers.get('content-type') || '';
        if (!contentType.includes('application/json')) {
            throw new Error(`Endpoint returned ${res.status} (hindi JSON): ${endpoint}`);
        }

        const json = await res.json();
        if (!res.ok || !json.success) {
            throw new Error(json.message || 'Unable to load dashboard.');
        }

        const data = json.data ?? {};
        dashboardData = data;

        renderWelcome(json.welcome ?? data.welcome);
        renderStats(data);
        renderActivities(data.recent_activities);
    } catch (err) {
        console.error('[HR Dashboard]', err);

        if ($('dashboardWelcome')) {
            $('dashboardWelcome').textContent = 'Unable to load dashboard.';
        }
        if ($('hrActivities')) {
            $('hrActivities').innerHTML =
                '<p class="text-sm text-red-500">Unable to load activities.</p>';
        }
    }
}