import { router } from '@inertiajs/react';
import {
    useCallback,
    useEffect,
    useMemo,
    useRef,
    useState,
    useSyncExternalStore,
} from 'react';
import type { Column, TableQuery } from './types';

/** The query without its blanks, as query-string entries. */
function entries(query: Partial<TableQuery>): [string, string][] {
    return Object.entries(query)
        .filter(([key, value]) => {
            if (value === null || value === undefined || value === '') {
                return false;
            }

            // A direction means nothing without a sort to apply it to.
            return !(key === 'direction' && !query.sort);
        })
        .map(([key, value]) => [key, String(value)]);
}

/**
 * The table's state lives in the URL: every change is a visit that keeps
 * scroll and component state, replaces the history entry, and drops the
 * page number (a new filter on page 7 should not land on an empty page 7).
 */
export function useTableNavigation(
    url: string,
    query: TableQuery,
    prefix = '',
) {
    const [busy, setBusy] = useState(false);
    const [pending, setPending] = useState(false);
    const timer = useRef<number | undefined>(undefined);

    useEffect(() => () => window.clearTimeout(timer.current), []);

    // Block repeat input at once; fade only after 200ms so fast visits don't flicker.
    const track = useMemo(
        () => ({
            onStart: () => {
                setPending(true);
                window.clearTimeout(timer.current);
                timer.current = window.setTimeout(() => setBusy(true), 200);
            },
            onFinish: () => {
                window.clearTimeout(timer.current);
                setPending(false);
                setBusy(false);
            },
        }),
        [],
    );

    const apply = useCallback(
        (next: Partial<TableQuery>) => {
            const merged = { ...query, ...next };
            const ownKeys = new Set(
                [...Object.keys(merged), 'page'].map((key) => prefix + key),
            );

            // Keep other tables' state; drop this table's keys and page.
            const current = new URLSearchParams(window.location.search);

            // Copy first: deleting while iterating skips keys.
            for (const key of Array.from(current.keys())) {
                if (ownKeys.has(key) || (prefix && key.startsWith(prefix))) {
                    current.delete(key);
                }
            }

            const data: Record<string, string> = {
                ...Object.fromEntries(current),
                ...Object.fromEntries(
                    entries(merged).map(([key, value]) => [
                        prefix + key,
                        value,
                    ]),
                ),
            };

            router.get(url, data, {
                preserveState: true,
                preserveScroll: true,
                replace: true,
                ...track,
            });
        },
        [url, query, prefix, track],
    );

    /** The current state as export parameters, without paging. */
    const params = useCallback(
        (hidden: string[]) => {
            const search = new URLSearchParams(entries(query));
            search.delete('per_page');

            if (hidden.length > 0) {
                search.set('hide', hidden.join(','));
            }

            return search;
        },
        [query],
    );

    return { apply, params, busy, pending, track };
}

/** Debounce a typed value so search is not a request per keystroke. */
export function useDebouncedSearch(
    value: string,
    onSearch: (value: string) => void,
    delay = 300,
) {
    const [text, setText] = useState(value);
    const [committed, setCommitted] = useState(value);

    // The server is the source of truth: follow it when it moves (back
    // button, "clear filters"), not while the person is still typing.
    const [lastServer, setLastServer] = useState(value);

    if (value !== lastServer) {
        setLastServer(value);

        // The server trims; that echo should not eat the space just typed.
        if (value !== text.trim()) {
            setText(value);
            setCommitted(value);
        }
    }

    useEffect(() => {
        if (text === committed) {
            return;
        }

        const timer = window.setTimeout(() => {
            setCommitted(text);
            onSearch(text.trim());
        }, delay);

        return () => window.clearTimeout(timer);
    }, [text, committed, onSearch, delay]);

    return [text, setText] as const;
}

/*
 * Per-browser table preferences. Read through useSyncExternalStore, so the
 * server render and hydration agree and a changed key is read afresh.
 */
const storeListeners = new Set<() => void>();
// Fallback when storage is blocked: kept for this visit only.
const memoryStore = new Map<string, string | null>();

function readStored(key: string): string | null {
    try {
        return window.localStorage.getItem(key);
    } catch {
        return memoryStore.get(key) ?? null;
    }
}

function writeStored(key: string, value: string | null): void {
    try {
        if (value === null) {
            window.localStorage.removeItem(key);
        } else {
            window.localStorage.setItem(key, value);
        }
    } catch {
        memoryStore.set(key, value);
    }

    storeListeners.forEach((listener) => listener());
}

function subscribeStored(listener: () => void): () => void {
    storeListeners.add(listener);
    window.addEventListener('storage', listener);

    return () => {
        storeListeners.delete(listener);
        window.removeEventListener('storage', listener);
    };
}

/** A JSON value in localStorage; `parse` returns null for anything unusable. */
function useStored<T>(
    key: string,
    parse: (raw: unknown) => T | null,
    fallback: T,
): [T, (next: T | null) => void] {
    const raw = useSyncExternalStore(
        subscribeStored,
        () => readStored(key),
        () => null,
    );

    let value = fallback;

    if (raw !== null) {
        try {
            value = parse(JSON.parse(raw)) ?? fallback;
        } catch {
            value = fallback;
        }
    }

    const set = useCallback(
        (next: T | null) =>
            writeStored(key, next === null ? null : JSON.stringify(next)),
        [key],
    );

    return [value, set];
}

export type TableView = 'table' | 'cards';

/** Per width: phones default to cards, wider screens to a table. */
export type TableViews = { narrow: TableView; wide: TableView };

export const DEFAULT_VIEWS: TableViews = { narrow: 'cards', wide: 'table' };

function parseViews(raw: unknown): TableViews | null {
    if (!raw || typeof raw !== 'object') {
        return null;
    }

    const stored = raw as Record<string, unknown>;
    const pick = (v: unknown, d: TableView): TableView =>
        v === 'table' || v === 'cards' ? v : d;

    return {
        narrow: pick(stored.narrow, DEFAULT_VIEWS.narrow),
        wide: pick(stored.wide, DEFAULT_VIEWS.wide),
    };
}

/** Table or cards, remembered per table and per screen width in this browser. */
export function useTableView(id: string) {
    const [views, setViews] = useStored(
        `ghelys:table:${id}:view`,
        parseViews,
        DEFAULT_VIEWS,
    );

    const choose = useCallback(
        (width: keyof TableViews, view: TableView) =>
            setViews({ ...views, [width]: view }),
        [views, setViews],
    );

    return { views, choose };
}

function parseHidden(raw: unknown): string[] | null {
    return Array.isArray(raw)
        ? raw.filter((v): v is string => typeof v === 'string')
        : null;
}

/** True from Tailwind's `md` (48rem), so JS and CSS switch at the same width. */
export function useWideScreen(): boolean {
    return useSyncExternalStore(
        (listener) => {
            const query = window.matchMedia('(min-width: 48rem)');
            query.addEventListener('change', listener);

            return () => query.removeEventListener('change', listener);
        },
        () => window.matchMedia('(min-width: 48rem)').matches,
        () => true,
    );
}

/**
 * Which columns are hidden, remembered per table in this browser. Purely a
 * convenience: without storage the defaults simply come back.
 */
export function useColumnVisibility<T>(id: string, columns: Column<T>[]) {
    const defaults = useMemo(
        () => columns.filter((c) => c.defaultHidden).map((c) => c.id),
        [columns],
    );
    const [hidden, setHidden] = useStored(
        `ghelys:table:${id}:hidden`,
        parseHidden,
        defaults,
    );

    const toggle = useCallback(
        (columnId: string, visible: boolean) =>
            setHidden(
                visible
                    ? hidden.filter((c) => c !== columnId)
                    : [...hidden, columnId],
            ),
        [hidden, setHidden],
    );

    const reset = useCallback(() => setHidden(null), [setHidden]);

    // Only columns that may be hidden count as hidden.
    const effective = hidden.filter((columnId) =>
        columns.some((c) => c.id === columnId && c.hideable !== false),
    );

    return { hidden: effective, toggle, reset };
}
