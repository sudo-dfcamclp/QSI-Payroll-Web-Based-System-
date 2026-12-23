export const state = {
    clientId: '', periodId: '', closed: false, busy: false,
    columns: [], rows: [], uploaded: false,
    page: 1, search: '', filter: 'all',
};

export const context = () => ({ client_id: state.clientId, period_id: state.periodId });

// Valid = na-compute, walang error, at hindi pa Done.
export const isReady = (r) => !r.done && !r.saved && r.net !== undefined && r.errors.length === 0;

export function resetRows() {
    Object.assign(state, { rows: [], columns: [], uploaded: false, page: 1 });
}