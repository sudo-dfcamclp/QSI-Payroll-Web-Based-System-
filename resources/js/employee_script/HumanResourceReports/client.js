// resources/js/employee_script/HumanResourceReports/client.js
//
// Reusable na Client dropdown. Naglo-load ng clients sa isang <select>.
// Value ng select: ''  = walang napili
//                  'all' = All Clients
//                  '<client_id>' = isang client

export function createClientSelect({
    select,
    url,
    placeholder = '-- Select Client --',
    allLabel = 'All Clients',
    onChange = () => {},
}) {
    let clients = [];

    function fill() {
        const opts = [
            `<option value="">${esc(placeholder)}</option>`,
            `<option value="all">${esc(allLabel)}</option>`,
            ...clients.map(c => `<option value="${esc(c.client_id)}">${esc(c.client_name)}</option>`),
        ];
        select.innerHTML = opts.join('');
    }

    async function load(preloaded = null) {
        if (preloaded) {
            clients = preloaded;
            fill();
            return clients;
        }

        select.disabled = true;
        select.innerHTML = '<option value="">Loading...</option>';
        try {
            const res = await fetch(url, {
                credentials: 'same-origin',
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            });
            if (!res.ok) throw new Error(`HTTP ${res.status}`);
            const json = await res.json();
            clients = json.clients || [];
            fill();
        } catch (e) {
            select.innerHTML = '<option value="">Failed to load clients</option>';
            throw e;
        } finally {
            select.disabled = false;
        }
        return clients;
    }

    select.addEventListener('change', () => onChange(getValue()));

    function getValue() {
        return select.value;
    }

    function isAll() {
        return select.value === 'all';
    }

    function getClientId() {
        return select.value && select.value !== 'all' ? select.value : null;
    }

    function getLabel() {
        return select.options[select.selectedIndex]?.textContent?.trim() || '';
    }

    return { load, getValue, isAll, getClientId, getLabel };
}

function esc(value) {
    return String(value ?? '').replace(/[&<>"']/g, c => (
        { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]
    ));
}