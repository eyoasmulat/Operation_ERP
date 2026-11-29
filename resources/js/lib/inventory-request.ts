export type ValidationErrors = Record<string, string>;

export class InventoryRequestError extends Error {
    public readonly errors: ValidationErrors;

    public constructor(message: string, errors: ValidationErrors = {}) {
        super(message);
        this.name = 'InventoryRequestError';
        this.errors = errors;
    }
}

function csrfToken(): string {
    return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';
}

export async function inventoryFetch<T = Record<string, unknown>>(
    url: string,
    method: 'GET' | 'POST' | 'PUT' | 'DELETE' = 'GET',
    body?: Record<string, unknown> | FormData
): Promise<T> {
    const isForm = body instanceof FormData;
    const response = await fetch(url, {
        method,
        credentials: 'same-origin',
        headers: {
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-CSRF-TOKEN': csrfToken(),
            ...(isForm || body === undefined ? {} : { 'Content-Type': 'application/json' }),
        },
        body: body === undefined ? undefined : isForm ? body : JSON.stringify(body),
    });

    const data: Record<string, unknown> = await response.json().catch(() => ({}));

    if (!response.ok) {
        const errors: ValidationErrors = {};

        for (const [key, value] of Object.entries((data.errors as Record<string, unknown>) ?? {})) {
            errors[key] = Array.isArray(value) ? String(value[0]) : String(value);
        }

        throw new InventoryRequestError(String(data.message ?? `Request failed (${response.status}).`), errors);
    }

    return data as T;
}
