import { Head, Link, router } from '@inertiajs/react';
import { Hand, MessageCircle, Settings2 } from 'lucide-react';
import { useCallback, useEffect, useState } from 'react';
import { Drawer } from '@/components/agent/drawer';
import { DataTable } from '@/components/data-table';
import type { Column, TableQuery } from '@/components/data-table';
import { ConfirmAction } from '@/components/portal/confirm-action';
import {
    PageHeader,
    PageShell,
    Pill,
    Textarea,
} from '@/components/portal/page';
import type { BadgeTone } from '@/components/portal/page';
import { Button } from '@/components/ui/button';
import { Skeleton } from '@/components/ui/skeleton';
import { Spinner } from '@/components/ui/spinner';
import { getJson, timeAgo } from '@/lib/agent';
import { cn } from '@/lib/utils';
import type { Paginated } from '@/types';

type Row = {
    id: number;
    name: string;
    phone: string | null;
    channel: string;
    rating: 'hot' | 'warm' | 'cold' | null;
    status: string;
    drafts: number;
    last: string | null;
    updated_at: string | null;
};

type Detail = {
    lead: {
        id: number;
        name: string;
        phone: string | null;
        channel: string;
        rating: string | null;
        status: string;
        summary: string | null;
        crm: boolean;
        sheet: boolean;
        opted_out: boolean;
        window_closes: string | null;
    };
    messages: {
        id: number;
        direction: 'in' | 'out';
        body: string;
        kind: string | null;
        status: string;
        reason: string | null;
        run_id: string | null;
        at: string | null;
    }[];
};

const RATING_TONE: Record<string, BadgeTone> = {
    hot: 'red',
    warm: 'amber',
    cold: 'blue',
};
const STATUS_TONE: Record<string, BadgeTone> = {
    new: 'blue',
    draft: 'amber',
    replied: 'green',
    handed: 'violet',
    closed: 'neutral',
};

function Draft({
    id,
    body,
    onDone,
}: {
    id: number;
    body: string;
    onDone: () => void;
}) {
    const [text, setText] = useState(body);
    const [busy, setBusy] = useState<'send' | 'skip' | null>(null);

    function post(action: 'send' | 'skip') {
        setBusy(action);
        router.post(
            `/lead-messages/${id}/${action}`,
            action === 'send' ? { body: text !== body ? text : null } : {},
            {
                preserveScroll: true,
                onSuccess: onDone,
                onFinish: () => setBusy(null),
            },
        );
    }

    return (
        <div className="space-y-2 rounded-2xl rounded-tr-sm border border-amber-500/40 bg-amber-500/5 p-3">
            <p className="text-[11px] font-medium text-amber-700 dark:text-amber-300">
                Draft: waiting for you
            </p>
            <Textarea
                rows={3}
                value={text}
                onChange={(e) => setText(e.target.value)}
                aria-label="Draft reply"
            />
            <div className="flex justify-end gap-2">
                <Button
                    variant="ghost"
                    size="sm"
                    onClick={() => post('skip')}
                    disabled={busy !== null}
                >
                    {busy === 'skip' && <Spinner />} Skip
                </Button>
                <Button
                    size="sm"
                    onClick={() => post('send')}
                    disabled={busy !== null || text.trim() === ''}
                >
                    {busy === 'send' && <Spinner />}{' '}
                    {text !== body ? 'Send edited' : 'Send'}
                </Button>
            </div>
        </div>
    );
}

function LeadDrawer({ id, onClose }: { id: number; onClose: () => void }) {
    const [data, setData] = useState<Detail | null>(null);
    const load = useCallback(() => {
        void getJson<Detail>(`/leads/${id}`).then(setData);
    }, [id]);

    useEffect(load, [load]);

    const lead = data?.lead;
    const handed = lead?.status === 'handed';

    return (
        <Drawer
            open
            onClose={onClose}
            title={lead?.name ?? 'Lead'}
            description={
                lead ? `${lead.phone ?? ''} · ${lead.channel}` : undefined
            }
            footer={
                lead && (
                    <ConfirmAction
                        trigger={
                            <Button variant={handed ? 'outline' : 'default'}>
                                <Hand className="size-4" />{' '}
                                {handed ? 'Let the agent reply' : 'Take over'}
                            </Button>
                        }
                        title={
                            handed
                                ? 'Let the agent reply again?'
                                : 'Take over this lead?'
                        }
                        description={
                            handed
                                ? 'New messages from this lead will get agent replies again, under your rules.'
                                : 'The agent stops replying to this lead. You reply from your own WhatsApp.'
                        }
                        confirmLabel={handed ? 'Let it reply' : 'Take over'}
                        method="post"
                        url={`/leads/${lead.id}/takeover`}
                        data={{ release: handed }}
                    />
                )
            }
        >
            {!data ? (
                <div className="space-y-3">
                    <Skeleton className="h-16 w-3/4" />
                    <Skeleton className="ml-auto h-16 w-3/4" />
                    <Skeleton className="h-16 w-2/3" />
                </div>
            ) : (
                <div className="space-y-4">
                    <div className="flex flex-wrap gap-1.5">
                        {lead?.rating && (
                            <Pill tone={RATING_TONE[lead.rating]}>
                                {lead.rating}
                            </Pill>
                        )}
                        <Pill
                            tone={STATUS_TONE[lead?.status ?? ''] ?? 'neutral'}
                        >
                            {lead?.status}
                        </Pill>
                        {lead?.crm && <Pill tone="green">In CRM</Pill>}
                        {lead?.sheet && <Pill tone="green">In sheet</Pill>}
                        {lead?.opted_out && <Pill tone="red">Opted out</Pill>}
                    </div>
                    {lead?.summary && (
                        <p className="rounded-lg bg-muted p-3 text-sm">
                            {lead.summary}
                        </p>
                    )}
                    {lead?.window_closes && (
                        <p className="text-xs text-muted-foreground">
                            {new Date(lead.window_closes) > new Date()
                                ? `Free replies until ${new Date(lead.window_closes).toLocaleString()}`
                                : 'The 24-hour window has closed: replies stay as drafts until the customer writes again.'}
                        </p>
                    )}
                    <ol className="space-y-2">
                        {data.messages.map((m) =>
                            m.direction === 'out' && m.status === 'draft' ? (
                                <li key={m.id} className="ml-8">
                                    <Draft
                                        id={m.id}
                                        body={m.body}
                                        onDone={load}
                                    />
                                </li>
                            ) : (
                                <li
                                    key={m.id}
                                    className={cn(
                                        'flex',
                                        m.direction === 'out' && 'justify-end',
                                    )}
                                >
                                    <div
                                        className={cn(
                                            'max-w-[85%] space-y-1 rounded-2xl px-3 py-2 text-sm',
                                            m.direction === 'out'
                                                ? 'rounded-tr-sm bg-primary text-primary-foreground'
                                                : 'rounded-tl-sm border bg-card',
                                        )}
                                    >
                                        <p className="break-words whitespace-pre-wrap">
                                            {m.body}
                                        </p>
                                        <p
                                            className={cn(
                                                'text-[10px]',
                                                m.direction === 'out'
                                                    ? 'text-primary-foreground/70'
                                                    : 'text-muted-foreground',
                                            )}
                                        >
                                            {timeAgo(m.at)}
                                            {m.direction === 'out' &&
                                                ` · ${m.status}`}
                                            {m.reason && ` · ${m.reason}`}
                                            {m.run_id && (
                                                <>
                                                    {' · '}
                                                    <Link
                                                        href={`/runs/${m.run_id}`}
                                                        className="underline"
                                                    >
                                                        run
                                                    </Link>
                                                </>
                                            )}
                                        </p>
                                    </div>
                                </li>
                            ),
                        )}
                    </ol>
                </div>
            )}
        </Drawer>
    );
}

export default function LeadsIndex({
    leads,
    query,
    whatsapp,
    level,
}: {
    leads: Paginated<Row>;
    query: TableQuery;
    whatsapp: boolean;
    level: 'draft' | 'safe' | 'full';
}) {
    const [open, setOpen] = useState<number | null>(null);
    const columns: Column<Row>[] = [
        {
            id: 'name',
            header: 'Lead',
            sortable: true,
            card: 'title',
            cell: (r) => r.name,
        },
        {
            id: 'rating',
            header: 'Rating',
            sortable: true,
            card: 'badge',
            cell: (r) =>
                r.rating ? (
                    <Pill tone={RATING_TONE[r.rating]}>{r.rating}</Pill>
                ) : (
                    '—'
                ),
        },
        {
            id: 'last',
            header: 'Last message',
            card: 'subtitle',
            cell: (r) => (
                <span className="line-clamp-1 text-muted-foreground">
                    {r.last}
                </span>
            ),
        },
        {
            id: 'status',
            header: 'Status',
            sortable: true,
            cell: (r) => (
                <Pill tone={STATUS_TONE[r.status] ?? 'neutral'}>
                    {r.status}
                </Pill>
            ),
        },
        {
            id: 'drafts',
            header: 'Drafts',
            align: 'right',
            cell: (r) =>
                r.drafts > 0 ? <Pill tone="amber">{r.drafts}</Pill> : '',
        },
        { id: 'last_at', header: 'When', cell: (r) => timeAgo(r.updated_at) },
    ];

    return (
        <>
            <Head title="Leads" />
            <PageShell>
                <PageHeader
                    title="Leads"
                    description={`Auto-reply: ${level === 'draft' ? 'drafts only, you send' : level === 'safe' ? 'safe replies go out, the rest wait for you' : 'replies go out under your rules'}.`}
                    actions={
                        <Button asChild variant="outline">
                            <Link href="/leads/rules">
                                <Settings2 className="size-4" /> Rules
                            </Link>
                        </Button>
                    }
                />
                {!whatsapp && (
                    <p className="rounded-xl border border-dashed p-4 text-sm text-muted-foreground">
                        Connect{' '}
                        <Link href="/connectors" className="underline">
                            WhatsApp
                        </Link>{' '}
                        to start receiving leads. GoHighLevel form leads can
                        come in through its webhook too.
                    </p>
                )}
                <DataTable
                    id="leads"
                    url="/leads"
                    data={leads}
                    query={query}
                    columns={columns}
                    rowId={(r) => r.id}
                    onRowClick={(r) => setOpen(r.id)}
                    searchPlaceholder="Search name or phone"
                    filters={[
                        {
                            key: 'status',
                            label: 'Status',
                            allLabel: 'Any status',
                            options: [
                                'new',
                                'draft',
                                'replied',
                                'handed',
                                'closed',
                            ].map((s) => ({ value: s, label: s })),
                        },
                        {
                            key: 'rating',
                            label: 'Rating',
                            allLabel: 'Any rating',
                            options: ['hot', 'warm', 'cold'].map((s) => ({
                                value: s,
                                label: s,
                            })),
                        },
                    ]}
                    empty={{
                        icon: MessageCircle,
                        title: 'No leads yet',
                        description:
                            'Leads appear here when customers message you.',
                    }}
                />
            </PageShell>
            {open !== null && (
                <LeadDrawer
                    key={open}
                    id={open}
                    onClose={() => setOpen(null)}
                />
            )}
        </>
    );
}
