import { Head, Link, router } from '@inertiajs/react';
import { ArrowLeft, Wrench } from 'lucide-react';
import { useState } from 'react';
import { DataTable } from '@/components/data-table';
import type { Column, TableQuery } from '@/components/data-table';
import {
    NativeSelect,
    PageHeader,
    PageShell,
    Pill,
} from '@/components/portal/page';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { useBeforeUnload } from '@/hooks/use-close-guard';
import { useConfirm } from '@/hooks/use-confirm';
import type { Paginated } from '@/types';

type Rule = 'allow' | 'ask' | 'block';

type ToolRow = {
    id: number;
    name: string;
    description: string | null;
    method: string | null;
    path: string | null;
    rule: Rule;
    schema: unknown;
};

const RULE_TONE = { allow: 'green', ask: 'amber', block: 'red' } as const;
const RULE_LABEL = {
    allow: 'Allow',
    ask: 'Ask first',
    block: 'Block',
} as const;

export default function ConnectSystem({
    system,
    tools,
    query,
}: {
    system: {
        id: number;
        name: string;
        kind: string;
        base_url: string | null;
        auth_header: string | null;
        has_auth: boolean;
        counts: Partial<Record<Rule, number>>;
    };
    tools: Paginated<ToolRow>;
    query: TableQuery;
}) {
    const [changes, setChanges] = useState<Record<number, Rule>>({});
    const [saving, setSaving] = useState(false);
    const { confirm, confirmDialog } = useConfirm();
    const changed = Object.keys(changes).length;
    useBeforeUnload(changed > 0);

    async function save() {
        const list = tools.data.filter((t) => changes[t.id]);
        const ok = await confirm({
            title: `Save ${changed} rule ${changed === 1 ? 'change' : 'changes'}?`,
            description: (
                <span className="block space-y-1">
                    {list.map((t) => (
                        <span key={t.id} className="block font-mono text-xs">
                            {t.name}: {RULE_LABEL[t.rule]} →{' '}
                            {RULE_LABEL[changes[t.id]]}
                        </span>
                    ))}
                </span>
            ),
            actionLabel: 'Save rules',
        });

        if (!ok) {
            return;
        }

        setSaving(true);
        router.put(
            `/connect/${system.id}/rules`,
            {
                rules: Object.entries(changes).map(([id, rule]) => ({
                    id: Number(id),
                    rule,
                })),
            },
            {
                preserveScroll: true,
                onSuccess: () => setChanges({}),
                onFinish: () => setSaving(false),
            },
        );
    }

    const columns: Column<ToolRow>[] = [
        {
            id: 'name',
            header: 'Tool',
            sortable: true,
            card: 'title',
            cell: (t) => (
                <div className="min-w-0">
                    <p className="font-mono text-xs">{t.name}</p>
                    {t.description && (
                        <p className="line-clamp-2 text-xs text-muted-foreground">
                            {t.description}
                        </p>
                    )}
                </div>
            ),
        },
        {
            id: 'method',
            header: 'Endpoint',
            sortable: true,
            card: 'subtitle',
            cell: (t) =>
                t.method ? (
                    <span className="font-mono text-xs">
                        {t.method.toUpperCase()} {t.path}
                    </span>
                ) : (
                    '—'
                ),
        },
        {
            id: 'rule',
            header: 'Rule',
            sortable: true,
            cell: (t) => {
                const value = changes[t.id] ?? t.rule;

                return (
                    <div className="flex items-center gap-2">
                        <NativeSelect
                            aria-label={`Rule for ${t.name}`}
                            className="h-8 w-32"
                            value={value}
                            onChange={(e) => {
                                const next = e.target.value as Rule;
                                setChanges((c) => {
                                    const copy = { ...c };

                                    if (next === t.rule) {
                                        delete copy[t.id];
                                    } else {
                                        copy[t.id] = next;
                                    }

                                    return copy;
                                });
                            }}
                        >
                            <option value="allow">Allow</option>
                            <option value="ask">Ask first</option>
                            <option value="block">Block</option>
                        </NativeSelect>
                        {changes[t.id] && <Pill tone="violet">changed</Pill>}
                    </div>
                );
            },
        },
    ];

    return (
        <>
            <Head title={system.name} />
            <PageShell>
                <Link
                    href="/connect"
                    className="inline-flex items-center gap-1 text-xs text-muted-foreground hover:text-foreground"
                >
                    <ArrowLeft className="size-3.5" /> Your systems
                </Link>
                <PageHeader
                    title={system.name}
                    description={
                        <span className="flex flex-wrap items-center gap-1.5">
                            <span className="font-mono text-xs break-all">
                                {system.base_url}
                            </span>
                            {system.has_auth && (
                                <Pill tone="green">
                                    {system.auth_header} saved
                                </Pill>
                            )}
                        </span>
                    }
                    actions={
                        <Button
                            onClick={() => void save()}
                            disabled={changed === 0 || saving}
                        >
                            {saving && <Spinner />} Save{' '}
                            {changed > 0 ? `${changed} ` : ''}rule
                            {changed === 1 ? '' : 's'}
                        </Button>
                    }
                />
                <div className="flex flex-wrap gap-2 text-xs">
                    {(['allow', 'ask', 'block'] as const).map((r) => (
                        <Pill key={r} tone={RULE_TONE[r]}>
                            {RULE_LABEL[r]}: {system.counts[r] ?? 0}
                        </Pill>
                    ))}
                </div>
                <DataTable
                    id="tools"
                    url={`/connect/${system.id}`}
                    data={tools}
                    query={query}
                    columns={columns}
                    rowId={(t) => t.id}
                    searchPlaceholder="Search tools or paths"
                    filters={[
                        {
                            key: 'rule',
                            label: 'Rule',
                            options: (['allow', 'ask', 'block'] as const).map(
                                (r) => ({ value: r, label: RULE_LABEL[r] }),
                            ),
                            allLabel: 'Any rule',
                        },
                    ]}
                    expanded={(t) => (
                        <pre className="max-h-56 overflow-auto bg-muted p-3 text-[11px] whitespace-pre-wrap">
                            {JSON.stringify(t.schema, null, 2)}
                        </pre>
                    )}
                    empty={{ icon: Wrench, title: 'No tools match' }}
                />
            </PageShell>
            {confirmDialog}
        </>
    );
}
