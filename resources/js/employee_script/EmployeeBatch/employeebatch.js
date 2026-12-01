import { createEmployeeBatchImport } from './importform.js';
import { createEmployeeBatchExport } from './exportform.js';

export async function initializeEmployeeBatch({ panel }) {
    if (!panel) return;

    const get = (id) => panel.querySelector(`#${id}`);

    const importTab = get('employeeImportTab');
    const exportTab = get('employeeExportTab');
    const importContent = get('employeeImportContent');
    const exportContent = get('employeeExportContent');

    if (!importTab || !exportTab || !importContent || !exportContent) {
        console.error('[Employee Batch] Required elements not found.', {
            importTab: !!importTab,
            exportTab: !!exportTab,
            importContent: !!importContent,
            exportContent: !!exportContent
        });
        return;
    }

    const importModule = createEmployeeBatchImport({ panel, get });
    const exportModule = createEmployeeBatchExport({ panel, get });

    importContent.innerHTML = importModule.render();
    exportContent.innerHTML = exportModule.render();

    importModule.mount();
    exportModule.mount();

    const activeClasses = [
        'border-blue-600', 'bg-white', 'dark:bg-gray-700',
        'text-blue-600', 'dark:text-blue-400'
    ];
    const inactiveClasses = [
        'border-transparent', 'bg-gray-100', 'dark:bg-gray-800',
        'text-gray-500', 'dark:text-gray-400'
    ];

    function setActiveTab(tab) {
        const isImport = tab === 'import';

        (isImport ? importTab : exportTab).classList.remove(...inactiveClasses);
        (isImport ? importTab : exportTab).classList.add(...activeClasses);

        (isImport ? exportTab : importTab).classList.remove(...activeClasses);
        (isImport ? exportTab : importTab).classList.add(...inactiveClasses);

        importContent.classList.toggle('hidden', !isImport);
        exportContent.classList.toggle('hidden', isImport);
    }

    importTab.addEventListener('click', () => setActiveTab('import'));
    exportTab.addEventListener('click', () => setActiveTab('export'));

    setActiveTab('import');

    console.log('[Employee Batch] Initialized successfully.');
}
