// Entry point ng batch payroll. Tinatawag ng tab manager ang init(panel).
import { bindButtons } from './button.js';
import { loadClients } from './selection.js';
import { render } from './payrollbatchform.js';
import { state, resetRows } from './state.js';

export * from './config.js';
export * from './api.js';
export * from './state.js';
export * from './payrollbatchform.js';
export * from './selection.js';
export * from './upload.js';
export * from './mapping.js';
export * from './save.js';
export * from './swal.js';
export * from './button.js';

export function init() {
    // Malinis na state tuwing bubuksan ulit ang tab.
    Object.assign(state, { clientId: '', periodId: '', closed: false, busy: false, search: '', filter: 'all' });
    resetRows();
    bindButtons();
    render();
    loadClients();
}