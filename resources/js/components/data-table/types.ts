import type { LucideIcon } from 'lucide-react';
import type { ReactNode } from 'react';

export type SortDirection = 'asc' | 'desc';

/**
 * The table's state as the server echoes it back: `TableQuery::toArray()`
 * plus the page's own filters, all flat, exactly as they sit in the URL.
 */
export type TableQuery = {
    search: string;
    sort: string | null;
    direction: SortDirection;
    per_page: number;
    [filter: string]: string | number | null;
};

export type Column<T> = {
    /** Stable key: column visibility, the sort key, and `?hide=` on exports. */
    id: string;
    header: string;
    cell: (row: T) => ReactNode;
    /** Sortable by the server under this column's `id`. */
    sortable?: boolean;
    /** `false` keeps the column out of the Columns menu. Default true. */
    hideable?: boolean;
    /** Hidden until the person turns it on. */
    defaultHidden?: boolean;
    /** Classes on both the header and the cells, e.g. `w-32`. */
    className?: string;
    /** Right-align numbers and amounts. */
    align?: 'left' | 'right';
    /**
     * Where the column sits on a mobile card: the bold `title`, a muted
     * `subtitle` under it, a `badge` beside the title, a labelled `field`
     * (default), or `false` to leave it off the card.
     */
    card?: 'title' | 'subtitle' | 'badge' | 'field' | false;
};

export type FilterOption = {
    value: string;
    label: string;
    count?: number;
    /** Heading the option sits under in the picker. */
    group?: string;
};

export type Filter = {
    /** The query-string key, e.g. `status`. */
    key: string;
    label: string;
    options: FilterOption[];
    /** The option meaning "no filter". Default `''` (the key is dropped). */
    allValue?: string;
    allLabel?: string;
    /** `tabs` shows the options as a segmented row, with counts. */
    variant?: 'select' | 'tabs';
};

export type ImportField = {
    key: string;
    label: string;
    required?: boolean;
    /** Other headers that mean this field, matched case-insensitively. */
    aliases?: string[];
    /** Shown in the template row. */
    example?: string;
};

export type ImportConfig = {
    url: string;
    /** Plural noun for the dialog's copy, e.g. "users". */
    noun: string;
    description?: ReactNode;
    fields: ImportField[];
    /** File name of the downloadable template, without `.csv`. */
    template: string;
    maxRows?: number;
};

export type ImportResult = {
    created: number;
    failed: { row: number; message: string }[];
};

export type ExportConfig = {
    /** The endpoint that answers `?format=csv` and `?format=pdf`. */
    url: string;
    csv?: boolean;
    pdf?: boolean;
};

export type BulkDelete = {
    url: string;
    method?: 'post' | 'delete';
    title: (count: number) => string;
    description: ReactNode;
    confirmLabel?: string;
};

export type RowDelete<T> = {
    url: (row: T) => string;
    title: (row: T) => string;
    description: ReactNode | ((row: T) => ReactNode);
    confirmLabel?: string;
    /** Rows that cannot be deleted get no button. */
    can?: (row: T) => boolean;
};

export type EmptyConfig = {
    icon?: LucideIcon;
    title: string;
    description?: string;
};
