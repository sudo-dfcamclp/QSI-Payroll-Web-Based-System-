import Swal from 'sweetalert2';

export async function loadEmployee(ctx, employeeId) {
    if (!employeeId) {
        return;
    }

    try {
        const response = await fetch(
            ctx.api.show(employeeId),
            {
                method: 'GET',
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                credentials: 'same-origin'
            }
        );

        const result = await response.json();

        if (!response.ok) {
            throw new Error(
                result.message || 'Unable to load employee.'
            );
        }

        const employee = result.data || result.employee || result;

        ctx.populateForm(employee);
        ctx.setMode('view');
        await ctx.loadEmploymentHistory(employee.emp_id, 1);

        if (ctx.state.currentSearchIndex < 0) {
            const foundIndex = ctx.state.searchItems.findIndex(
                item => String(item.emp_id) === String(employee.emp_id)
            );

            if (foundIndex >= 0) {
                ctx.state.currentSearchIndex = foundIndex;
            }
        }

        ctx.updateCounter();
    } catch (error) {
        console.error('Employee load error:', error);

        await Swal.fire({
            icon: 'error',
            title: 'Unable to Load Employee',
            text: error.message || 'The employee information could not be loaded.'
        });
    }
}

export async function navigateEmployee(ctx, direction) {
    if (
        ctx.state.mode !== 'view' ||
        ctx.state.searchItems.length === 0 ||
        ctx.state.currentSearchIndex < 0
    ) {
        return;
    }

    let nextIndex = ctx.state.currentSearchIndex;

    if (direction === 'next') {
        if (ctx.state.currentSearchIndex >= ctx.state.searchItems.length - 1) {
            return;
        }
        nextIndex++;
    } else {
        if (ctx.state.currentSearchIndex <= 0) {
            return;
        }
        nextIndex--;
    }

    const employee = ctx.state.searchItems[nextIndex];

    if (!employee?.emp_id) {
        return;
    }

    ctx.state.currentSearchIndex = nextIndex;

    await ctx.loadEmployee(employee.emp_id);

    ctx.updateCounter();
}

export async function loadEmploymentHistory(ctx, employeeId, page = 1) {
    if (!employeeId) {
        ctx.clearEmploymentHistory();
        return;
    }

    if (ctx.dom.historyTableBody) {
        ctx.dom.historyTableBody.innerHTML = `
            <tr>
                <td colspan="6" class="px-4 py-8 text-center text-gray-500 dark:text-gray-400">
                    <i class="fa-solid fa-spinner fa-spin text-green-600 mr-2"></i>Loading employment history...
                </td>
            </tr>
        `;
    }

    try {
        const params = new URLSearchParams({
            page: String(page),
            per_page: '10'
        });

        const response = await fetch(`${ctx.api.employmentHistory(employeeId)}?${params.toString()}`, {
            method: 'GET',
            headers: {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest'
            },
            credentials: 'same-origin'
        });

        const result = await response.json();

        if (!response.ok || result.success === false) {
            throw new Error(result.message || 'Unable to load employment history.');
        }

        if (String(ctx.state.currentEmployeeId) !== String(employeeId)) {
            return;
        }

        ctx.renderEmploymentHistory(Array.isArray(result.data) ? result.data : []);
        ctx.renderEmploymentHistoryPagination(result.pagination || {});
    } catch (error) {
        console.error('Employment history load error:', error);

        if (ctx.dom.historyTableBody) {
            ctx.dom.historyTableBody.innerHTML = `
                <tr>
                    <td colspan="6" class="px-4 py-8 text-center text-red-500 dark:text-red-400">
                        <i class="fa-solid fa-circle-exclamation mr-2"></i>Unable to load employment history.
                    </td>
                </tr>
            `;
        }

        if (ctx.dom.historyPagination) {
            ctx.dom.historyPagination.innerHTML = '';
        }
    }
}