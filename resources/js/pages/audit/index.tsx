import { Head, Link } from '@inertiajs/react';
import { ScrollText } from 'lucide-react';
import { DataTable } from '@/components/data-table';
import type { Column, TableQuery } from '@/components/data-table';
import { PageHeader, PageShell, Pill } from '@/components/portal/page';
import { STATUS_TONE, timeAgo } from '@/lib/agent';
import type { Paginated, Step } from '@/types';

type Row = Step & { run_id: string; run_title: string };

const STATUSES = [
    'ok',
    'error',
    'waiting',
    'approved',
    'edited',
    'skipped',
    'blocked',
];

export default function AuditIndex({
    steps,
    query,
}: {
    steps: Paginated<Row>;
    query: TableQuery;
}) {
    const columns: Column<Row>[] = [
        {
            id: 'tool',
            header: 'Tool',
            sortable: true,
            card: 'title',
            cell: (r) => <span className="font-mono text-xs">{r.tool}</span>,
        },
        {
            id: 'status',
            header: 'Result',
            sortable: true,
            card: 'badge',
            cell: (r) => (
                <Pill
                    tone={
                        STATUS_TONE[r.status as keyof typeof STATUS_TONE] ??
                        'neutral'
                    }
                >
                    {r.status}
                </Pill>
            ),
        },
        {
            id: 'system',
            header: 'System',
            card: 'subtitle',
            cell: (r) => r.system ?? '—',
        },
        {
            id: 'run',
            header: 'Run',
            cell: (r) => (
                <Link
                    href={`/runs/${r.run_id}`}
                    className="line-clamp-1 underline-offset-2 hover:underline"
                >
                    {r.run_title}
                </Link>
            ),
        },
        {
            id: 'time',
            header: 'When',
            sortable: true,
            cell: (r) => timeAgo(r.at),
        },
    ];

    return (
        <>
            <Head title="Audit log" />
            <PageShell>
                <PageHeader
                    title="Audit log"
                    description="Every tool call: what was sent, what came back, and who approved it. Secrets are masked."
                />
                <DataTable
                    id="audit"
                    url="/audit"
                    data={steps}
                    query={query}
                    columns={columns}
                    rowId={(r) => r.id}
                    searchPlaceholder="Search tools, systems or runs"
                    filters={[
                        {
                            key: 'status',
                            label: 'Result',
                            options: STATUSES.map((s) => ({
                                value: s,
                                label: s,
                            })),
                            allLabel: 'Any result',
                        },
                    ]}
                    expanded={(r) => (
                        <div className="grid gap-2 p-3 md:grid-cols-2">
                            <pre className="max-h-56 overflow-auto rounded bg-muted p-2 text-[11px] whitespace-pre-wrap">
                                {JSON.stringify(r.input ?? {}, null, 2)}
                            </pre>
                            <pre className="max-h-56 overflow-auto rounded bg-muted p-2 text-[11px] whitespace-pre-wrap">
                                {r.output ?? '—'}
                            </pre>
                        </div>
                    )}
                    empty={{ icon: ScrollText, title: 'No tool calls yet' }}
                />
            </PageShell>
        </>
    );
}
