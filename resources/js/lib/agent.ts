// The visitor's own Claude key lives only in this browser and rides each request as a header
const KEY = 'agent.claude_key';

export const keyPattern = /^sk-ant-[A-Za-z0-9_-]{20,200}$/;

export function getKey(): string | null {
    try {
        return localStorage.getItem(KEY);
    } catch {
        return null;
    }
}

export function setKey(value: string | null): void {
    try {
        if (value) {
            localStorage.setItem(KEY, value);
        } else {
            localStorage.removeItem(KEY);
        }
    } catch {
        // Private mode: the key lasts for this page only
    }
    window.dispatchEvent(new Event('agent-key'));
}

export function keyHeaders(): Record<string, string> {
    const key = getKey();

    return key ? { 'X-Claude-Key': key } : {};
}

function xsrf(): string {
    const match = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]*)/);

    return match ? decodeURIComponent(match[1]) : '';
}

export class ApiError extends Error {
    constructor(
        message: string,
        public status: number,
        public body: Record<string, unknown>,
    ) {
        super(message);
    }
}

// JSON POST to our own routes, with CSRF and the key header
export async function postJson<T>(
    url: string,
    data: Record<string, unknown> = {},
): Promise<T> {
    const response = await fetch(url, {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
            'Content-Type': 'application/json',
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-XSRF-TOKEN': xsrf(),
            ...keyHeaders(),
        },
        body: JSON.stringify(data),
    });
    const body = (await response.json().catch(() => ({}))) as Record<
        string,
        unknown
    >;

    if (!response.ok && response.status !== 409) {
        const message =
            (body.message as string | undefined) ??
            `Something went wrong (${response.status}).`;
        throw new ApiError(message, response.status, body);
    }

    return body as T;
}

export async function getJson<T>(url: string): Promise<T> {
    const response = await fetch(url, {
        credentials: 'same-origin',
        headers: {
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
        },
    });

    if (!response.ok) {
        throw new ApiError(
            `Something went wrong (${response.status}).`,
            response.status,
            {},
        );
    }

    return (await response.json()) as T;
}

export function timeAgo(iso: string | null): string {
    if (!iso) {
        return '';
    }

    const seconds = Math.round((Date.now() - new Date(iso).getTime()) / 1000);

    if (seconds < 60) {
        return 'just now';
    }

    if (seconds < 3600) {
        return `${Math.floor(seconds / 60)} min ago`;
    }

    if (seconds < 86400) {
        return `${Math.floor(seconds / 3600)} h ago`;
    }

    return new Date(iso).toLocaleDateString(undefined, {
        month: 'short',
        day: 'numeric',
    });
}

export const STATUS_TONE = {
    running: 'blue',
    waiting: 'amber',
    done: 'green',
    failed: 'red',
    stopped: 'neutral',
    ok: 'green',
    error: 'red',
    approved: 'green',
    edited: 'violet',
    skipped: 'neutral',
    blocked: 'red',
} as const;
