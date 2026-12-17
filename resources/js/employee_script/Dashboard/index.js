// resources/js/employee_script/Dashboard/index.js
//
// Centralized barrel para sa Dashboard scripts.

import { initSystemDashboard } from './system-dashboard.js';
import { initAdminDashboard } from './admin-dashboard.js';
import { initHRDashboard } from './hr-dashboard.js';
import { initPayrollDashboard } from './payroll-dashboard.js';

/**
 * ✅ init(panel) — tinatawag ng tab-manager.js
 *    Ito ang required export para sa PAGE_SCRIPTS registry.
 *
 * @param {HTMLElement} panel - ang #tab-dashboard element
 */
export async function init(panel) {
    // Get user type from meta tag
    const meta = document.querySelector('meta[name="user-type"]');
    const userType = Number(meta?.getAttribute('content') || 0);

    if (!userType) {
        console.warn('[Dashboard] No user-type meta tag found. Cannot init dashboard.');
        return;
    }

    initDashboard(userType);
}

/**
 * ✅ Main dispatch — base sa user type
 *
 * @param {number|string} userType - user_type ng naka-login (2=System, 3=Admin, 4=HR, 5=Payroll)
 */
export function initDashboard(userType) {
    const typeId = Number(userType);

    switch (typeId) {
        case 2:
            initSystemDashboard();
            break;
        case 3:
            initAdminDashboard();
            break;
        case 4:
            initHRDashboard();
            break;
        case 5:
            initPayrollDashboard();
            break;
        default:
            console.warn('[Dashboard] Unknown user_type:', userType);
    }
}

/**
 * ✅ Auto-init base sa meta tag
 */
export function autoInitDashboard() {
    const meta = document.querySelector('meta[name="user-type"]');
    const userType = meta?.getAttribute('content');

    if (!userType) {
        console.warn('[Dashboard] No user-type meta tag found. Skipping auto-init.');
        return;
    }

    initDashboard(userType);
}

// ✅ Re-export para sa convenience
export { initSystemDashboard } from './system-dashboard.js';
export { initAdminDashboard } from './admin-dashboard.js';
export { initHRDashboard } from './hr-dashboard.js';
export { initPayrollDashboard } from './payroll-dashboard.js';