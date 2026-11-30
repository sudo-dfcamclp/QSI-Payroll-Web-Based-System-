
import { createEmployeeBatchImport } from './importform.js';
import { createEmployeeBatchExport } from './exportform.js';

export async function initializeEmployeeBatch({ panel }) {

    if (!panel) return;

    const get = (id) => panel.querySelector(`#${id}`);

    // Navigation elements
    const importTab = get('employeeImportTab');
    const exportTab = get('employeeExportTab');

    // Content containers
    const importContent = get('employeeImportContent');
    const exportContent = get('employeeExportContent');

    // Validate required elements
    if (!importTab || !exportTab || !importContent || !exportContent) {
        console.error('[Employee Batch] Required elements not found.', {
            importTab: !!importTab,
            exportTab: !!exportTab,
            importContent: !!importContent,
            exportContent: !!exportContent
        });

        return;
    }

    // Create modules
    const importModule = createEmployeeBatchImport({ panel, get });
    const exportModule = createEmployeeBatchExport({ panel, get });

    // Render contents
    importContent.innerHTML = importModule.render();
    exportContent.innerHTML = exportModule.render();

    // Mount modules
    importModule.mount();
    exportModule.mount();


const activeClasses = ['border-blue-600', 'bg-white', 'dark:bg-gray-700', 'text-blue-600', 'dark:text-blue-400'];
const inactiveClasses = ['border-transparent', 'bg-gray-100', 'dark:bg-gray-800', 'text-gray-500', 'dark:text-gray-400'];


    function setActiveTab(tab) {

        if (tab === 'import') {

            importTab.classList.remove(...inactiveClasses);
            importTab.classList.add(...activeClasses);

            exportTab.classList.remove(...activeClasses);
            exportTab.classList.add(...inactiveClasses);

            importContent.classList.remove('hidden');
            exportContent.classList.add('hidden');

        } else {

            exportTab.classList.remove(...inactiveClasses);
            exportTab.classList.add(...activeClasses);

            importTab.classList.remove(...activeClasses);
            importTab.classList.add(...inactiveClasses);

            exportContent.classList.remove('hidden');
            importContent.classList.add('hidden');
        }
    }

    // Navigation events
    importTab.addEventListener('click', () => {
        setActiveTab('import');
    });

    exportTab.addEventListener('click', () => {
        setActiveTab('export');
    });

    // Default tab
    setActiveTab('import');

    console.log('[Employee Batch] Initialized successfully.');
}
