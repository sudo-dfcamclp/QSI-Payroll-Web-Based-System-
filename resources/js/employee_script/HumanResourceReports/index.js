// resources/js/employee_script/EmployeeBatch/index.js

import { createEmployeeContract } from './contractform.js';
import { createEmployeeDtr } from './dtrform.js';

export async function init(panel) {
    if (!panel) {
        console.error('Employee Batch panel not found.');
        return;
    }

    const root = panel.querySelector('#monitoringView');

    if (!root) {
        console.error('Monitoring view not found.');
        return;
    }

    const contractContent = root.querySelector('#employeeContractContent');
    const dtrContent      = root.querySelector('#employeeDtrContent');
    const contractTabBtn  = root.querySelector('#employeeContractTab');
    const dtrTabBtn       = root.querySelector('#employeeDtrTab');

    if (!contractContent || !dtrContent || !contractTabBtn || !dtrTabBtn) {
        console.error('Monitoring tabs or containers not found.');
        return;
    }

    // Shared context passed to each form factory
    const ctx = {
        panel: root,
        get: (selector) => root.querySelector(selector),
    };

    // Build the two dynamic forms
    const contractForm = createEmployeeContract(ctx);
    const dtrForm      = createEmployeeDtr(ctx);

    // Render both once
    contractContent.innerHTML = contractForm.render();
    dtrContent.innerHTML      = dtrForm.render();

    // Mount both
    contractForm.mount();
    dtrForm.mount();

    // Tab switching
    let activeTab = 'contract';

    function setActiveTab(tab) {
        if (tab === activeTab) return;

        activeTab = tab;

        const isContract = tab === 'contract';

        contractContent.classList.toggle('hidden', !isContract);
        dtrContent.classList.toggle('hidden', isContract);

        // Contract tab button
        contractTabBtn.classList.toggle('border-blue-600', isContract);
        contractTabBtn.classList.toggle('bg-white', isContract);
        contractTabBtn.classList.toggle('dark:bg-gray-700', isContract);
        contractTabBtn.classList.toggle('text-blue-600', isContract);
        contractTabBtn.classList.toggle('dark:text-blue-400', isContract);

        contractTabBtn.classList.toggle('border-transparent', !isContract);
        contractTabBtn.classList.toggle('bg-gray-100', !isContract);
        contractTabBtn.classList.toggle('dark:bg-gray-800', !isContract);
        contractTabBtn.classList.toggle('text-gray-500', !isContract);
        contractTabBtn.classList.toggle('dark:text-gray-400', !isContract);

        // DTR tab button
        dtrTabBtn.classList.toggle('border-blue-600', !isContract);
        dtrTabBtn.classList.toggle('bg-white', !isContract);
        dtrTabBtn.classList.toggle('dark:bg-gray-700', !isContract);
        dtrTabBtn.classList.toggle('text-blue-600', !isContract);
        dtrTabBtn.classList.toggle('dark:text-blue-400', !isContract);

        dtrTabBtn.classList.toggle('border-transparent', isContract);
        dtrTabBtn.classList.toggle('bg-gray-100', isContract);
        dtrTabBtn.classList.toggle('dark:bg-gray-800', isContract);
        dtrTabBtn.classList.toggle('text-gray-500', isContract);
        dtrTabBtn.classList.toggle('dark:text-gray-400', isContract);
    }

    contractTabBtn.addEventListener('click', () => setActiveTab('contract'));
    dtrTabBtn.addEventListener('click', () => setActiveTab('dtr'));
}