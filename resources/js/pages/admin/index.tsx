import { Head, useForm } from '@inertiajs/react';
import { Activity, Copy, Plus, Ticket } from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import { Drawer } from '@/components/agent/drawer';
import { DataTable } from '@/components/data-table';
import type { Column, TableQuery } from '@/components/data-table';
import InputError from '@/components/input-error';
import { ConfirmAction } from '@/components/portal/confirm-action';
import {
    PageHeader,
    PageShell,
    Panel,
    Pill,
    StatCard,
} from '@/components/portal/page';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import type { Paginated } from '@/types';

type Code = {
    id: number;
    code: string;
    note: string | null;
    uses_left: number;
    used: number;
    expires_at: string | null;
    usable: boolean;
};

function InviteDrawer({ onClose }: { onClose: () => void }) {
    const form = useForm({ note: '', uses: '1', days: '14' });

    return (
        <Drawer
            open
            onClose={onClose}
            dirty={form.isDirty}
            title="New invite code"
            description="Each use creates one account that can connect its own systems."
            footer={
                <>
                    <Button variant="ghost" onClick={onClose}>
                        Cancel
                    </Button>
                    <Button
                        onClick={() =>
                            form.post('/admin/invites', {
                                preserveScroll: true,
                                onSuccess: onClose,
                            })
                        }
                        disabled={form.processing}
                    >
                        {form.processing && <Spinner />} Make code
                    </Button>
                </>
            }
        >
            <div className="grid gap-4">
                <div className="grid gap-1.5">
                    <Label htmlFor="i-note">Who it is for</Label>
                    <Input
                        id="i-note"
                        value={form.data.note}
                        onChange={(e) => form.setData('note', e.target.value)}
                        placeholder="Recruiter at Acme"
                    />
                    <InputError message={form.errors.note} />
                </div>
                <div className="grid gap-3 sm:grid-cols-2">
                    <div className="grid gap-1.5">
                        <Label htmlFor="i-uses">Uses</Label>
                        <Input
                            id="i-uses"
                            inputMode="numeric"
                            value={form.data.uses}
                            onChange={(e) =>
                                form.setData('uses', e.target.value)
                            }
                        />
                        <InputError message={form.errors.uses} />
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="i-days">Expires after (days)</Label>
                        <Input
                            id="i-days"
                            inputMode="numeric"
                            value={form.data.days}
                            onChange={(e) =>
                                form.setData('days', e.target.value)
                            }
                        />
                        <InputError message={form.errors.days} />
                    </div>
                </div>
            </div>
        </Drawer>
    );
}

export default function AdminIndex({
    codes,
    query,
    flags,
    stats,
}: {
    codes: Paginated<Code>;
    query: TableQuery;
    flags: { enabled: boolean; demo_enabled: boolean };
    stats: {
        users: number;
        runs_today: number;
        demo_today: number;
        tokens_today: number;
        demo_key: boolean;
    };
}) {
    const [inviting, setInviting] = useState(false);
    const columns: Column<Code>[] = [
        {
            id: 'code',
            header: 'Code',
            sortable: true,
            card: 'title',
            cell: (c) => (
                <button
                    type="button"
                    className="inline-flex items-center gap-1 font-mono text-xs"
                    onClick={() =>
                        void navigator.clipboard
                            .writeText(
                                `${window.location.origin}/register?invite=${c.code}`,
                            )
                            .then(() => toast.success('Invite link copied'))
                    }
                >
                    {c.code} <Copy className="size-3" />
                </button>
            ),
        },
        {
            id: 'state',
            header: 'State',
            card: 'badge',
            cell: (c) => (
                <Pill tone={c.usable ? 'green' : 'neutral'}>
                    {c.usable ? 'Open' : 'Used up'}
                </Pill>
            ),
        },
        {
            id: 'note',
            header: 'For',
            card: 'subtitle',
            cell: (c) => c.note ?? '—',
        },
        {
            id: 'uses',
            header: 'Used / left',
            align: 'right',
            cell: (c) => (
                <span className="tabular-nums">
                    {c.used} / {c.uses_left}
                </span>
            ),
        },
        {
            id: 'expires',
            header: 'Expires',
            cell: (c) =>
                c.expires_at
                    ? new Date(c.expires_at).toLocaleDateString()
                    : 'Never',
        },
    ];

    return (
        <>
            <Head title="Admin" />
            <PageShell>
                <PageHeader
                    title="Admin"
                    description="Invite codes, switches and today's usage."
                />
                <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
                    <StatCard label="Accounts" value={stats.users} />
                    <StatCard
                        label="Runs today"
                        value={stats.runs_today}
                        icon={Activity}
                    />
                    <StatCard
                        label="Demo runs today"
                        value={stats.demo_today}
                        hint={stats.demo_key ? undefined : 'No demo key set'}
                        tone={stats.demo_key ? 'default' : 'warning'}
                    />
                    <StatCard
                        label="Tokens today"
                        value={stats.tokens_today.toLocaleString()}
                    />
                </div>
                <Panel
                    title="Switches"
                    description="Turning the agent off shows a maintenance page to everyone but admins and refuses webhooks."
                >
                    <div className="flex flex-wrap gap-2 p-4">
                        <ConfirmAction
                            trigger={
                                <Button
                                    variant={
                                        flags.enabled
                                            ? 'destructive'
                                            : 'default'
                                    }
                                >
                                    {flags.enabled
                                        ? 'Turn agent off'
                                        : 'Turn agent on'}
                                </Button>
                            }
                            title={
                                flags.enabled
                                    ? 'Turn the agent off?'
                                    : 'Turn the agent on?'
                            }
                            description={
                                flags.enabled
                                    ? 'All runs, webhooks and embeds stop until you turn it back on.'
                                    : 'Runs, webhooks and embeds start working again.'
                            }
                            confirmLabel={
                                flags.enabled ? 'Turn off' : 'Turn on'
                            }
                            destructive={flags.enabled}
                            method="put"
                            url="/admin/flags"
                            data={{
                                enabled: !flags.enabled,
                                demo_enabled: flags.demo_enabled,
                            }}
                        />
                        <ConfirmAction
                            trigger={
                                <Button variant="outline">
                                    {flags.demo_enabled
                                        ? 'Turn free demo off'
                                        : 'Turn free demo on'}
                                </Button>
                            }
                            title={
                                flags.demo_enabled
                                    ? 'Turn the free demo off?'
                                    : 'Turn the free demo on?'
                            }
                            description={
                                flags.demo_enabled
                                    ? 'Visitors will need their own Claude key.'
                                    : 'Visitors get free runs on the sample systems, on the demo key.'
                            }
                            confirmLabel="Confirm"
                            method="put"
                            url="/admin/flags"
                            data={{
                                enabled: flags.enabled,
                                demo_enabled: !flags.demo_enabled,
                            }}
                        />
                    </div>
                </Panel>
                <DataTable
                    id="invites"
                    url="/admin"
                    data={codes}
                    query={query}
                    columns={columns}
                    rowId={(c) => c.id}
                    actions={
                        <Button size="sm" onClick={() => setInviting(true)}>
                            <Plus className="size-4" /> New code
                        </Button>
                    }
                    rowDelete={{
                        url: (c) => `/admin/invites/${c.id}`,
                        title: (c) => `Remove ${c.code}?`,
                        description:
                            'Nobody can sign up with it after this. Accounts already made stay.',
                        confirmLabel: 'Remove',
                    }}
                    empty={{ icon: Ticket, title: 'No invite codes' }}
                />
            </PageShell>
            {inviting && <InviteDrawer onClose={() => setInviting(false)} />}
        </>
    );
}
