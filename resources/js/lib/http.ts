/** Laravel sets an XSRF-TOKEN cookie; echoing it back satisfies CSRF for JSON requests. */
function xsrfToken(): string {
    const match = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/);
    return match ? decodeURIComponent(match[1]) : '';
}

export class HttpError extends Error {
    constructor(
        public status: number,
        message: string,
        public body: Record<string, unknown> = {},
    ) {
        super(message);
    }
}

export async function patchJson<T>(url: string, payload: unknown): Promise<T> {
    let res: Response;
    try {
        res = await fetch(url, {
            method: 'PATCH',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-XSRF-TOKEN': xsrfToken(),
            },
            body: JSON.stringify(payload),
        });
    } catch {
        throw new HttpError(0, 'You appear to be offline. Changes will be retried.');
    }

    const body = await res.json().catch(() => ({}));
    if (!res.ok) {
        const firstError = body?.errors ? (Object.values(body.errors)[0] as string[])[0] : undefined;
        const message =
            firstError ??
            body?.message ??
            (res.status === 419 ? 'Your session expired. Reload the page.' : res.status === 403 ? 'You no longer have edit access.' : 'Save failed.');
        throw new HttpError(res.status, message, body);
    }
    return body as T;
}
