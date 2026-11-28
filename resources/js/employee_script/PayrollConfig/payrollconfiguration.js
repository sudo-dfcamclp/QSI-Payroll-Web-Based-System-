import { createSssForm } from './sssform.js';
import { createPagibigForm } from './pagibigform.js';
import { createPhilhealthForm } from './philhealthform.js';
import { createTaxForm } from './taxform.js';
import { createConfigNavigation } from './navigation.js';

export function initializePayrollConfiguration(ctx) {
    const panel = ctx.panel;
    const get = id => panel.querySelector(`#${id}`);
    const view = get('payrollConfigurationView');

    if (!view) return;

    const contentArea = view.querySelector('#payrollConfigContent');
    if (!contentArea) return;

    const forms = {
        sss: createSssForm({ panel, get }),
        pagibig: createPagibigForm({ panel, get }),
        philhealth: createPhilhealthForm({ panel, get }),
        tax: createTaxForm({ panel, get })
    };

    const tabs = [
        { key: 'sss', label: 'SSS Configuration', icon: 'fa-solid fa-shield-halved' },
        { key: 'pagibig', label: 'Pagibig Configuration', icon: 'fa-solid fa-house' },
        { key: 'philhealth', label: 'PhilHealth Configuration', icon: 'fa-solid fa-heart-pulse' },
        { key: 'tax', label: 'Tax Configuration', icon: 'fa-solid fa-file-invoice' }
    ];

    contentArea.className = 'bg-white dark:bg-gray-700 rounded-b-xl rounded-tr-xl sm:rounded-tr-xl w-full pt-6 pb-6 px-4 sm:px-6 min-h-[300px] shadow-sm border border-t-0 border-gray-200 dark:border-gray-600';

    return createConfigNavigation({
        view,
        contentArea,
        tabs,
        initialKey: view.dataset.activeConfigTab || 'sss',
        onTabChange: key => {
            if (!forms[key]) return;
            contentArea.innerHTML = forms[key].render();
            forms[key].mount();
        }
    });
}

export function init(panel) {
    return initializePayrollConfiguration({ panel });
}