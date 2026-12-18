import { Head, useForm } from '@inertiajs/react';
import { Copy, Plus, Webhook } from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import { Drawer } from '@/components/agent/drawer';
import { PickChips } from '@/components/agent/pick-chips';
import { DataTable } from '@/components/data-table';
import type { Column, TableQuery } from '@/components/data-table';
import InputError from '@/components/input-error';
import { ConfirmAction } from '@/components/portal/confirm-action';
import {
    PageHeader,
    PageShell,
    Pill,
    Textarea,
} from '@/components/portal/page';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { timeAgo } from '@/lib/agent';
import type { Paginated, Pick } from '@/types';

type Row = {
    id: number;
    name: string;
    event: string;
    task: string;
    picks: string[];
    enabled: boolean;
    url: string;
    last_run_at: string | null;
    last_status: string | null;
};

function copy(text: string, what: string) {
    void navigator.clipboard
        .writeText(text)
        .then(() => toast.success(`${what} copied`));
}

function TriggerDrawer({
    row,
    picks,
    onClose,
}: {
    row: Row | null;
    picks: Pick[];
    onClose: () => void;
}) {
    const form = useForm({
        name: row?.name ?? '',
        event: row?.event ?? '',
        task: row?.task ?? '',
        picks: row?.picks ?? [],
        enabled: row?.enabled ?? true,
    });

    function save() {
        const options = { preserveScroll: true, onSuccess: onClose };

        if (row) {
            form.put(`/triggers/${row.id}`, options);
        } else {
            form.post('/triggers', options);
        }
    }

    return (
        <Drawer
            open
            onClose={onClose}
            dirty={form.isDirty}
            title={row ? `Edit ${row.name}` : 'New trigger'}
            description="Runs a task when your system calls the webhook. It uses your workspace key."
            footer={
                <>
                    {row && (
                        <ConfirmAction
                            trigger={
                                <Button variant="ghost" className="mr-auto">
                                    New secret
                                </Button>
                            }
                            title="Make a new signing secret?"
                            description="The old secret stops working at once. Update your system with the new one."
                            confirmLabel="Make new secret"
                            method="post"
                            url={`/triggers/${row.id}/rotate`}
                        />
                    )}
                    <Button variant="ghost" onClick={onClose}>
                        Cancel
                    </Button>
                    <Button onClick={save} disabled={form.processing}>
                        {form.processing && <Spinner />} Save
                    </Button>
                </>
            }
        >
            <div className="grid gap-4">
                <div className="grid gap-1.5">
                    <Label htmlFor="t-name">Name</Label>
                    <Input
                        id="t-name"
                        value={form.data.name}
                        onChange={(e) => form.setData('name', e.target.value)}
                        placeholder="New order follow-up"
                    />
                    <InputError message={form.errors.name} />
                </div>
                <div className="grid gap-1.5">
                    <Label htmlFor="t-event">Event name</Label>
                    <Input
                        id="t-event"
                        className="font-mono"
                        value={form.data.event}
                        onChange={(e) => form.setData('event', e.target.value)}
                        placeholder="order.created or shopify:orders/create"
                    />
                    <InputError message={form.errors.event} />
                </div>
                <div className="grid gap-1.5">
                    <Label htmlFor="t-task">Task</Label>
                    <Textarea
                        id="t-task"
                        rows={5}
                        value={form.data.task}
                        onChange={(e) => form.setData('task', e.target.value)}
                        placeholder="Check the new order. If the address is outside our delivery area, draft a message to the customer."
                    />
                    <InputError message={form.errors.task} />
                </div>
                <div className="grid gap-1.5">
                    <span className="text-sm font-medium">
                        Systems it may use
                    </span>
                    <PickChips
                        picks={picks}
                        value={form.data.picks}
                        onChange={(v) => form.setData('picks', v)}
                    />
                </div>
                <label className="flex items-center gap-2 text-sm">
                    <Checkbox
                        checked={form.data.enabled}
                        onCheckedChange={(v) =>
                            form.setData('enabled', v === true)
                        }
                    />{' '}
                    On
                </label>
                <p className="text-xs text-muted-foreground">
                    Tools that ask first wait in the run until you approve them
                    in Runs.
                </p>
            </div>
        </Drawer>
    );
}

export default function TriggersIndex({
    triggers,
    query,
    picks,
    newSecret,
}: {
    triggers: Paginated<Row>;
    query: TableQuery;
    picks: Pick[];
    newSecret: string | null;
}) {
    const [editing, setEditing] = useState<Row | 'new' | null>(null);
    const columns: Column<Row>[] = [
        {
            id: 'name',
            header: 'Trigger',
            sortable: true,
            card: 'title',
            cell: (r) => r.name,
        },
        {
            id: 'event',
            header: 'Event',
            sortable: true,
            card: 'subtitle',
            cell: (r) => <span className="font-mono text-xs">{r.event}</span>,
        },
        {
            id: 'enabled',
            header: 'State',
            card: 'badge',
            cell: (r) => (
                <Pill tone={r.enabled ? 'green' : 'neutral'}>
                    {r.enabled ? 'On' : 'Off'}
                </Pill>
            ),
        },
        {
            id: 'last',
            header: 'Last run',
            sortable: true,
            cell: (r) =>
                r.last_run_at
                    ? `${timeAgo(r.last_run_at)} · ${r.last_status}`
                    : 'Never',
        },
        {
            id: 'url',
            header: 'Webhook',
            hideable: false,
            cell: (r) => (
                <Button
                    variant="outline"
                    size="sm"
                    onClick={() => copy(r.url, 'Webhook URL')}
                >
                    <Copy className="size-3.5" /> Copy URL
                </Button>
            ),
        },
    ];

    return (
        <>
            <Head title="Triggers" />
            <PageShell>
                <PageHeader
                    title="Triggers"
                    description="Start a task when something happens in your system."
                    actions={
                        <Button onClick={() => setEditing('new')}>
                            <Plus className="size-4" /> New trigger
                        </Button>
                    }
                />
                {newSecret && (
                    <div className="space-y-2 rounded-xl border border-amber-500/40 bg-amber-500/5 p-4">
                        <p className="text-sm font-medium">
                            Signing secret: copy it now, it is shown once
                        </p>
                        <div className="flex items-center gap-2">
                            <code className="min-w-0 flex-1 truncate rounded bg-muted px-2 py-1.5 text-xs">
                                {newSecret}
                            </code>
                            <Button
                                variant="outline"
                                size="sm"
                                onClick={() => copy(newSecret, 'Secret')}
                            >
                                <Copy className="size-3.5" /> Copy
                            </Button>
                        </div>
                        <p className="text-xs text-muted-foreground">
                            Sign each request body with HMAC-SHA256 and send it
                            as{' '}
                            <code>X-Agent-Signature: sha256=&lt;hex&gt;</code>.
                            Add <code>X-Agent-Timestamp</code> to refuse replays
                            older than 5 minutes.
                        </p>
                    </div>
                )}
                <DataTable
                    id="triggers"
                    url="/triggers"
                    data={triggers}
                    query={query}
                    columns={columns}
                    rowId={(r) => r.id}
                    onRowClick={(r) => setEditing(r)}
                    rowDelete={{
                        url: (r) => `/triggers/${r.id}`,
                        title: (r) => `Remove ${r.name}?`,
                        description: 'Calls to its webhook will be refused.',
                        confirmLabel: 'Remove',
                    }}
                    empty={{ icon: Webhook, title: 'No triggers yet' }}
                />
            </PageShell>
            {editing && (
                <TriggerDrawer
                    key={editing === 'new' ? 'new' : editing.id}
                    row={editing === 'new' ? null : editing}
                    picks={picks}
                    onClose={() => setEditing(null)}
                />
            )}
        </>
    );
}
