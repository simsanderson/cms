import { __ } from '@/lib/words';

/** For the few calls that fetch data without changing screen. */
export async function api<T>(url: string, options: RequestInit = {}): Promise<T> {
    const token = decodeURIComponent(document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]*)/)?.[1] ?? '');

    const response = await fetch(url, {
        ...options,
        headers: {
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-XSRF-TOKEN': token,
            ...(typeof options.body === 'string' ? { 'Content-Type': 'application/json' } : {}),
            ...options.headers,
        },
    });

    const data = response.status === 204 ? {} : await response.json().catch(() => ({}));

    if (!response.ok) {
        const errors = (data as { errors?: Record<string, string[]> }).errors;
        const message = errors ? Object.values(errors)[0][0] : (data as { message?: string }).message;

        throw new Error(message || __('Something went wrong'));
    }

    return data as T;
}
