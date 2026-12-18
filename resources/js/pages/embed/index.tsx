import { Head, Link, useForm } from '@inertiajs/react';
import { Code2, Copy, Plus } from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import { Drawer } from '@/components/agent/drawer';
import { PickChips } from '@/components/agent/pick-chips';
import { DataTable } from '@/components/data-table';
import type { Column, TableQuery } from '@/components/data-table';
import InputError from '@/components/input-error';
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
import type { Paginated, Pick } from '@/types';

type Row = {
    id: number;
    key: string;
    title: string;
    origins: string[];
    picks: string[];
    tasks: string[];
    enabled: boolean;
    snippet: string;
};

function EmbedDrawer({
    row,
    picks,
    onClose,
}: {
    row: Row | null;
    picks: Pick[];
    onClose: () => void;
}) {
    const form = useForm({
        title: row?.title ?? 'Assistant',
        origins: (row?.origins ?? []).join('\n'),
        picks: row?.picks ?? [],
        tasks: (row?.tasks ?? []).join('\n'),
        enabled: row?.enabled ?? true,
    });
    const errors = form.errors as Record<string, string>;

    function save() {
        form.transform((d) => ({
            ...d,
            origins: d.origins.split(/\s+/).filter(Boolean),
            tasks: d.tasks
                .split('\n')
                .map((t) => t.trim())
                .filter(Boolean),
        }));
        const options = { preserveScroll: true, onSuccess: onClose };

        if (row) {
            form.put(`/embeds/${row.id}`, options);
        } else {
            form.post('/embeds', options);
        }
    }

    const originError = Object.entries(errors).find(([k]) =>
        k.startsWith('origins'),
    )?.[1];

    return (
        <Drawer
            open
            onClose={onClose}
            dirty={form.isDirty}
            title={row ? `Edit ${row.title}` : 'New embed'}
            description="A chat bubble for your website. It runs on your workspace key with the same rules and audit log."
            footer={
                <>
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
                    <Label htmlFor="e-title">Title</Label>
                    <Input
                        id="e-title"
                        value={form.data.title}
                        onChange={(e) => form.setData('title', e.target.value)}
                    />
                    <InputError message={errors.title} />
                </div>
                <div className="grid gap-1.5">
                    <Label htmlFor="e-origins">
                        Websites allowed to show it (one per line)
                    </Label>
                    <Textarea
                        id="e-origins"
                        rows={3}
                        className="font-mono text-xs"
                        placeholder="https://www.example.com"
                        value={form.data.origins}
                        onChange={(e) =>
                            form.setData('origins', e.target.value)
                        }
                    />
                    <InputError message={originError} />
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
                <div className="grid gap-1.5">
                    <Label htmlFor="e-tasks">
                        Suggested questions (one per line, up to 6)
                    </Label>
                    <Textarea
                        id="e-tasks"
                        rows={3}
                        value={form.data.tasks}
                        onChange={(e) => form.setData('tasks', e.target.value)}
                    />
                    <InputError message={errors.tasks} />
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
                    Visitors can approve or skip actions that ask first. Give it
                    only the tools a stranger should use.
                </p>
            </div>
        </Drawer>
    );
}

export default function EmbedIndex({
    embeds,
    query,
    picks,
    hasKey,
}: {
    embeds: Paginated<Row>;
    query: TableQuery;
    picks: Pick[];
    hasKey: boolean;
}) {
    const [editing, setEditing] = useState<Row | 'new' | null>(null);
    const columns: Column<Row>[] = [
        {
            id: 'title',
            header: 'Embed',
            sortable: true,
            card: 'title',
            cell: (r) => r.title,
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
            id: 'origins',
            header: 'Websites',
            card: 'subtitle',
            cell: (r) => (
                <span className="font-mono text-xs break-all">
                    {r.origins.join(', ')}
                </span>
            ),
        },
        {
            id: 'snippet',
            header: 'Code',
            hideable: false,
            cell: (r) => (
                <Button
                    variant="outline"
                    size="sm"
                    onClick={() =>
                        void navigator.clipboard
                            .writeText(r.snippet)
                            .then(() =>
                                toast.success(
                                    'Code copied. Paste it before </body>.',
                                ),
                            )
                    }
                >
                    <Copy className="size-3.5" /> Copy code
                </Button>
            ),
        },
    ];

    return (
        <>
            <Head title="Embed" />
            <PageShell>
                <PageHeader
                    title="Embed"
                    description="Put the agent on your own website as a chat bubble."
                    actions={
                        <Button onClick={() => setEditing('new')}>
                            <Plus className="size-4" /> New embed
                        </Button>
                    }
                />
                {!hasKey && (
                    <p className="rounded-xl border border-dashed p-4 text-sm text-muted-foreground">
                        Embeds run on your workspace key.{' '}
                        <Link href="/settings/agent" className="underline">
                            Save your Claude key
                        </Link>{' '}
                        first.
                    </p>
                )}
                <DataTable
                    id="embeds"
                    url="/embeds"
                    data={embeds}
                    query={query}
                    columns={columns}
                    rowId={(r) => r.id}
                    onRowClick={(r) => setEditing(r)}
                    rowDelete={{
                        url: (r) => `/embeds/${r.id}`,
                        title: (r) => `Remove ${r.title}?`,
                        description:
                            'The bubble disappears from every website using this code.',
                        confirmLabel: 'Remove',
                    }}
                    empty={{ icon: Code2, title: 'No embeds yet' }}
                />
            </PageShell>
            {editing && (
                <EmbedDrawer
                    key={editing === 'new' ? 'new' : editing.id}
                    row={editing === 'new' ? null : editing}
                    picks={picks}
                    onClose={() => setEditing(null)}
                />
            )}
        </>
    );
}
