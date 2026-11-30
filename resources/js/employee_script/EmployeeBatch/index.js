// Employee Batch barrel - exports init(panel) para sa tab manager

import { initializeEmployeeBatch } from './employeebatch.js';

export async function init(panel) {
    if (!panel) return;

    await initializeEmployeeBatch({ panel });
}