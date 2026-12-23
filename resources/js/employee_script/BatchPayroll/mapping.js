import { state } from './state.js';
import { $ } from './payrollbatchform.js';

const storageKey = () => `batch-map-${state.clientId}`;
const clean = (s) => s.toLowerCase().replace(/[^a-z0-9]/g, '');

function saved() {
    try { return JSON.parse(localStorage.getItem(storageKey())) ?? {}; } catch { return {}; }
}

// Ipinapakita ang dialog. Resolves: {sheet, header_row, mapping}, {reload} o null kapag cancel.
export function askMapping(info) {
    const dialog = $('batchMapping');
    const memory = saved();
    const fields = [
        { key: 'employee_num', label: 'Employee Number' },
        ...info.fields,
        { key: 'expected_gross', label: 'Expected Gross (pang-compare)' },
    ];

    $('mapSheet').replaceChildren(...info.sheets.map((s) => new Option(s, s, false, s === info.sheet)));
    $('mapHeaderRow').value = info.header_row;

    const lines = info.columns.map((col) => {
        const line = document.createElement('div');
        line.className = 'grid grid-cols-1 gap-2 py-2 sm:grid-cols-[minmax(0,1fr)_220px_130px]';
        const text = document.createElement('div');
        text.className = 'min-w-0';
        text.append(col.label, Object.assign(document.createElement('div'), {
            className: 'truncate text-xs text-gray-400', textContent: col.sample,
        }));

        const field = document.createElement('select');
        const unit = document.createElement('select');
        field.className = unit.className = 'rounded-lg border border-gray-200 px-2 py-1 text-sm dark:border-gray-700 dark:bg-gray-900';
        field.append(new Option('Huwag isama', ''), ...fields.map((f) => new Option(f.label, f.key)));
        unit.append(new Option('As is', ''), new Option('Minutes to hours', 'minutes'), new Option('Days to hours', 'days'));

        const before = memory[clean(col.label)];
        const auto = fields.find((f) => clean(f.label) === clean(col.label));
        field.value = before?.field ?? auto?.key ?? '';
        unit.value = before?.unit ?? '';
        field.setAttribute('aria-label', `Field para sa ${col.label}`);
        unit.setAttribute('aria-label', `Unit ng ${col.label}`);

        line.append(text, field, unit);
        return { line, col, field, unit };
    });
    $('mapColumns').replaceChildren(...lines.map((l) => l.line));
    dialog.returnValue = '';
    dialog.showModal();

    return new Promise((resolve) => {
        const reload = (changedSheet) => {
            resolve({ reload: true, sheet: $('mapSheet').value, header_row: changedSheet ? '' : $('mapHeaderRow').value });
            dialog.close('reload');
        };
        $('mapSheet').onchange = () => reload(true);
        $('mapHeaderRow').onchange = () => reload(false);

        dialog.addEventListener('close', () => {
            if (dialog.returnValue !== 'yes') return resolve(null);
            const used = lines.filter((l) => l.field.value);
            const remember = Object.fromEntries(used.map((l) => [clean(l.col.label), { field: l.field.value, unit: l.unit.value }]));
            try { localStorage.setItem(storageKey(), JSON.stringify(remember)); } catch { /* optional lang */ }
            resolve({
                sheet: $('mapSheet').value,
                header_row: $('mapHeaderRow').value,
                mapping: JSON.stringify(used.map((l) => ({ index: l.col.index, field: l.field.value, unit: l.unit.value }))),
            });
        }, { once: true });
    });
}