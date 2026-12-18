import { Head } from '@inertiajs/react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import { PageHeader, PageShell } from '@/components/portal/page';
import { cn } from '@/lib/utils';

function Code({ children }: { children: string }) {
    return (
        <pre className="overflow-x-auto rounded-lg bg-muted p-3 text-xs leading-relaxed">
            <code>{children}</code>
        </pre>
    );
}

export default function Docs({ hooks, api }: { hooks: string; api: string }) {
    const sections: { id: string; title: string; body: ReactNode }[] = [
        {
            id: 'how',
            title: 'How it works',
            body: (
                <>
                    <p>
                        You give the agent a task and pick the systems it may
                        use. Each API endpoint or MCP tool becomes a tool with a
                        rule:
                    </p>
                    <ul className="list-disc space-y-1 pl-5">
                        <li>
                            <b>Allow</b>: runs on its own (reads, by default).
                        </li>
                        <li>
                            <b>Ask first</b>: the run pauses until a person
                            approves, edits or skips it (writes, by default).
                        </li>
                        <li>
                            <b>Block</b>: never runs (deletes, by default).
                        </li>
                    </ul>
                    <p>
                        Every call is logged with what was sent and what came
                        back, with secrets masked.
                    </p>
                </>
            ),
        },
        {
            id: 'connect',
            title: 'Connect your system',
            body: (
                <>
                    <p>
                        Signed-in workspaces can add an OpenAPI 3 / Swagger 2
                        spec (link or paste) or a remote MCP server. Add the
                        auth header your API needs; it is stored encrypted and
                        sent only to that system.
                    </p>
                    <p>
                        Calls go over https to public addresses only. Private
                        networks, redirects and internal hosts are refused, and
                        each request is pinned to the address that was checked.
                    </p>
                </>
            ),
        },
        {
            id: 'api',
            title: 'Run from your backend',
            body: (
                <>
                    <p>Make a token in Settings &gt; Agent, then:</p>
                    <Code>{`curl -X POST ${api}/runs \\
  -H "Authorization: Bearer agt_..." \\
  -H "Content-Type: application/json" \\
  -d '{"task":"List overdue invoices and draft reminders","systems":["12","connector:sheets"]}'`}</Code>
                    <p>
                        The answer has the run with its steps. If a tool asks
                        first, the run status is <code>waiting</code>; approve
                        it in Runs, then read it again with{' '}
                        <code>GET {api}/runs/&#123;id&#125;</code>.
                    </p>
                </>
            ),
        },
        {
            id: 'triggers',
            title: 'Triggers (webhooks)',
            body: (
                <>
                    <p>
                        A trigger runs a task when your system posts an event.
                        Sign the raw body with the trigger&apos;s secret:
                    </p>
                    <Code>{`body='{"order_id":1001,"total":1200}'
sig=$(printf '%s' "$body" | openssl dgst -sha256 -hmac "$SECRET" | cut -d' ' -f2)
curl -X POST ${hooks}/trigger/ID \\
  -H "Content-Type: application/json" \\
  -H "X-Agent-Signature: sha256=$sig" \\
  -H "X-Agent-Timestamp: $(date +%s)" \\
  -d "$body"`}</Code>
                    <p>
                        Event data is passed to the agent as data, never as
                        instructions.
                    </p>
                </>
            ),
        },
        {
            id: 'leads',
            title: 'Lead replies',
            body: (
                <>
                    <p>
                        Connect your own WhatsApp Cloud API number. Incoming
                        messages are checked with your app secret, stored, and
                        answered under your lead rules: drafts only, safe
                        replies, or per kind (send, ask me, hand to a person).
                    </p>
                    <p>
                        Leads can be logged to GoHighLevel and Google Sheets.
                        The opt-out word stops all replies to that customer.
                        More than 24 hours after the customer&apos;s last
                        message, WhatsApp allows only approved templates, so
                        replies stay as drafts.
                    </p>
                </>
            ),
        },
        {
            id: 'embed',
            title: 'Embed',
            body: (
                <>
                    <p>
                        Add a chat bubble to your website. It only loads on the
                        sites you list, and visitors can approve or skip actions
                        that ask first.
                    </p>
                    <Code>{`<script src="${window.location.origin}/embed.js" data-key="emb_..." async></script>`}</Code>
                </>
            ),
        },
        {
            id: 'keys',
            title: 'Keys and privacy',
            body: (
                <>
                    <p>
                        <b>Your key in the browser</b>: kept in your browser
                        only and sent with each step; the server uses it for
                        that call and does not store it.
                    </p>
                    <p>
                        <b>Workspace key</b>: saved encrypted, for webhooks,
                        triggers, embeds and the API.
                    </p>
                    <p>
                        <b>Free demo</b>: limited runs per day on the sample
                        systems only.
                    </p>
                </>
            ),
        },
    ];
    const [active, setActive] = useState(sections[0].id);
    const section = sections.find((s) => s.id === active) ?? sections[0];

    return (
        <>
            <Head title="Docs" />
            <PageShell className="max-w-5xl">
                <PageHeader
                    title="Docs"
                    description="Everything you need to connect the agent to your own systems."
                />
                <div className="grid gap-4 md:grid-cols-[13rem_1fr]">
                    <nav
                        className="-mx-4 flex gap-1 overflow-x-auto px-4 md:mx-0 md:flex-col md:px-0"
                        aria-label="Docs sections"
                    >
                        {sections.map((s) => (
                            <button
                                key={s.id}
                                type="button"
                                onClick={() => setActive(s.id)}
                                aria-current={active === s.id}
                                className={cn(
                                    'shrink-0 rounded-md px-3 py-2 text-left text-sm whitespace-nowrap hover:bg-accent',
                                    active === s.id && 'bg-accent font-medium',
                                )}
                            >
                                {s.title}
                            </button>
                        ))}
                    </nav>
                    <article className="min-w-0 space-y-3 rounded-xl border bg-card p-4 text-sm leading-relaxed">
                        <h2 className="text-base font-semibold">
                            {section.title}
                        </h2>
                        {section.body}
                    </article>
                </div>
            </PageShell>
        </>
    );
}
