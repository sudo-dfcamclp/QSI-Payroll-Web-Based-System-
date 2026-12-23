import { CSRF, url } from './config.js';

export async function request(path, { params, body } = {}) {
    const isForm = body instanceof FormData;
    const response = await fetch(url(path, params), {
        method: body ? 'POST' : 'GET',
        credentials: 'same-origin',
        headers: {
            Accept: 'application/json',
            'X-CSRF-TOKEN': CSRF,
            ...(body && !isForm ? { 'Content-Type': 'application/json' } : {}),
        },
        body: body && !isForm ? JSON.stringify(body) : body,
    });
    const json = await response.json().catch(() => ({}));
    if (!response.ok) {
        throw new Error(Object.values(json.errors ?? {}).flat()[0] ?? json.message ?? `Error ${response.status}`);
    }
    return json;
}