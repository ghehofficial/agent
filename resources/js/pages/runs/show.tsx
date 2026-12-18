import { Head, Link } from '@inertiajs/react';
import {
    AlertTriangle,
    Bot,
    Check,
    ChevronDown,
    CircleSlash,
    RotateCw,
    Send,
    Square,
    User,
    Wrench,
} from 'lucide-react';
import { useCallback, useEffect, useRef, useState } from 'react';
import { ApprovalCard } from '@/components/agent/approval';
import { KeyDialog } from '@/components/agent/key-dialog';
import { PageShell, Pill, Textarea } from '@/components/portal/page';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { postJson, STATUS_TONE } from '@/lib/agent';
import { cn } from '@/lib/utils';
import type { Run, Step } from '@/types';

type RunResponse = { run: Run; needs_key?: string };

const STATUS_LABEL: Record<Run['status'], string> = {
    running: 'Working',
    waiting: 'Needs your OK',
    done: 'Done',
    failed: 'Failed',
    stopped: 'Stopped',
};

function StepDetail({ step }: { step: Step }) {
    const [open, setOpen] = useState(false);

    return (
        <li className="rounded-lg border bg-card">
            <button
                type="button"
                onClick={() => setOpen((o) => !o)}
                className="flex w-full items-center gap-2 px-3 py-2 text-left"
                aria-expanded={open}
            >
                <Wrench className="size-3.5 shrink-0 text-muted-foreground" />
                <span className="min-w-0 flex-1 truncate font-mono text-xs">
                    {step.tool}
                </span>
                <Pill
                    tone={
                        STATUS_TONE[step.status as keyof typeof STATUS_TONE] ??
                        'neutral'
                    }
                >
                    {step.status}
                </Pill>
                {step.ms !== null && (
                    <span className="text-[11px] text-muted-foreground tabular-nums">
                        {step.ms} ms
                    </span>
                )}
                <ChevronDown
                    className={cn(
                        'size-3.5 shrink-0 transition-transform',
                        open && 'rotate-180',
                    )}
                />
            </button>
            {open && (
                <div className="space-y-2 border-t px-3 py-2">
                    {step.system && (
                        <p className="text-[11px] text-muted-foreground">
                            {step.system}
                        </p>
                    )}
                    <pre className="max-h-48 overflow-auto rounded bg-muted p-2 text-[11px] whitespace-pre-wrap">
                        {JSON.stringify(step.input ?? {}, null, 2)}
                    </pre>
                    {step.output && (
                        <pre className="max-h-64 overflow-auto rounded bg-muted p-2 text-[11px] whitespace-pre-wrap">
                            {step.output}
                        </pre>
                    )}
                </div>
            )}
        </li>
    );
}

function ChatItem({ step }: { step: Step }) {
    if (step.kind === 'user') {
        return (
            <div className="flex justify-end">
                <div className="flex max-w-[85%] items-start gap-2">
                    <p className="rounded-2xl rounded-tr-sm bg-primary px-3 py-2 text-sm whitespace-pre-wrap text-primary-foreground">
                        {typeof step.input?.text === 'string'
                            ? step.input.text
                            : ''}
                    </p>
                    <User className="mt-2 size-4 shrink-0 text-muted-foreground" />
                </div>
            </div>
        );
    }

    if (step.kind === 'text') {
        return (
            <div className="flex max-w-[92%] items-start gap-2">
                <Bot className="mt-2 size-4 shrink-0 text-muted-foreground" />
                <p className="rounded-2xl rounded-tl-sm border bg-card px-3 py-2 text-sm break-words whitespace-pre-wrap">
                    {step.output}
                </p>
            </div>
        );
    }

    if (step.kind === 'tool' || step.kind === 'approval') {
        const Icon =
            step.status === 'skipped' || step.status === 'blocked'
                ? CircleSlash
                : step.status === 'error'
                  ? AlertTriangle
                  : Check;

        return (
            <div className="flex items-center gap-2 pl-6 text-xs text-muted-foreground">
                <Icon className="size-3.5 shrink-0" />
                <span className="truncate font-mono">{step.tool}</span>
                <span>· {step.status}</span>
            </div>
        );
    }

    return (
        <p
            className={cn(
                'pl-6 text-xs',
                step.kind === 'error'
                    ? 'text-destructive'
                    : 'text-muted-foreground',
            )}
        >
            {step.output}
        </p>
    );
}

export default function RunShow({ run: initial }: { run: Run }) {
    const [run, setRun] = useState<Run>(initial);
    const [tab, setTab] = useState<'chat' | 'steps'>('chat');
    const [needsKey, setNeedsKey] = useState<string | null>(null);
    const [error, setError] = useState<string | null>(null);
    const [reply, setReply] = useState('');
    const [sending, setSending] = useState(false);
    const busy = useRef(false);
    const bottom = useRef<HTMLDivElement>(null);
    const base = `/runs/${run.id}`;

    // One model call per request; keep going while the run is working
    const advance = useCallback(async () => {
        if (busy.current) {
            return;
        }

        busy.current = true;
        setError(null);

        try {
            for (let i = 0; i < 40; i++) {
                const res: RunResponse = await postJson<RunResponse>(
                    `${base}/advance`,
                );
                setRun(res.run);

                if (res.needs_key) {
                    setNeedsKey(res.needs_key);
                    break;
                }

                if (res.run.status !== 'running') {
                    break;
                }
            }
        } catch (e) {
            setError(e instanceof Error ? e.message : 'Connection lost.');
        } finally {
            busy.current = false;
        }
    }, [base]);

    useEffect(() => {
        if (initial.status === 'running') {
            void advance();
        }
    }, [initial.status, advance]);

    useEffect(() => {
        bottom.current?.scrollIntoView({ behavior: 'smooth', block: 'end' });
    }, [run.steps.length, run.pending.length]);

    async function act(path: string, data: Record<string, unknown> = {}) {
        setError(null);
        const res = await postJson<RunResponse>(`${base}/${path}`, data);
        setRun(res.run);

        if (res.run.status === 'running') {
            await advance();
        }
    }

    async function decide(
        id: string,
        action: 'approve' | 'skip',
        input?: Record<string, unknown>,
    ) {
        await act('decide', { tool_use_id: id, action, input: input ?? null });
    }

    async function sendReply() {
        if (reply.trim() === '') {
            return;
        }

        setSending(true);

        try {
            await act('reply', { text: reply });
            setReply('');
        } catch (e) {
            setError(e instanceof Error ? e.message : 'Could not send.');
        } finally {
            setSending(false);
        }
    }

    const toolSteps = run.steps.filter(
        (s) => s.kind === 'tool' || s.kind === 'approval',
    );
    const working = run.status === 'running';

    return (
        <>
            <Head title={run.title} />
            <PageShell className="max-w-6xl gap-4">
                <header className="flex flex-col gap-2 sm:flex-row sm:items-start sm:justify-between">
                    <div className="min-w-0 space-y-1">
                        <h1 className="truncate text-lg font-semibold">
                            {run.title}
                        </h1>
                        <div className="flex flex-wrap items-center gap-1.5 text-xs text-muted-foreground">
                            <Pill tone={STATUS_TONE[run.status]}>
                                {working && <Spinner className="size-3" />}
                                {STATUS_LABEL[run.status]}
                            </Pill>
                            <span>{run.model}</span>
                            <span>· {run.effort}</span>
                            <span>
                                ·{' '}
                                {run.key_source === 'demo'
                                    ? 'free demo'
                                    : run.key_source === 'own'
                                      ? 'your key'
                                      : 'workspace key'}
                            </span>
                            <span className="tabular-nums">
                                · {run.calls} calls ·{' '}
                                {run.tokens.toLocaleString()} tokens
                            </span>
                        </div>
                        {run.systems.length > 0 && (
                            <div className="flex flex-wrap gap-1">
                                {run.systems.map((s) => (
                                    <Pill key={s}>{s}</Pill>
                                ))}
                            </div>
                        )}
                    </div>
                    <div className="flex shrink-0 gap-2">
                        {(working || run.status === 'waiting') && (
                            <Button
                                variant="outline"
                                size="sm"
                                onClick={() => void act('stop')}
                            >
                                <Square className="size-3.5" /> Stop
                            </Button>
                        )}
                        <Button asChild variant="ghost" size="sm">
                            <Link href="/">New task</Link>
                        </Button>
                    </div>
                </header>

                <div
                    className="grid grid-cols-2 gap-1 rounded-lg bg-muted p-1 lg:hidden"
                    role="tablist"
                >
                    {(['chat', 'steps'] as const).map((t) => (
                        <button
                            key={t}
                            type="button"
                            role="tab"
                            aria-selected={tab === t}
                            onClick={() => setTab(t)}
                            className={cn(
                                'rounded-md py-1.5 text-sm capitalize',
                                tab === t &&
                                    'bg-background font-medium shadow-sm',
                            )}
                        >
                            {t === 'steps'
                                ? `Steps (${toolSteps.length})`
                                : 'Chat'}
                        </button>
                    ))}
                </div>

                <div className="grid min-w-0 gap-4 lg:grid-cols-[minmax(0,1fr)_22rem]">
                    <section
                        className={cn(
                            'min-w-0 space-y-3',
                            tab !== 'chat' && 'hidden lg:block',
                        )}
                        aria-label="Chat"
                    >
                        {run.steps.map((s) => (
                            <ChatItem key={s.id} step={s} />
                        ))}
                        {working && (
                            <div className="flex items-center gap-2 pl-6 text-xs text-muted-foreground">
                                <Spinner className="size-3" /> Thinking…
                            </div>
                        )}
                        {run.pending.map((p) => (
                            <ApprovalCard
                                key={p.id}
                                call={p}
                                onDecide={decide}
                            />
                        ))}
                        {run.status === 'failed' && (
                            <div className="flex flex-col gap-2 rounded-xl border border-destructive/40 bg-destructive/5 p-3 text-sm sm:flex-row sm:items-center sm:justify-between">
                                <span>{run.error ?? 'The run failed.'}</span>
                                <Button
                                    size="sm"
                                    variant="outline"
                                    onClick={() => void act('retry')}
                                >
                                    <RotateCw className="size-3.5" /> Retry
                                </Button>
                            </div>
                        )}
                        {error && (
                            <div className="flex flex-col gap-2 rounded-xl border border-destructive/40 bg-destructive/5 p-3 text-sm sm:flex-row sm:items-center sm:justify-between">
                                <span>{error}</span>
                                {working && (
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        onClick={() => void advance()}
                                    >
                                        <RotateCw className="size-3.5" />{' '}
                                        Continue
                                    </Button>
                                )}
                            </div>
                        )}
                        {(run.status === 'done' ||
                            run.status === 'stopped') && (
                            <div className="flex items-end gap-2 rounded-xl border bg-card p-2">
                                <Textarea
                                    rows={2}
                                    className="min-h-11 resize-none border-0 shadow-none focus-visible:ring-0"
                                    placeholder="Reply or give a follow-up task…"
                                    value={reply}
                                    onChange={(e) => setReply(e.target.value)}
                                    onKeyDown={(e) => {
                                        if (e.key === 'Enter' && !e.shiftKey) {
                                            e.preventDefault();
                                            void sendReply();
                                        }
                                    }}
                                    aria-label="Reply"
                                />
                                <Button
                                    size="icon"
                                    onClick={() => void sendReply()}
                                    disabled={sending || reply.trim() === ''}
                                    aria-label="Send"
                                >
                                    {sending ? (
                                        <Spinner />
                                    ) : (
                                        <Send className="size-4" />
                                    )}
                                </Button>
                            </div>
                        )}
                        <div ref={bottom} />
                    </section>

                    <aside
                        className={cn(
                            'min-w-0 space-y-2',
                            tab !== 'steps' && 'hidden lg:block',
                        )}
                        aria-label="Steps"
                    >
                        <h2 className="hidden text-xs font-semibold text-muted-foreground uppercase lg:block">
                            Steps
                        </h2>
                        {toolSteps.length === 0 ? (
                            <p className="rounded-lg border border-dashed p-4 text-center text-xs text-muted-foreground">
                                Tool calls show here, with what was sent and
                                what came back.
                            </p>
                        ) : (
                            <ol className="space-y-2">
                                {toolSteps.map((s) => (
                                    <StepDetail key={s.id} step={s} />
                                ))}
                            </ol>
                        )}
                    </aside>
                </div>
            </PageShell>
            <KeyDialog
                open={needsKey !== null}
                onOpenChange={(o) => !o && setNeedsKey(null)}
                reason={needsKey}
                onSaved={() => {
                    setNeedsKey(null);
                    void advance();
                }}
            />
        </>
    );
}
