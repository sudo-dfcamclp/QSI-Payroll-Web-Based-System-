// permission-ui.js
import permissionManager from '../../components/permission-manager.js';

export function createPermissionUI({ panel, view, get, getComputation }) {
    function applyPermissionUI() {
        const canCreate = permissionManager.can('employee-payroll.create');
        const canUpdate = permissionManager.can('employee-payroll.update');

        const addCutoffButton = get('payrollAddCutoffButton');
        if (addCutoffButton) {
            addCutoffButton.dataset.perm = 'employee-payroll.create';
            if (!canCreate) addCutoffButton.hidden = true;
        }

        const saveButton = get('payrollSaveButton');
        if (saveButton) {
            saveButton.dataset.perm = 'employee-payroll.update';
            if (!canUpdate) saveButton.hidden = true;
        }

        const closeCutoffButton = get('payrollCloseCutoffButton');
        if (closeCutoffButton) {
            closeCutoffButton.dataset.perm = 'employee-payroll.update';
            if (!canUpdate) closeCutoffButton.hidden = true;
        }

        const addDeductionButton = get('payrollAddDeductionButton');
        if (addDeductionButton) {
            addDeductionButton.dataset.perm = 'employee-payroll.update';
            if (!canUpdate) addDeductionButton.hidden = true;
        }

        if (!canUpdate) {
            getComputation()?.setLocked(true);
        }

        if (window.permissionReady) {
            window.permissionReady.then(() => permissionManager.apply(panel));
        } else {
            permissionManager.apply(panel);
        }
    }

    return { applyPermissionUI };
}