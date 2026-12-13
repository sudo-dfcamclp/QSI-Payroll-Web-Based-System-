import { initList } from './list.js';
import { initAddDeduction } from './add-deduction.js';
import permissionManager from '../../components/permission-manager.js';

export async function init(panel) {
    if (!panel) {
        console.error('Employee Deduction panel not found.');
        return;
    }

    initList(panel);
    initAddDeduction(panel);

    // 🆕 Apply permission-driven UI
    applyPermissionUI(panel);
}

function applyPermissionUI(panel) {
    if (!panel) return;

    // Add Deduction button
    const addButton = panel.querySelector('#btnAddDeduction');
    if (addButton) {
        addButton.dataset.perm = 'employee-deduction.create';
        if (!permissionManager.can('employee-deduction.create')) {
            addButton.hidden = true;
        }
    }

    // Disable status checkboxes for read-only users
    if (!permissionManager.can('employee-deduction.update')) {
        panel.querySelectorAll('.deduction-status-checkbox').forEach(cb => {
            cb.disabled = true;
            cb.classList.add('opacity-50', 'cursor-not-allowed');
        });
    }

    if (window.permissionReady) {
        window.permissionReady.then(() => permissionManager.apply(panel));
    } else {
        permissionManager.apply(panel);
    }
}