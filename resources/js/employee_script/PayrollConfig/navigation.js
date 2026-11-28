export function createConfigNavigation({
    view,
    contentArea,
    tabs,
    initialKey,
    onTabChange
}) {
    let activeKey = initialKey;
    const header = document.createElement('div');
    header.className = 'relative flex flex-wrap items-end gap-1 sm:gap-2 z-10 px-2 w-full';

    const buttonWrap = document.createElement('div');
    buttonWrap.className = 'flex flex-nowrap gap-1 sm:gap-2 w-full overflow-hidden';
    header.appendChild(buttonWrap);

    tabs.forEach(tab => {
        const button = document.createElement('button');
        button.type = 'button';
        button.dataset.configTab = tab.key;
        button.innerHTML = `
            <i class="${tab.icon} text-lg md:text-sm"></i>
            <span class="hidden md:inline-block md:ml-2">${tab.label}</span>
        `;
        button.className = 'flex-1 sm:flex-none flex items-center justify-center px-0 sm:px-6 py-3 rounded-t-xl transition-all duration-300 ease-in-out border-b-2 border-transparent text-gray-500 dark:text-gray-400 hover:text-gray-700 dark:hover:text-gray-200 bg-transparent whitespace-nowrap cursor-pointer';
        button.addEventListener('click', () => activateTab(tab.key));
        buttonWrap.appendChild(button);
    });

    contentArea.parentNode.insertBefore(header, contentArea);

    function updateTabStyles() {
        buttonWrap.querySelectorAll('[data-config-tab]').forEach(btn => {
            const isActive = btn.dataset.configTab === activeKey;

            if (isActive) {
                btn.classList.remove(
                    'text-gray-500',
                    'dark:text-gray-400',
                    'bg-transparent',
                    'border-transparent',
                    'hover:text-gray-700',
                    'dark:hover:text-gray-200'
                );

                btn.classList.add(
                    'bg-white',
                    'dark:bg-gray-700',
                    'text-gray-800',
                    'dark:text-gray-100',
                    'font-semibold',
                    'border-white',
                    'dark:border-gray-700',
                    '-mb-[1px]',
                    'shadow-[-2px_-2px_5px_rgba(0,0,0,0.05),2px_-2px_5px_rgba(0,0,0,0.05)]'
                );
            } else {
                btn.classList.remove(
                    'bg-white',
                    'dark:bg-gray-700',
                    'text-gray-800',
                    'dark:text-gray-100',
                    'font-semibold',
                    'border-white',
                    'dark:border-gray-700',
                    '-mb-[1px]',
                    'shadow-[-2px_-2px_5px_rgba(0,0,0,0.05),2px_-2px_5px_rgba(0,0,0,0.05)]'
                );

                btn.classList.add(
                    'bg-transparent',
                    'text-gray-500',
                    'dark:text-gray-400',
                    'border-transparent',
                    'hover:text-gray-700',
                    'dark:hover:text-gray-200'
                );
            }
        });
    }

    function activateTab(key) {
        if (!tabs.some(tab => tab.key === key)) return;
        activeKey = key;
        view.dataset.activeConfigTab = key;
        updateTabStyles();
        onTabChange(key);
    }

    activateTab(activeKey);

    return {
        activateTab,
        getActiveKey: () => activeKey
    };
}