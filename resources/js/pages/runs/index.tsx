import { Head, router } from '@inertiajs/react';
import { History } from 'lucide-react';
import { DataTable } from '@/components/data-table';
import type { Column, TableQuery } from '@/components/data-table';
import { PageHeader, PageShell, Pill } from '@/components/portal/page';
import { STATUS_TONE, timeAgo } from '@/lib/agent';
import type { Paginated, RunStatus } from '@/types';

type Row = {
    id: string;
    title: string;
    status: RunStatus;
    source: string;
    calls: number;
    created_at: string | null;
};

const SOURCES: Record<string, string> = {
    web: 'Web',
    api: 'API',
    lead: 'Lead reply',
    trigger: 'Trigger',
    embed: 'Embed',
};

export default function RunsIndex({
    runs,
    query,
}: {
    runs: Paginated<Row>;
    query: TableQuery;
}) {
    const columns: Column<Row>[] = [
        {
            id: 'title',
            header: 'Task',
            sortable: true,
            card: 'title',
            cell: (r) => <span className="line-clamp-2">{r.title}</span>,
        },
        {
            id: 'status',
            header: 'Status',
            sortable: true,
            card: 'badge',
            cell: (r) => <Pill tone={STATUS_TONE[r.status]}>{r.status}</Pill>,
        },
        {
            id: 'source',
            header: 'From',
            card: 'subtitle',
            cell: (r) => SOURCES[r.source] ?? r.source,
        },
        {
            id: 'calls',
            header: 'Model calls',
            align: 'right',
            cell: (r) => <span className="tabular-nums">{r.calls}</span>,
        },
        {
            id: 'created',
            header: 'Started',
            sortable: true,
            cell: (r) => timeAgo(r.created_at),
        },
    ];

    return (
        <>
            <Head title="Runs" />
            <PageShell>
                <PageHeader
                    title="Runs"
                    description="Every task the agent ran for your workspace."
                />
                <DataTable
                    id="runs"
                    url="/runs"
                    data={runs}
                    query={query}
                    columns={columns}
                    rowId={(r) => r.id}
                    onRowClick={(r) => router.visit(`/runs/${r.id}`)}
                    searchPlaceholder="Search tasks"
                    filters={[
                        {
                            key: 'status',
                            label: 'Status',
                            options: [
                                'running',
                                'waiting',
                                'done',
                                'failed',
                                'stopped',
                            ].map((s) => ({ value: s, label: s })),
                            allLabel: 'Any status',
                        },
                    ]}
                    empty={{
                        icon: History,
                        title: 'No runs yet',
                        description: 'Run a task from the home page.',
                    }}
                />
            </PageShell>
        </>
    );
}
