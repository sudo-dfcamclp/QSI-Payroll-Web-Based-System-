import { createDeductionTypeForm } from './deductionform.js';
import permissionManager from '../../components/permission-manager.js';

export async function init(panel) {
    if (!panel) return;

    // Helper to query elements within the panel
    const get = (id) => panel.querySelector(`#${id}`);

    // Initialize the form module
    const form = createDeductionTypeForm({ panel, get });
    
    // Mount events and load initial data
    form.mount();

    // Apply permission UI to hide buttons based on user access
    applyPermissionUI(panel);
}

function applyPermissionUI(panel) {
    const addButton = panel.querySelector('#btnAddDeductionType');
    
    if (addButton) {
        addButton.dataset.perm = 'deduction-type.create';
        if (!permissionManager.can('deduction-type.create')) {
            addButton.hidden = true;
        }
    }
}