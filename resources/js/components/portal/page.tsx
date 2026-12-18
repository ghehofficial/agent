import { Link } from '@inertiajs/react';
import type { LucideIcon } from 'lucide-react';
import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';
import type { PaginationLink } from '@/types';

/** The page frame every portal screen shares. */
export function PageShell({
    children,
    className,
}: {
    children: ReactNode;
    className?: string;
}) {
    return (
        <div
            className={cn(
                'mx-auto flex w-full max-w-screen-2xl min-w-0 flex-1 flex-col gap-6 p-4 md:p-6',
                className,
            )}
        >
            {children}
        </div>
    );
}

export function PageHeader({
    title,
    description,
    actions,
}: {
    title: string;
    description?: ReactNode;
    actions?: ReactNode;
}) {
    return (
        <div className="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
            <div className="min-w-0 space-y-1">
                <h1 className="text-xl font-semibold tracking-tight">
                    {title}
                </h1>
                {description && (
                    <p className="text-sm text-pretty text-muted-foreground">
                        {description}
                    </p>
                )}
            </div>
            {actions && (
                <div className="flex shrink-0 flex-wrap gap-2">{actions}</div>
            )}
        </div>
    );
}

export function StatCard({
    label,
    value,
    hint,
    icon: Icon,
    tone = 'default',
    href,
}: {
    label: string;
    value: ReactNode;
    hint?: string;
    icon?: LucideIcon;
    tone?: 'default' | 'warning' | 'danger';
    href?: string;
}) {
    const body = (
        <div
            className={cn(
                'flex h-full min-w-0 flex-col gap-2 rounded-xl border bg-card p-4 transition-colors',
                href && 'hover:border-brand-blue/40',
            )}
        >
            <div className="flex items-center justify-between gap-2">
                <span className="truncate text-xs font-medium text-muted-foreground">
                    {label}
                </span>
                {Icon && (
                    <Icon
                        className={cn(
                            'size-4 shrink-0 text-muted-foreground',
                            tone === 'warning' &&
                                'text-amber-600 dark:text-amber-400',
                            tone === 'danger' && 'text-destructive',
                        )}
                        aria-hidden
                    />
                )}
            </div>
            <span
                className={cn(
                    'text-2xl font-semibold tracking-tight tabular-nums',
                    tone === 'danger' && 'text-destructive',
                )}
            >
                {value}
            </span>
            {hint && (
                <span className="text-xs text-pretty break-words text-muted-foreground">
                    {hint}
                </span>
            )}
        </div>
    );

    return href ? (
        <Link href={href} className="block min-w-0">
            {body}
        </Link>
    ) : (
        body
    );
}

export function Panel({
    title,
    description,
    actions,
    children,
    className,
}: {
    title?: string;
    description?: ReactNode;
    actions?: ReactNode;
    children: ReactNode;
    className?: string;
}) {
    return (
        <section
            className={cn(
                'min-w-0 overflow-hidden rounded-xl border bg-card',
                className,
            )}
        >
            {(title || actions) && (
                <header className="flex flex-wrap items-center justify-between gap-3 border-b px-4 py-3">
                    {/* Actions drop below the title on narrow screens. */}
                    <div className="min-w-0 flex-1 basis-56 space-y-0.5">
                        {title && (
                            <h2 className="text-sm font-semibold">{title}</h2>
                        )}
                        {description && (
                            <p className="text-xs text-muted-foreground">
                                {description}
                            </p>
                        )}
                    </div>
                    {actions && <div className="shrink-0">{actions}</div>}
                </header>
            )}
            {children}
        </section>
    );
}

export function EmptyState({
    icon: Icon,
    title,
    description,
}: {
    icon?: LucideIcon;
    title: string;
    description?: string;
}) {
    return (
        <div className="flex flex-col items-center gap-2 px-4 py-12 text-center">
            {Icon && (
                <Icon className="size-8 text-muted-foreground/60" aria-hidden />
            )}
            <p className="text-sm font-medium">{title}</p>
            {description && (
                <p className="max-w-sm text-sm text-muted-foreground">
                    {description}
                </p>
            )}
        </div>
    );
}

/** Laravel's pagination links, rendered compactly. */
export function Pagination({
    links,
    from,
    to,
    total,
}: {
    links: PaginationLink[];
    from: number | null;
    to: number | null;
    total: number;
}) {
    if (links.length <= 3) {
        return total > 0 ? (
            <p className="px-4 py-3 text-xs text-muted-foreground">
                {total === 1 ? '1 result' : `${total} results`}
            </p>
        ) : null;
    }

    return (
        <nav
            className="flex flex-wrap items-center justify-between gap-3 border-t px-4 py-3"
            aria-label="Pagination"
        >
            <p className="text-xs text-muted-foreground tabular-nums">
                {from}–{to} of {total}
            </p>
            <div className="flex flex-wrap gap-1">
                {links.map((link, index) => {
                    const label = link.label
                        .replace('&laquo; Previous', '‹')
                        .replace('Next &raquo;', '›');

                    return link.url ? (
                        <Link
                            key={index}
                            href={link.url}
                            preserveScroll
                            className={cn(
                                'flex h-8 min-w-8 items-center justify-center rounded-md border px-2 text-xs tabular-nums transition-colors hover:bg-accent',
                                link.active &&
                                    'border-brand-blue bg-brand-blue text-white hover:bg-brand-blue',
                            )}
                            aria-current={link.active ? 'page' : undefined}
                        >
                            {label}
                        </Link>
                    ) : (
                        <span
                            key={index}
                            className="flex h-8 min-w-8 items-center justify-center px-2 text-xs text-muted-foreground"
                        >
                            {label}
                        </span>
                    );
                })}
            </div>
        </nav>
    );
}

const BADGE_TONES = {
    neutral: 'bg-muted text-muted-foreground border-border',
    blue: 'bg-brand-blue/10 text-brand-blue border-brand-blue/25 dark:text-sky-300 dark:bg-sky-400/10 dark:border-sky-400/25',
    green: 'bg-emerald-500/10 text-emerald-700 border-emerald-500/25 dark:text-emerald-300',
    amber: 'bg-amber-500/10 text-amber-700 border-amber-500/25 dark:text-amber-300',
    red: 'bg-destructive/10 text-destructive border-destructive/25',
    violet: 'bg-violet-500/10 text-violet-700 border-violet-500/25 dark:text-violet-300',
} as const;

export type BadgeTone = keyof typeof BADGE_TONES;

export function Pill({
    tone = 'neutral',
    children,
    className,
}: {
    tone?: BadgeTone;
    children: ReactNode;
    className?: string;
}) {
    return (
        <span
            className={cn(
                'inline-flex items-center gap-1 rounded-full border px-2 py-0.5 text-[11px] font-medium whitespace-nowrap',
                BADGE_TONES[tone],
                className,
            )}
        >
            {children}
        </span>
    );
}

export function roleTone(slug?: string | null): BadgeTone {
    switch (slug) {
        case 'superadmin':
            return 'violet';
        case 'admin':
            return 'blue';
        case 'staff':
            return 'green';
        case 'client':
            return 'neutral';
        default:
            return 'amber';
    }
}

export function severityTone(severity: string): BadgeTone {
    return severity === 'critical'
        ? 'red'
        : severity === 'warning'
          ? 'amber'
          : 'neutral';
}

export function Textarea({
    className,
    ...props
}: React.ComponentProps<'textarea'>) {
    return (
        <textarea
            className={cn(
                'flex min-h-24 w-full rounded-md border border-input bg-transparent px-3 py-2 text-base shadow-xs transition-[color,box-shadow] outline-none placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 disabled:cursor-not-allowed disabled:opacity-50 aria-invalid:border-destructive md:text-sm',
                className,
            )}
            {...props}
        />
    );
}

/** A native select styled like the inputs; enough for filters and forms. */
export function NativeSelect({
    className,
    ...props
}: React.ComponentProps<'select'>) {
    return (
        <select
            className={cn(
                'h-9 w-full min-w-0 rounded-md border border-input bg-transparent px-3 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 disabled:opacity-50 aria-invalid:border-destructive dark:bg-input/30 [&>option]:bg-popover',
                className,
            )}
            {...props}
        />
    );
}
