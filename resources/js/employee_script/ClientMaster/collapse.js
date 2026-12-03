// collapse.js
// Hybrid collapsible sections para sa Client Form.
// Pure <details>/<summary> ang gumagawa ng open/close.
// Ang JS na ito ay para lang sa:
//   1. Persist open/closed state sa localStorage (optional)
//   2. "Expand All / Collapse All" toggle
//   3. Auto-expand kapag may validation error (future-proof)
//
// DEFAULT STATE: lahat ng collapsible sections ay CLOSED.
// Ang Client Information ay HINDI collapsible — laging open.

const STORAGE_KEY = 'client_form_collapse_state';

/**
 * Kunin ang saved state mula localStorage.
 * Returns: { [sectionId]: boolean } o null kung wala.
 */
function getSavedState() {
    try {
        const raw = localStorage.getItem(STORAGE_KEY);
        return raw ? JSON.parse(raw) : null;
    } catch (_) {
        return null;
    }
}

/**
 * I-save ang current state ng lahat ng collapsible sections.
 */
function saveState(detailsElements) {
    try {
        const stateToSave = {};
        detailsElements.forEach((el, index) => {
            const id = el.dataset.collapseId || `section-${index}`;
            stateToSave[id] = el.open;
        });
        localStorage.setItem(STORAGE_KEY, JSON.stringify(stateToSave));
    } catch (_) {
        // silent — localStorage might be blocked
    }
}

/**
 * I-apply ang saved state sa mga <details> elements.
 * Kung walang saved state, iwanan ang default (closed).
 */
function applySavedState(detailsElements) {
    const saved = getSavedState();
    if (!saved) return;

    detailsElements.forEach((el, index) => {
        const id = el.dataset.collapseId || `section-${index}`;
        if (typeof saved[id] === 'boolean') {
            el.open = saved[id];
        }
    });
}

/**
 * I-set ang lahat ng <details> sa open o closed.
 */
function setAll(detailsElements, open) {
    detailsElements.forEach(el => {
        el.open = open;
    });
    saveState(detailsElements);
}

/**
 * Auto-expand ang <details> na naglalaman ng element na may error.
 *
 * @param {HTMLElement} panel - Ang root panel element
 * @param {string[]} errorFieldIds - Array ng input IDs na may error
 */
export function expandSectionsWithErrors(panel, errorFieldIds = []) {
    if (!panel || !errorFieldIds.length) return;

    const detailsElements = Array.from(
        panel.querySelectorAll('details.client-collapsible')
    );

    if (!detailsElements.length) return;

    detailsElements.forEach(details => {
        const hasError = errorFieldIds.some(id => {
            return details.querySelector(`#${CSS.escape(id)}`);
        });

        if (hasError) {
            details.open = true;
        }
    });

    saveState(detailsElements);
}

/**
 * Initialize ang collapse behavior.
 * Tawagin ito isang beses sa init() ng index.js.
 *
 * @param {HTMLElement} panel - Ang root panel element
 */
export function initializeCollapse(panel) {
    if (!panel) return;

    const detailsElements = Array.from(
        panel.querySelectorAll('details.client-collapsible')
    );

    if (!detailsElements.length) return;

    // 1. Bigyan ng stable ID ang bawat section (para sa localStorage)
    detailsElements.forEach((el, index) => {
        if (!el.dataset.collapseId) {
            const heading = el.querySelector('summary h2');
            const slug = heading
                ? heading.textContent
                    .toLowerCase()
                    .replace(/[^a-z0-9]+/g, '-')
                    .replace(/(^-|-$)/g, '')
                : `section-${index}`;
            el.dataset.collapseId = slug;
        }
    });

    // 2. I-apply ang saved state kung meron.
    //    Kung wala, mananatiling CLOSED lahat (default).
    applySavedState(detailsElements);

    // 3. I-save ang state tuwing magbabago ang isang section
    detailsElements.forEach(el => {
        el.addEventListener('toggle', () => {
            saveState(detailsElements);
        });
    });

    // 4. Gumawa ng "Expand All / Collapse All" toggle button
    createExpandAllButton(panel, detailsElements);
}

/**
 * Gumawa ng "Expand All / Collapse All" toggle button.
 * Ilalagay ito sa sticky toolbar kung meron.
 */
function createExpandAllButton(panel, detailsElements) {
    const toolbar = panel.querySelector('section.sticky');
    if (!toolbar) return;

    // Ayaw nating mag-duplicate kung may existing na
    if (panel.querySelector('#collapseToggleButton')) return;

    const button = document.createElement('button');
    button.type = 'button';
    button.id = 'collapseToggleButton';
    button.className =
        'inline-flex items-center justify-center gap-2 px-3 py-2.5 rounded-xl ' +
        'text-sm font-medium text-gray-600 dark:text-gray-300 ' +
        'bg-gray-100 dark:bg-gray-600 hover:bg-gray-200 dark:hover:bg-gray-500 ' +
        'transition-colors cursor-pointer';

    const allOpen = () => detailsElements.every(el => el.open);

    const updateButtonText = () => {
        button.innerHTML = allOpen()
            ? '<i class="fa-solid fa-angles-up mr-1"></i>Collapse All'
            : '<i class="fa-solid fa-angles-down mr-1"></i>Expand All';
    };

    updateButtonText();

    button.addEventListener('click', () => {
        setAll(detailsElements, !allOpen());
        updateButtonText();
    });

    detailsElements.forEach(el => {
        el.addEventListener('toggle', updateButtonText);
    });

    const actionGroup = toolbar.querySelector('.flex.w-full.items-center');
    if (actionGroup) {
        actionGroup.appendChild(button);
    } else {
        toolbar.appendChild(button);
    }
}