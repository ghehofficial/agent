import { Head, Link, router, useForm } from '@inertiajs/react';
import { Plug, Plus, ShieldCheck } from 'lucide-react';
import { useState } from 'react';
import { Drawer } from '@/components/agent/drawer';
import { DataTable } from '@/components/data-table';
import type { Column, TableQuery } from '@/components/data-table';
import InputError from '@/components/input-error';
import {
    PageHeader,
    PageShell,
    Panel,
    Pill,
    Textarea,
} from '@/components/portal/page';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { timeAgo } from '@/lib/agent';
import { cn } from '@/lib/utils';
import type { Paginated } from '@/types';

type Row = {
    id: number;
    name: string;
    kind: 'openapi' | 'mcp';
    base_url: string | null;
    tools: number;
    created_at: string | null;
};

const TYPES = [
    {
        value: 'url',
        label: 'API spec link',
        hint: 'OpenAPI 3 or Swagger 2 JSON, over https.',
    },
    {
        value: 'paste',
        label: 'Paste a spec',
        hint: 'Paste the OpenAPI JSON itself.',
    },
    {
        value: 'mcp',
        label: 'MCP server',
        hint: 'A remote MCP server URL (Streamable HTTP).',
    },
] as const;

export default function ConnectIndex({
    systems,
    query,
    samples,
}: {
    systems: Paginated<Row>;
    query: TableQuery;
    samples: { id: number; name: string; tools_count: number }[];
}) {
    const [open, setOpen] = useState(false);
    const form = useForm({
        type: 'url' as 'url' | 'paste' | 'mcp',
        name: '',
        url: '',
        spec: '',
        base_url: '',
        auth_header: 'Authorization',
        auth_value: '',
    });

    function submit() {
        form.post('/connect', {
            onSuccess: () => {
                form.reset();
                setOpen(false);
            },
        });
    }

    const columns: Column<Row>[] = [
        {
            id: 'name',
            header: 'System',
            sortable: true,
            card: 'title',
            cell: (r) => r.name,
        },
        {
            id: 'kind',
            header: 'Type',
            card: 'badge',
            cell: (r) => (
                <Pill tone="blue">{r.kind === 'mcp' ? 'MCP' : 'API'}</Pill>
            ),
        },
        {
            id: 'base_url',
            header: 'Address',
            card: 'subtitle',
            cell: (r) => (
                <span className="font-mono text-xs break-all">
                    {r.base_url ?? '—'}
                </span>
            ),
        },
        {
            id: 'tools',
            header: 'Tools',
            align: 'right',
            cell: (r) => <span className="tabular-nums">{r.tools}</span>,
        },
        {
            id: 'created',
            header: 'Added',
            sortable: true,
            cell: (r) => timeAgo(r.created_at),
        },
    ];

    return (
        <>
            <Head title="Your systems" />
            <PageShell>
                <PageHeader
                    title="Your systems"
                    description="Connect your own API or MCP server. Each endpoint becomes a tool you can allow, ask about, or block."
                    actions={
                        <>
                            <Button asChild variant="outline">
                                <Link href="/connectors">
                                    Ready-made connectors
                                </Link>
                            </Button>
                            <Button onClick={() => setOpen(true)}>
                                <Plus className="size-4" /> Connect a system
                            </Button>
                        </>
                    }
                />
                <DataTable
                    id="systems"
                    url="/connect"
                    data={systems}
                    query={query}
                    columns={columns}
                    rowId={(r) => r.id}
                    onRowClick={(r) => router.visit(`/connect/${r.id}`)}
                    rowDelete={{
                        url: (r) => `/connect/${r.id}`,
                        title: (r) => `Remove ${r.name}?`,
                        description:
                            'The agent will no longer be able to use its tools. Past runs stay in the audit log.',
                        confirmLabel: 'Remove',
                    }}
                    empty={{
                        icon: Plug,
                        title: 'No systems yet',
                        description:
                            'Connect an API spec or MCP server to let the agent work in your system.',
                    }}
                />
                <Panel
                    title="Sample systems"
                    description="Built-in businesses anyone can try. Their data resets every night."
                >
                    <ul className="divide-y">
                        {samples.map((s) => (
                            <li
                                key={s.id}
                                className="flex items-center justify-between px-4 py-2.5 text-sm"
                            >
                                <span>{s.name}</span>
                                <span className="text-xs text-muted-foreground tabular-nums">
                                    {s.tools_count} tools
                                </span>
                            </li>
                        ))}
                    </ul>
                </Panel>
            </PageShell>

            <Drawer
                open={open}
                onClose={() => {
                    setOpen(false);
                    form.reset();
                    form.clearErrors();
                }}
                dirty={form.isDirty}
                title="Connect a system"
                description="You will review every tool and its rule before the agent uses it."
                footer={
                    <>
                        <Button variant="ghost" onClick={() => setOpen(false)}>
                            Cancel
                        </Button>
                        <Button onClick={submit} disabled={form.processing}>
                            {form.processing && <Spinner />} Find tools
                        </Button>
                    </>
                }
            >
                <div className="grid gap-4">
                    <div
                        className="grid grid-cols-3 gap-1 rounded-lg bg-muted p-1"
                        role="radiogroup"
                        aria-label="Type"
                    >
                        {TYPES.map((t) => (
                            <button
                                key={t.value}
                                type="button"
                                role="radio"
                                aria-checked={form.data.type === t.value}
                                onClick={() => form.setData('type', t.value)}
                                className={cn(
                                    'rounded-md px-2 py-1.5 text-xs',
                                    form.data.type === t.value &&
                                        'bg-background font-medium shadow-sm',
                                )}
                            >
                                {t.label}
                            </button>
                        ))}
                    </div>
                    <p className="text-xs text-muted-foreground">
                        {TYPES.find((t) => t.value === form.data.type)?.hint}
                    </p>
                    <div className="grid gap-1.5">
                        <Label htmlFor="sys-name">Name</Label>
                        <Input
                            id="sys-name"
                            value={form.data.name}
                            onChange={(e) =>
                                form.setData('name', e.target.value)
                            }
                            placeholder="Our booking system"
                        />
                        <InputError message={form.errors.name} />
                    </div>
                    {form.data.type === 'paste' ? (
                        <div className="grid gap-1.5">
                            <Label htmlFor="sys-spec">OpenAPI JSON</Label>
                            <Textarea
                                id="sys-spec"
                                rows={8}
                                className="font-mono text-xs"
                                value={form.data.spec}
                                onChange={(e) =>
                                    form.setData('spec', e.target.value)
                                }
                            />
                            <InputError
                                message={form.errors.spec ?? form.errors.url}
                            />
                        </div>
                    ) : (
                        <div className="grid gap-1.5">
                            <Label htmlFor="sys-url">
                                {form.data.type === 'mcp'
                                    ? 'MCP server URL'
                                    : 'Spec URL'}
                            </Label>
                            <Input
                                id="sys-url"
                                inputMode="url"
                                value={form.data.url}
                                onChange={(e) =>
                                    form.setData('url', e.target.value)
                                }
                                placeholder="https://api.example.com/openapi.json"
                            />
                            <InputError message={form.errors.url} />
                        </div>
                    )}
                    {form.data.type !== 'mcp' && (
                        <div className="grid gap-1.5">
                            <Label htmlFor="sys-base">
                                API address (optional)
                            </Label>
                            <Input
                                id="sys-base"
                                inputMode="url"
                                value={form.data.base_url}
                                onChange={(e) =>
                                    form.setData('base_url', e.target.value)
                                }
                                placeholder="Taken from the spec if empty"
                            />
                            <InputError message={form.errors.base_url} />
                        </div>
                    )}
                    <div className="grid gap-3 sm:grid-cols-[10rem_1fr]">
                        <div className="grid gap-1.5">
                            <Label htmlFor="sys-h">Auth header</Label>
                            <Input
                                id="sys-h"
                                value={form.data.auth_header}
                                onChange={(e) =>
                                    form.setData('auth_header', e.target.value)
                                }
                            />
                            <InputError message={form.errors.auth_header} />
                        </div>
                        <div className="grid gap-1.5">
                            <Label htmlFor="sys-v">Value</Label>
                            <Input
                                id="sys-v"
                                type="password"
                                autoComplete="off"
                                value={form.data.auth_value}
                                onChange={(e) =>
                                    form.setData('auth_value', e.target.value)
                                }
                                placeholder="Bearer ..."
                            />
                            <InputError message={form.errors.auth_value} />
                        </div>
                    </div>
                    <p className="flex items-start gap-1.5 text-xs text-muted-foreground">
                        <ShieldCheck className="mt-0.5 size-3.5 shrink-0" />
                        Stored encrypted. Calls go only over https to public
                        addresses, and reads are allowed while writes ask first
                        and deletes are blocked until you change them.
                    </p>
                </div>
            </Drawer>
        </>
    );
}
