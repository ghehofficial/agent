import { Link } from '@inertiajs/react';
import {
    ArrowDown,
    ArrowUp,
    ChevronDown,
    ChevronLeft,
    ChevronRight,
    ChevronsUpDown,
    Columns3,
    Download,
    FileSpreadsheet,
    FileText,
    Inbox,
    LayoutGrid,
    Search,
    Table2,
    Trash2,
    Upload,
    X,
} from 'lucide-react';
import { Fragment, useState } from 'react';
import type { MouseEvent, ReactNode } from 'react';
import { ConfirmAction } from '@/components/portal/confirm-action';
import { EmptyState, NativeSelect } from '@/components/portal/page';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    DropdownMenu,
    DropdownMenuCheckboxItem,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { cn } from '@/lib/utils';
import type { Paginated } from '@/types';
import { downloadCsv, downloadPdf } from './export';
import { FilterPicker } from './filter-picker';

import {
    useColumnVisibility,
    useDebouncedSearch,
    useTableNavigation,
    useTableView,
    useWideScreen,
    DEFAULT_VIEWS,
} from './hooks';
import type { TableView, TableViews } from './hooks';
import { ImportDialog } from './import-dialog';
import type {
    BulkDelete,
    Column,
    EmptyConfig,
    ExportConfig,
    Filter,
    ImportConfig,
    RowDelete,
    TableQuery,
} from './types';

const PER_PAGE = [10, 25, 50, 100];

type RowId = number | string;

type VisitTracking = ReturnType<typeof useTableNavigation>['track'];

export type DataTableProps<T> = {
    /** Remembers this table's hidden columns. Unique per table. */
    id: string;
    /** Where search, sort, filters and paging send their visits. */
    url: string;
    data: Paginated<T>;
    query: TableQuery;
    columns: Column<T>[];
    rowId: (row: T) => RowId;
    /** Query-key prefix, for several tables on one page. Match the server's. */
    prefix?: string;

    /** `false` hides the search box. */
    searchable?: boolean;
    searchPlaceholder?: string;
    filters?: Filter[];

    /** Show checkboxes. Rows `canSelect` rejects get none. */
    selectable?: boolean;
    canSelect?: (row: T) => boolean;
    bulkDelete?: BulkDelete;
    /** More buttons for the selection bar. */
    bulkActions?: (ids: RowId[], clear: () => void) => ReactNode;

    rowDelete?: RowDelete<T>;
    /** A menu or buttons at the end of each row. */
    rowActions?: (row: T) => ReactNode;
    /** Extra detail under a row, behind a toggle. `null` means no toggle. */
    expanded?: (row: T) => ReactNode | null;
    rowClassName?: (row: T) => string | undefined;
    /** Opens the row, e.g. its view drawer. Controls inside the row are ignored. */
    onRowClick?: (row: T) => void;

    exports?: ExportConfig;
    importer?: ImportConfig;
    /** Buttons beside the import / export controls. */
    actions?: ReactNode;
    /** `false` hides the table/cards switch. */
    views?: boolean;

    empty?: EmptyConfig;
    className?: string;
};

export function DataTable<T>(props: DataTableProps<T>) {
    const {
        id,
        url,
        data,
        query,
        columns,
        rowId,
        filters = [],
        selectable = false,
        canSelect = () => true,
        bulkDelete,
        bulkActions,
        rowDelete,
        rowActions,
        expanded,
        rowClassName,
        exports,
        importer,
        empty,
        prefix = '',
        searchable = true,
        onRowClick,
    } = props;

    const rowClick = (row: T) =>
        onRowClick
            ? (e: MouseEvent) => openRow(e, () => onRowClick(row))
            : undefined;

    const { apply, params, busy, pending, track } = useTableNavigation(
        url,
        query,
        prefix,
    );
    const { hidden, toggle, reset } = useColumnVisibility(id, columns);
    const { views: chosen, choose } = useTableView(id);
    const views = props.views === false ? DEFAULT_VIEWS : chosen;
    // Phones showing cards need the sort menu in their filter grid.
    const sortInGrid = views.narrow === 'cards';
    const uses = (view: TableView) =>
        views.narrow === view || views.wide === view;
    // CSS decides per width, so the first paint is already right.
    const shows = (view: TableView) =>
        cn(
            views.narrow === view ? 'block' : 'hidden',
            views.wide === view ? 'md:block' : 'md:hidden',
        );
    const [picked, setPicked] = useState<RowId[]>([]);
    const [open, setOpen] = useState<RowId[]>([]);
    const [importing, setImporting] = useState(false);

    const visible = columns.filter((column) => !hidden.includes(column.id));
    const sortable = visible.filter((c) => c.sortable);
    const selectableIds = selectable
        ? data.data.filter(canSelect).map(rowId)
        : [];
    // Selection is per page: rows that left the page (deleted, paged away)
    // drop out on their own.
    const selected = picked.filter((rowKey) => selectableIds.includes(rowKey));
    const allChecked =
        selectableIds.length > 0 && selected.length === selectableIds.length
            ? true
            : selected.length > 0
              ? 'indeterminate'
              : false;

    const hasActions = Boolean(rowActions || rowDelete || expanded);
    const tabs = filters.filter((filter) => filter.variant === 'tabs');
    const selects = filters.filter((filter) => filter.variant !== 'tabs');

    const activeFilters = selects.filter(
        (filter) =>
            (query[filter.key] ?? '') !== '' &&
            String(query[filter.key]) !== (filter.allValue ?? ''),
    );
    const narrowed = query.search !== '' || activeFilters.length > 0;

    const clear = () => setPicked([]);

    function change(next: Partial<TableQuery>) {
        clear();
        apply(next);
    }

    function sortBy(columnId: string) {
        if (query.sort !== columnId) {
            change({ sort: columnId, direction: 'asc' });
        } else if (query.direction === 'asc') {
            change({ sort: columnId, direction: 'desc' });
        } else {
            change({ sort: null });
        }
    }

    function describe(): string[] {
        const parts: string[] = [];

        if (query.search) {
            parts.push(`Search: "${query.search}"`);
        }

        for (const filter of filters) {
            const value = String(query[filter.key] ?? '');
            const option = filter.options.find((o) => o.value === value);

            if (option && value !== (filter.allValue ?? '')) {
                parts.push(`${filter.label}: ${option.label}`);
            }
        }

        const sorted = columns.find((column) => column.id === query.sort);

        if (sorted) {
            parts.push(
                `Sorted by ${sorted.header} (${query.direction === 'desc' ? 'descending' : 'ascending'})`,
            );
        }

        return parts;
    }

    return (
        <section
            className={cn('min-w-0 rounded-xl border bg-card', props.className)}
            aria-busy={pending}
        >
            {/* Toolbar */}
            <div className="flex flex-col gap-3 border-b p-3">
                {tabs.map((filter) => (
                    <Tabs
                        key={filter.key}
                        filter={filter}
                        value={String(
                            query[filter.key] ?? filter.allValue ?? '',
                        )}
                        onChange={(value) => change({ [filter.key]: value })}
                    />
                ))}

                <div className="flex flex-col gap-2 lg:flex-row lg:flex-wrap lg:items-center">
                    {searchable && (
                        <SearchInput
                            value={query.search}
                            placeholder={props.searchPlaceholder ?? 'Search'}
                            onSearch={(search) => change({ search })}
                        />
                    )}

                    <div className="flex min-w-0 flex-col gap-2 sm:flex-row sm:flex-wrap sm:items-center">
                        {/* Phones: selects in a 2-col grid, a lone last one spans both. */}
                        {(selects.length > 0 ||
                            (sortInGrid && sortable.length > 0)) && (
                            <div className="grid grid-cols-2 gap-2 sm:flex sm:flex-wrap sm:items-center [&>*:last-child:nth-child(odd)]:col-span-2">
                                {selects.map((filter) => (
                                    <FilterPicker
                                        key={filter.key}
                                        filter={filter}
                                        value={String(
                                            query[filter.key] ??
                                                filter.allValue ??
                                                '',
                                        )}
                                        onChange={(value) =>
                                            change({ [filter.key]: value })
                                        }
                                    />
                                ))}

                                {sortInGrid && (
                                    <MobileSort
                                        columns={sortable}
                                        query={query}
                                        onChange={change}
                                        className={
                                            views.wide === 'cards'
                                                ? undefined
                                                : 'md:hidden'
                                        }
                                    />
                                )}
                            </div>
                        )}

                        {/* Cards on wide screens only: the sort sits outside the phone grid. */}
                        {!sortInGrid && views.wide === 'cards' && (
                            <MobileSort
                                columns={sortable}
                                query={query}
                                onChange={change}
                                className="hidden md:block"
                            />
                        )}

                        <div className="flex items-center gap-2 [&>*]:flex-1 sm:[&>*]:flex-none">
                            {props.views !== false && (
                                <ViewToggle views={views} onChoose={choose} />
                            )}

                            <ColumnsMenu
                                columns={columns}
                                hidden={hidden}
                                onToggle={toggle}
                                onReset={reset}
                            />

                            {exports && (
                                <ExportMenu
                                    config={exports}
                                    params={() => params(hidden)}
                                    describe={describe}
                                />
                            )}

                            {importer && (
                                <Button
                                    variant="outline"
                                    size="sm"
                                    className="h-9"
                                    onClick={() => setImporting(true)}
                                >
                                    <Upload /> Import
                                </Button>
                            )}

                            {props.actions}
                        </div>
                    </div>
                </div>

                {narrowed && (
                    <div className="flex flex-wrap items-center gap-1.5 text-xs">
                        <span className="text-muted-foreground tabular-nums">
                            {data.total.toLocaleString()}{' '}
                            {data.total === 1 ? 'match' : 'matches'}
                        </span>
                        {query.search && (
                            <Chip onRemove={() => change({ search: '' })}>
                                “{query.search}”
                            </Chip>
                        )}
                        {activeFilters.map((filter) => (
                            <Chip
                                key={filter.key}
                                onRemove={() => change({ [filter.key]: null })}
                            >
                                {filter.label}:{' '}
                                {filter.options.find(
                                    (o) =>
                                        o.value === String(query[filter.key]),
                                )?.label ?? String(query[filter.key])}
                            </Chip>
                        ))}
                        <Button
                            variant="link"
                            size="sm"
                            className="h-auto px-1 py-0 text-xs"
                            onClick={() =>
                                change({
                                    search: '',
                                    ...Object.fromEntries(
                                        activeFilters.map((f) => [f.key, null]),
                                    ),
                                })
                            }
                        >
                            Clear all
                        </Button>
                    </div>
                )}
            </div>

            {/* Selection bar */}
            {selected.length > 0 && (
                <div className="bg-brand-blue/5 flex flex-wrap items-center justify-between gap-2 border-b px-4 py-2 text-sm">
                    <span className="flex items-center gap-2">
                        <span className="font-medium tabular-nums">
                            {selected.length} selected
                        </span>
                        <Button
                            variant="link"
                            size="sm"
                            className="h-auto p-0 text-xs"
                            onClick={clear}
                        >
                            Clear
                        </Button>
                    </span>
                    <div className="flex flex-wrap gap-2">
                        {bulkActions?.(selected, clear)}
                        {bulkDelete && (
                            <ConfirmAction
                                trigger={
                                    <Button variant="destructive" size="sm">
                                        <Trash2 /> Delete {selected.length}
                                    </Button>
                                }
                                title={bulkDelete.title(selected.length)}
                                description={bulkDelete.description}
                                confirmLabel={
                                    bulkDelete.confirmLabel ?? 'Delete'
                                }
                                destructive
                                method={bulkDelete.method ?? 'post'}
                                url={bulkDelete.url}
                                data={{ ids: selected }}
                            />
                        )}
                    </div>
                </div>
            )}

            <div
                className={cn(
                    'transition-opacity',
                    pending && 'pointer-events-none',
                    busy && 'opacity-60',
                )}
            >
                {data.data.length === 0 ? (
                    <EmptyState
                        icon={empty?.icon ?? Inbox}
                        title={
                            narrowed
                                ? 'Nothing matches'
                                : (empty?.title ?? 'Nothing here yet')
                        }
                        description={
                            narrowed
                                ? 'Try a different search or clear the filters.'
                                : empty?.description
                        }
                    />
                ) : (
                    <>
                        {/* Table view (desktop default) */}
                        {uses('table') && (
                            <div
                                className={cn(
                                    'overflow-x-auto',
                                    shows('table'),
                                )}
                            >
                                <table className="w-full text-sm">
                                    <thead className="border-b text-left text-xs text-muted-foreground">
                                        <tr>
                                            {selectable && (
                                                <th className="w-10 px-4 py-2.5">
                                                    <Checkbox
                                                        checked={allChecked}
                                                        disabled={
                                                            selectableIds.length ===
                                                            0
                                                        }
                                                        onCheckedChange={(v) =>
                                                            setPicked(
                                                                v === true
                                                                    ? selectableIds
                                                                    : [],
                                                            )
                                                        }
                                                        aria-label="Select all on this page"
                                                    />
                                                </th>
                                            )}
                                            {visible.map((column) => (
                                                <th
                                                    key={column.id}
                                                    className={cn(
                                                        'px-4 py-2.5 font-medium whitespace-nowrap',
                                                        column.align ===
                                                            'right' &&
                                                            'text-right',
                                                        column.className,
                                                    )}
                                                    aria-sort={
                                                        query.sort === column.id
                                                            ? query.direction ===
                                                              'asc'
                                                                ? 'ascending'
                                                                : 'descending'
                                                            : undefined
                                                    }
                                                >
                                                    {column.sortable ? (
                                                        <SortButton
                                                            column={column}
                                                            query={query}
                                                            onSort={() =>
                                                                sortBy(
                                                                    column.id,
                                                                )
                                                            }
                                                        />
                                                    ) : (
                                                        column.header
                                                    )}
                                                </th>
                                            ))}
                                            {hasActions && (
                                                <th className="w-12 px-4 py-2.5">
                                                    <span className="sr-only">
                                                        Actions
                                                    </span>
                                                </th>
                                            )}
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y">
                                        {data.data.map((row) => {
                                            const key = rowId(row);
                                            const isSelected =
                                                selected.includes(key);
                                            const detail =
                                                expanded?.(row) ?? null;
                                            const isOpen = open.includes(key);

                                            return (
                                                <Fragment key={key}>
                                                    <tr
                                                        onClick={rowClick(row)}
                                                        className={cn(
                                                            'align-middle transition-colors hover:bg-muted/30',
                                                            onRowClick &&
                                                                'cursor-pointer',
                                                            isSelected &&
                                                                'bg-brand-blue/5 hover:bg-brand-blue/5',
                                                            rowClassName?.(row),
                                                        )}
                                                    >
                                                        {selectable && (
                                                            <td className="px-4 py-3">
                                                                {canSelect(
                                                                    row,
                                                                ) && (
                                                                    <RowCheckbox
                                                                        checked={
                                                                            isSelected
                                                                        }
                                                                        onChange={(
                                                                            on,
                                                                        ) =>
                                                                            setPicked(
                                                                                (
                                                                                    current,
                                                                                ) =>
                                                                                    on
                                                                                        ? [
                                                                                              ...current,
                                                                                              key,
                                                                                          ]
                                                                                        : current.filter(
                                                                                              (
                                                                                                  k,
                                                                                              ) =>
                                                                                                  k !==
                                                                                                  key,
                                                                                          ),
                                                                            )
                                                                        }
                                                                    />
                                                                )}
                                                            </td>
                                                        )}
                                                        {visible.map(
                                                            (column) => (
                                                                <td
                                                                    key={
                                                                        column.id
                                                                    }
                                                                    className={cn(
                                                                        'px-4 py-3',
                                                                        column.align ===
                                                                            'right' &&
                                                                            'text-right tabular-nums',
                                                                        column.className,
                                                                    )}
                                                                >
                                                                    {column.cell(
                                                                        row,
                                                                    )}
                                                                </td>
                                                            ),
                                                        )}
                                                        {hasActions && (
                                                            <td className="px-4 py-3">
                                                                <RowControls
                                                                    row={row}
                                                                    rowDelete={
                                                                        rowDelete
                                                                    }
                                                                    rowActions={
                                                                        rowActions
                                                                    }
                                                                    hasDetail={
                                                                        detail !==
                                                                        null
                                                                    }
                                                                    isOpen={
                                                                        isOpen
                                                                    }
                                                                    onToggle={() =>
                                                                        setOpen(
                                                                            (
                                                                                current,
                                                                            ) =>
                                                                                isOpen
                                                                                    ? current.filter(
                                                                                          (
                                                                                              k,
                                                                                          ) =>
                                                                                              k !==
                                                                                              key,
                                                                                      )
                                                                                    : [
                                                                                          ...current,
                                                                                          key,
                                                                                      ],
                                                                        )
                                                                    }
                                                                />
                                                            </td>
                                                        )}
                                                    </tr>
                                                    {isOpen &&
                                                        detail !== null && (
                                                            <tr className="bg-muted/30">
                                                                <td
                                                                    colSpan={
                                                                        visible.length +
                                                                        (selectable
                                                                            ? 1
                                                                            : 0) +
                                                                        1
                                                                    }
                                                                    className="px-4 py-3"
                                                                >
                                                                    {detail}
                                                                </td>
                                                            </tr>
                                                        )}
                                                </Fragment>
                                            );
                                        })}
                                    </tbody>
                                </table>
                            </div>
                        )}

                        {/* Card view (phone default) */}
                        {uses('cards') && (
                            <div className={shows('cards')}>
                                {selectable && selectableIds.length > 0 && (
                                    <label className="flex items-center gap-3 border-b px-4 py-2.5 text-xs text-muted-foreground">
                                        <Checkbox
                                            checked={allChecked}
                                            onCheckedChange={(v) =>
                                                setPicked(
                                                    v === true
                                                        ? selectableIds
                                                        : [],
                                                )
                                            }
                                        />
                                        Select all on this page
                                    </label>
                                )}
                                {/* minmax(0,1fr) keeps cards on screen. */}
                                <ul className="grid grid-cols-1 items-start gap-3 bg-muted/40 p-3 md:grid-cols-2 xl:grid-cols-3">
                                    {data.data.map((row) => {
                                        const key = rowId(row);

                                        return (
                                            <Card
                                                key={key}
                                                row={row}
                                                columns={visible}
                                                selectable={
                                                    selectable && canSelect(row)
                                                }
                                                selected={selected.includes(
                                                    key,
                                                )}
                                                onSelect={(on) =>
                                                    setPicked((current) =>
                                                        on
                                                            ? [...current, key]
                                                            : current.filter(
                                                                  (k) =>
                                                                      k !== key,
                                                              ),
                                                    )
                                                }
                                                rowDelete={rowDelete}
                                                rowActions={rowActions}
                                                detail={expanded?.(row) ?? null}
                                                className={rowClassName?.(row)}
                                                onClick={rowClick(row)}
                                            />
                                        );
                                    })}
                                </ul>
                            </div>
                        )}
                    </>
                )}
            </div>

            <Footer
                data={data}
                query={query}
                onPerPage={(per_page) => change({ per_page })}
                track={track}
                pending={pending}
            />

            {importer && (
                <ImportDialog
                    open={importing}
                    onOpenChange={setImporting}
                    config={importer}
                />
            )}
        </section>
    );
}

function SearchInput({
    value,
    placeholder,
    onSearch,
}: {
    value: string;
    placeholder: string;
    onSearch: (value: string) => void;
}) {
    const [text, setText] = useDebouncedSearch(value, onSearch);

    return (
        <div className="relative min-w-0 flex-1 lg:min-w-64">
            <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
            <Input
                type="search"
                value={text}
                onChange={(e) => setText(e.target.value)}
                placeholder={placeholder}
                className="pl-9"
                aria-label={placeholder}
            />
        </div>
    );
}

function Tabs({
    filter,
    value,
    onChange,
}: {
    filter: Filter;
    value: string;
    onChange: (value: string) => void;
}) {
    return (
        <div
            className="-mx-1 flex gap-1 overflow-x-auto px-1"
            role="tablist"
            aria-label={filter.label}
        >
            {filter.options.map((option) => (
                <button
                    key={option.value}
                    type="button"
                    role="tab"
                    aria-selected={value === option.value}
                    onClick={() => onChange(option.value)}
                    className={cn(
                        'shrink-0 rounded-md px-3 py-1.5 text-xs font-medium transition-colors',
                        value === option.value
                            ? 'bg-brand-blue text-white'
                            : 'text-muted-foreground hover:bg-accent',
                    )}
                >
                    {option.label}
                    {option.count !== undefined && (
                        <span className="ml-1.5 tabular-nums opacity-70">
                            {option.count.toLocaleString()}
                        </span>
                    )}
                </button>
            ))}
        </div>
    );
}

function Chip({
    children,
    onRemove,
}: {
    children: ReactNode;
    onRemove: () => void;
}) {
    return (
        <span className="inline-flex max-w-full items-center gap-1 rounded-full border bg-muted/50 py-0.5 pr-1 pl-2.5">
            <span className="truncate">{children}</span>
            <button
                type="button"
                onClick={onRemove}
                className="rounded-full p-0.5 text-muted-foreground hover:bg-accent hover:text-foreground"
                aria-label="Remove filter"
            >
                <X className="size-3" />
            </button>
        </span>
    );
}

function SortButton<T>({
    column,
    query,
    onSort,
}: {
    column: Column<T>;
    query: TableQuery;
    onSort: () => void;
}) {
    const active = query.sort === column.id;
    const Icon = !active
        ? ChevronsUpDown
        : query.direction === 'asc'
          ? ArrowUp
          : ArrowDown;

    return (
        <button
            type="button"
            onClick={onSort}
            className={cn(
                '-mx-1.5 inline-flex items-center gap-1 rounded px-1.5 py-0.5 transition-colors hover:bg-accent hover:text-foreground',
                active && 'text-foreground',
                column.align === 'right' && 'flex-row-reverse',
            )}
        >
            {column.header}
            <Icon
                className={cn('size-3.5', !active && 'opacity-50')}
                aria-hidden
            />
        </button>
    );
}

/** Cards have no headers to click, so phones sort from a menu. */
function MobileSort<T>({
    columns,
    query,
    onChange,
    className,
}: {
    columns: Column<T>[];
    query: TableQuery;
    onChange: (next: Partial<TableQuery>) => void;
    className?: string;
}) {
    if (columns.length === 0) {
        return null;
    }

    const value = query.sort ? `${query.sort}:${query.direction}` : '';

    return (
        <NativeSelect
            value={value}
            onChange={(e) => {
                const [sort, direction] = e.target.value.split(':');
                onChange(
                    sort
                        ? {
                              sort,
                              direction: direction as TableQuery['direction'],
                          }
                        : { sort: null },
                );
            }}
            className={cn('w-full min-w-0 sm:w-40', className)}
            aria-label="Sort by"
        >
            <option value="">Default order</option>
            {columns.flatMap((column) => [
                <option key={`${column.id}:asc`} value={`${column.id}:asc`}>
                    {column.header} ↑
                </option>,
                <option key={`${column.id}:desc`} value={`${column.id}:desc`}>
                    {column.header} ↓
                </option>,
            ])}
        </NativeSelect>
    );
}

/** Table or cards for the current screen width; each width remembers its own. */
function ViewToggle({
    views,
    onChoose,
}: {
    views: TableViews;
    onChoose: (width: keyof TableViews, view: TableView) => void;
}) {
    const width = useWideScreen() ? 'wide' : 'narrow';
    const options = [
        { view: 'table' as const, label: 'Table view', icon: Table2 },
        { view: 'cards' as const, label: 'Card view', icon: LayoutGrid },
    ];

    return (
        <div
            role="group"
            aria-label="Layout"
            className="inline-flex h-9 shrink-0 grow-0! items-center rounded-md border p-0.5"
        >
            {options.map(({ view, label, icon: Icon }) => {
                const on = views[width] === view;

                return (
                    <button
                        key={view}
                        type="button"
                        aria-label={label}
                        aria-pressed={on}
                        title={label}
                        onClick={() => onChoose(width, view)}
                        className={cn(
                            'inline-flex size-7 items-center justify-center rounded-sm text-muted-foreground transition-colors hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring/50 focus-visible:outline-none',
                            on && 'bg-muted text-foreground',
                        )}
                    >
                        <Icon className="size-4" />
                    </button>
                );
            })}
        </div>
    );
}

function ColumnsMenu<T>({
    columns,
    hidden,
    onToggle,
    onReset,
}: {
    columns: Column<T>[];
    hidden: string[];
    onToggle: (id: string, visible: boolean) => void;
    onReset: () => void;
}) {
    const hideable = columns.filter((column) => column.hideable !== false);

    if (hideable.length === 0) {
        return null;
    }

    return (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                <Button variant="outline" size="sm" className="h-9">
                    <Columns3 />{' '}
                    <span className="hidden sm:inline">Columns</span>
                    {hidden.length > 0 && (
                        <span className="rounded-full bg-muted px-1.5 text-[10px] tabular-nums">
                            {hideable.length - hidden.length}/{hideable.length}
                        </span>
                    )}
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" className="w-52">
                <DropdownMenuLabel className="text-xs">
                    Show columns
                </DropdownMenuLabel>
                {hideable.map((column) => (
                    <DropdownMenuCheckboxItem
                        key={column.id}
                        checked={!hidden.includes(column.id)}
                        // The last visible column stays: an empty table helps nobody.
                        disabled={
                            !hidden.includes(column.id) &&
                            hideable.length - hidden.length === 1
                        }
                        onCheckedChange={(on) => onToggle(column.id, on)}
                        onSelect={(e) => e.preventDefault()}
                    >
                        {column.header}
                    </DropdownMenuCheckboxItem>
                ))}
                <DropdownMenuSeparator />
                <DropdownMenuItem onSelect={onReset}>
                    Reset to default
                </DropdownMenuItem>
            </DropdownMenuContent>
        </DropdownMenu>
    );
}

function ExportMenu({
    config,
    params,
    describe,
}: {
    config: ExportConfig;
    params: () => URLSearchParams;
    describe: () => string[];
}) {
    const [working, setWorking] = useState(false);
    const csv = config.csv ?? true;
    const pdf = config.pdf ?? true;

    async function toPdf() {
        setWorking(true);

        try {
            await downloadPdf(config.url, params(), describe());
        } finally {
            setWorking(false);
        }
    }

    return (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                <Button
                    variant="outline"
                    size="sm"
                    className="h-9"
                    disabled={working}
                >
                    {working ? <Spinner /> : <Download />}
                    <span className="hidden sm:inline">Export</span>
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" className="w-60">
                <DropdownMenuLabel className="text-xs font-normal text-muted-foreground">
                    Exports what the filters show, in this order.
                </DropdownMenuLabel>
                {csv && (
                    <DropdownMenuItem
                        onSelect={() => downloadCsv(config.url, params())}
                    >
                        <FileSpreadsheet /> CSV — every matching row
                    </DropdownMenuItem>
                )}
                {pdf && (
                    <DropdownMenuItem onSelect={() => void toPdf()}>
                        <FileText /> PDF — ready to print
                    </DropdownMenuItem>
                )}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}

function RowCheckbox({
    checked,
    onChange,
}: {
    checked: boolean;
    onChange: (on: boolean) => void;
}) {
    return (
        <Checkbox
            checked={checked}
            onCheckedChange={(v) => onChange(v === true)}
            aria-label="Select row"
        />
    );
}

/** Runs `open` unless the click was on a control or inside a portal. */
function openRow(e: MouseEvent, open: () => void) {
    const target = e.target as HTMLElement;

    if (
        !e.currentTarget.contains(target) ||
        target.closest(
            'button, a, input, label, select, textarea, [role="menuitem"], [role="checkbox"]',
        )
    ) {
        return;
    }

    open();
}

function RowControls<T>({
    row,
    rowDelete,
    rowActions,
    hasDetail,
    isOpen,
    onToggle,
}: {
    row: T;
    rowDelete?: RowDelete<T>;
    rowActions?: (row: T) => ReactNode;
    hasDetail: boolean;
    isOpen: boolean;
    onToggle: () => void;
}) {
    return (
        <div className="flex items-center justify-end gap-1">
            {rowActions?.(row)}
            {rowDelete && (rowDelete.can?.(row) ?? true) && (
                <DeleteButton row={row} config={rowDelete} />
            )}
            {hasDetail && (
                <Button
                    variant="ghost"
                    size="icon"
                    className="size-8"
                    onClick={onToggle}
                    aria-expanded={isOpen}
                    aria-label={isOpen ? 'Hide details' : 'Show details'}
                >
                    <ChevronDown
                        className={cn(
                            'size-4 transition-transform',
                            isOpen && 'rotate-180',
                        )}
                    />
                </Button>
            )}
        </div>
    );
}

function DeleteButton<T>({ row, config }: { row: T; config: RowDelete<T> }) {
    return (
        <ConfirmAction
            trigger={
                <Button
                    variant="ghost"
                    size="icon"
                    className="size-8 text-muted-foreground hover:text-destructive"
                    aria-label="Delete"
                >
                    <Trash2 className="size-4" />
                </Button>
            }
            title={config.title(row)}
            description={
                typeof config.description === 'function'
                    ? config.description(row)
                    : config.description
            }
            confirmLabel={config.confirmLabel ?? 'Delete'}
            destructive
            method="delete"
            url={config.url(row)}
        />
    );
}

function Card<T>({
    row,
    columns,
    selectable,
    selected,
    onSelect,
    rowDelete,
    rowActions,
    detail,
    className,
    onClick,
}: {
    row: T;
    columns: Column<T>[];
    selectable: boolean;
    selected: boolean;
    onSelect: (on: boolean) => void;
    rowDelete?: RowDelete<T>;
    rowActions?: (row: T) => ReactNode;
    detail: ReactNode | null;
    className?: string;
    onClick?: (e: MouseEvent) => void;
}) {
    const [open, setOpen] = useState(false);
    const place = (column: Column<T>) => column.card ?? 'field';

    // Without a column marked `title`, the first visible one takes the role.
    const title =
        columns.find((c) => place(c) === 'title') ??
        columns.find((c) => place(c) === 'field');
    const subtitles = columns.filter((c) => place(c) === 'subtitle');
    const badges = columns.filter((c) => place(c) === 'badge');
    const fields = columns.filter((c) => place(c) === 'field' && c !== title);

    return (
        <li
            onClick={onClick}
            className={cn(
                'flex min-w-0 gap-3 rounded-lg border bg-card p-4 shadow-xs',
                onClick && 'cursor-pointer active:bg-muted/40',
                selected &&
                    'border-brand-blue ring-brand-blue/30 ring-1 dark:border-primary dark:ring-primary/30',
                className,
            )}
        >
            {selectable && (
                <div className="pt-0.5">
                    <RowCheckbox checked={selected} onChange={onSelect} />
                </div>
            )}
            <div className="min-w-0 flex-1 space-y-3">
                <div className="flex items-start gap-2">
                    <div className="min-w-0 flex-1">
                        <div className="flex flex-wrap items-center gap-1.5 font-medium break-words [&_*]:whitespace-normal!">
                            {title?.cell(row)}
                            {badges.map((column) => (
                                <Fragment key={column.id}>
                                    {column.cell(row)}
                                </Fragment>
                            ))}
                        </div>
                        {subtitles.map((column) => (
                            <div
                                key={column.id}
                                className="mt-0.5 text-sm break-words text-muted-foreground"
                            >
                                {column.cell(row)}
                            </div>
                        ))}
                    </div>
                    <RowControls
                        row={row}
                        rowDelete={rowDelete}
                        rowActions={rowActions}
                        hasDetail={detail !== null}
                        isOpen={open}
                        onToggle={() => setOpen(!open)}
                    />
                </div>
                {fields.length > 0 && (
                    <dl className="space-y-1.5 border-t pt-3 text-sm">
                        {fields.map((column) => (
                            <div
                                key={column.id}
                                className="flex items-baseline justify-between gap-4"
                            >
                                <dt className="shrink-0 text-muted-foreground">
                                    {column.header}
                                </dt>
                                {/* Wrap values on cards. */}
                                <dd className="min-w-0 text-right break-words [&_*]:whitespace-normal!">
                                    {column.cell(row)}
                                </dd>
                            </div>
                        ))}
                    </dl>
                )}
                {open && detail !== null && (
                    <div className="rounded-lg bg-muted/40 p-3">{detail}</div>
                )}
            </div>
        </li>
    );
}

function Footer<T>({
    data,
    query,
    onPerPage,
    track,
    pending,
}: {
    data: Paginated<T>;
    query: TableQuery;
    onPerPage: (perPage: number) => void;
    track: VisitTracking;
    pending: boolean;
}) {
    if (data.total === 0) {
        return null;
    }

    // Laravel's links: [prev, 1, 2, …, next]. The ends become arrows.
    const pages = data.links.slice(1, -1);

    return (
        <nav
            className={cn(
                'flex flex-col gap-3 border-t px-4 py-3 sm:flex-row sm:items-center sm:justify-between',
                pending && 'pointer-events-none',
            )}
            aria-label="Pagination"
        >
            <div className="flex items-center gap-3 text-xs text-muted-foreground">
                <span className="tabular-nums">
                    {data.from?.toLocaleString()}–{data.to?.toLocaleString()} of{' '}
                    {data.total.toLocaleString()}
                </span>
                <label className="flex items-center gap-1.5">
                    <span className="hidden sm:inline">Rows</span>
                    <NativeSelect
                        value={query.per_page}
                        onChange={(e) => onPerPage(Number(e.target.value))}
                        className="h-8 w-[4.5rem] px-2 text-xs"
                        aria-label="Rows per page"
                    >
                        {PER_PAGE.map((size) => (
                            <option key={size} value={size}>
                                {size}
                            </option>
                        ))}
                    </NativeSelect>
                </label>
            </div>

            {data.last_page > 1 && (
                <div className="flex items-center gap-1">
                    <PageLink
                        href={data.prev_page_url}
                        label="Previous page"
                        track={track}
                    >
                        <ChevronLeft className="size-4" />
                    </PageLink>
                    <span className="px-2 text-xs text-muted-foreground tabular-nums sm:hidden">
                        Page {data.current_page} of {data.last_page}
                    </span>
                    <div className="hidden gap-1 sm:flex">
                        {pages.map((link, index) =>
                            link.url ? (
                                <PageLink
                                    key={index}
                                    href={link.url}
                                    active={link.active}
                                    track={track}
                                >
                                    {link.label}
                                </PageLink>
                            ) : (
                                <span
                                    key={index}
                                    className="flex h-8 min-w-8 items-center justify-center px-1 text-xs text-muted-foreground"
                                >
                                    {link.label}
                                </span>
                            ),
                        )}
                    </div>
                    <PageLink
                        href={data.next_page_url}
                        label="Next page"
                        track={track}
                    >
                        <ChevronRight className="size-4" />
                    </PageLink>
                </div>
            )}
        </nav>
    );
}

function PageLink({
    href,
    active = false,
    label,
    track,
    children,
}: {
    href: string | null;
    active?: boolean;
    label?: string;
    track: VisitTracking;
    children: ReactNode;
}) {
    const classes = cn(
        'flex h-8 min-w-8 items-center justify-center rounded-md border px-2 text-xs tabular-nums transition-colors',
        active
            ? 'border-brand-blue bg-brand-blue text-white dark:border-primary dark:bg-primary dark:text-primary-foreground'
            : 'hover:bg-accent',
    );

    if (!href) {
        return (
            <span
                className={cn(classes, 'pointer-events-none opacity-40')}
                aria-hidden
            >
                {children}
            </span>
        );
    }

    return (
        <Link
            href={href}
            preserveScroll
            preserveState
            {...track}
            className={classes}
            aria-label={label}
            aria-current={active ? 'page' : undefined}
        >
            {children}
        </Link>
    );
}
