import { Check, ChevronDown, Search, X } from 'lucide-react';
import { useMemo, useRef, useState } from 'react';
import type { KeyboardEvent } from 'react';
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@/components/ui/popover';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetTitle,
} from '@/components/ui/sheet';
import { useIsMobile } from '@/hooks/use-mobile';
import { cn } from '@/lib/utils';
import type { Filter, FilterOption } from './types';

/** Show a search box above this many options. */
const SEARCH_FROM = 8;

/**
 * A filter's options: popover on desktop, bottom sheet on phones.
 * Searchable and grouped when the list is long.
 */
export function FilterPicker({
    filter,
    value,
    onChange,
}: {
    filter: Filter;
    value: string;
    onChange: (value: string | null) => void;
}) {
    const isMobile = useIsMobile();
    const [open, setOpen] = useState(false);
    const allValue = filter.allValue ?? '';
    const allLabel = filter.allLabel ?? `All ${filter.label.toLowerCase()}`;
    const selected = filter.options.find((o) => o.value === value);
    const active = value !== allValue && selected !== undefined;

    function pick(next: string) {
        onChange(next === allValue ? null : next);
        setOpen(false);
    }

    const trigger = (
        <button
            type="button"
            onClick={isMobile ? () => setOpen(true) : undefined}
            aria-label={`Filter by ${filter.label.toLowerCase()}`}
            className={cn(
                'flex h-9 w-full min-w-0 items-center gap-2 rounded-md border border-input bg-transparent px-3 text-left text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 sm:w-44 dark:bg-input/30',
                active && 'border-brand-blue/50 dark:border-primary/50',
            )}
        >
            <span className="min-w-0 flex-1 truncate">
                {active ? (
                    <>
                        <span className="text-muted-foreground">
                            {filter.label}:{' '}
                        </span>
                        {selected.label}
                    </>
                ) : (
                    allLabel
                )}
            </span>
            <ChevronDown className="size-4 shrink-0 opacity-50" />
        </button>
    );

    const list = (
        <OptionList
            filter={filter}
            value={value}
            allValue={allValue}
            allLabel={allLabel}
            onPick={pick}
            large={isMobile}
        />
    );

    if (isMobile) {
        return (
            <>
                {trigger}
                <Sheet open={open} onOpenChange={setOpen}>
                    <SheetContent
                        side="bottom"
                        className="max-h-[85dvh] gap-0 rounded-t-2xl pb-[env(safe-area-inset-bottom)]"
                    >
                        <SheetTitle className="px-4 pt-4 pb-2 text-base">
                            {filter.label}
                        </SheetTitle>
                        <SheetDescription className="sr-only">
                            Pick one to filter the table.
                        </SheetDescription>
                        {list}
                    </SheetContent>
                </Sheet>
            </>
        );
    }

    return (
        <Popover open={open} onOpenChange={setOpen}>
            <PopoverTrigger asChild>{trigger}</PopoverTrigger>
            <PopoverContent className="w-72 p-0">{list}</PopoverContent>
        </Popover>
    );
}

function OptionList({
    filter,
    value,
    allValue,
    allLabel,
    onPick,
    large,
}: {
    filter: Filter;
    value: string;
    allValue: string;
    allLabel: string;
    onPick: (value: string) => void;
    large: boolean;
}) {
    const [query, setQuery] = useState('');
    const [cursor, setCursor] = useState(0);
    const listRef = useRef<HTMLDivElement>(null);
    const searchable = filter.options.length >= SEARCH_FROM;

    const options = useMemo(() => {
        const needle = query.trim().toLowerCase();
        const matches = filter.options.filter(
            (o) =>
                o.value !== allValue &&
                (needle === '' ||
                    o.label.toLowerCase().includes(needle) ||
                    o.group?.toLowerCase().includes(needle)),
        );

        return needle === ''
            ? [{ value: allValue, label: allLabel } as FilterOption, ...matches]
            : matches;
    }, [filter.options, query, allValue, allLabel]);

    // Group headings in first-seen order.
    const groups = useMemo(() => {
        const map = new Map<string, FilterOption[]>();

        for (const option of options) {
            const key = option.value === allValue ? '' : (option.group ?? '');
            map.set(key, [...(map.get(key) ?? []), option]);
        }

        return [...map.entries()];
    }, [options, allValue]);

    function onKeyDown(e: KeyboardEvent) {
        if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
            e.preventDefault();
            const next =
                (cursor + (e.key === 'ArrowDown' ? 1 : -1) + options.length) %
                Math.max(options.length, 1);
            setCursor(next);
            listRef.current
                ?.querySelector(`[data-index="${next}"]`)
                ?.scrollIntoView({ block: 'nearest' });
        } else if (e.key === 'Enter' && options[cursor]) {
            e.preventDefault();
            onPick(options[cursor].value);
        }
    }

    let index = -1;

    return (
        <div onKeyDown={onKeyDown} className="flex min-h-0 flex-col">
            {searchable && (
                <div className="flex items-center gap-2 border-b px-3">
                    <Search className="size-4 shrink-0 text-muted-foreground" />
                    <input
                        autoFocus={!large}
                        value={query}
                        onChange={(e) => {
                            setQuery(e.target.value);
                            setCursor(0);
                        }}
                        placeholder={`Search ${filter.label.toLowerCase()}`}
                        className={cn(
                            'w-full min-w-0 bg-transparent outline-none placeholder:text-muted-foreground',
                            large ? 'h-12 text-base' : 'h-10 text-sm',
                        )}
                    />
                    {query && (
                        <button
                            type="button"
                            onClick={() => setQuery('')}
                            aria-label="Clear search"
                            className="text-muted-foreground hover:text-foreground"
                        >
                            <X className="size-4" />
                        </button>
                    )}
                </div>
            )}

            <div
                ref={listRef}
                role="listbox"
                aria-label={filter.label}
                className={cn(
                    'overflow-y-auto overscroll-contain p-1',
                    large ? 'max-h-[60dvh]' : 'max-h-80',
                )}
            >
                {options.length === 0 && (
                    <p className="px-3 py-6 text-center text-sm text-muted-foreground">
                        Nothing matches “{query}”
                    </p>
                )}

                {groups.map(([group, items]) => (
                    <div
                        key={group || '_'}
                        role="group"
                        aria-label={group || undefined}
                    >
                        {group && (
                            <p className="px-2 pt-2 pb-1 text-[11px] font-medium tracking-wide text-muted-foreground uppercase">
                                {group}
                            </p>
                        )}
                        {items.map((option) => {
                            index += 1;
                            const i = index;
                            const isSelected = option.value === value;

                            return (
                                <button
                                    key={option.value}
                                    type="button"
                                    role="option"
                                    aria-selected={isSelected}
                                    data-index={i}
                                    onClick={() => onPick(option.value)}
                                    onMouseEnter={() => setCursor(i)}
                                    className={cn(
                                        'flex w-full items-center gap-2 rounded-sm px-2 text-left',
                                        large
                                            ? 'min-h-11 text-base'
                                            : 'min-h-8 text-sm',
                                        i === cursor && 'bg-accent',
                                        option.count === 0 &&
                                            'text-muted-foreground',
                                    )}
                                >
                                    <Check
                                        className={cn(
                                            'size-4 shrink-0',
                                            isSelected
                                                ? 'opacity-100'
                                                : 'opacity-0',
                                        )}
                                    />
                                    <span className="min-w-0 flex-1 truncate">
                                        {option.label}
                                    </span>
                                    {option.count !== undefined && (
                                        <span className="text-xs text-muted-foreground tabular-nums">
                                            {option.count.toLocaleString()}
                                        </span>
                                    )}
                                </button>
                            );
                        })}
                    </div>
                ))}
            </div>
        </div>
    );
}
