import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    ArrowRight,
    Building2,
    FileText,
    KeyRound,
    MessageCircle,
    Plug,
    ShieldCheck,
    ShoppingBag,
    Stethoscope,
    Truck,
} from 'lucide-react';
import { useCallback, useState } from 'react';
import { KeyDialog, useOwnKey } from '@/components/agent/key-dialog';
import { Turnstile } from '@/components/agent/turnstile';
import InputError from '@/components/input-error';
import {
    NativeSelect,
    PageShell,
    Pill,
    Textarea,
} from '@/components/portal/page';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { keyHeaders } from '@/lib/agent';
import { cn } from '@/lib/utils';
import type { Pick, Task } from '@/types';

type Props = {
    tasks: Task[];
    picks: Pick[];
    demo: { enabled: boolean; left: number; perDay: number };
    turnstileKey: string | null;
    models: Record<string, string>;
    efforts: string[];
    defaults: { model: string; effort: string };
    workspaceKey: boolean;
};

const TASK_ICONS: Record<string, typeof Truck> = {
    clinic: Stethoscope,
    fleet: Truck,
    lead: MessageCircle,
    shop: ShoppingBag,
    cv: FileText,
};

export default function Home({
    tasks,
    picks,
    demo,
    turnstileKey,
    models,
    efforts,
    defaults,
    workspaceKey,
}: Props) {
    const { auth } = usePage().props;
    const ownKey = useOwnKey();
    const [selected, setSelected] = useState<string>('chat');
    const [prompt, setPrompt] = useState('');
    const [input, setInput] = useState('');
    const [chosen, setChosen] = useState<string[]>([]);
    const [model, setModel] = useState(defaults.model);
    const [effort, setEffort] = useState(defaults.effort);
    const [token, setToken] = useState<string | null>(null);
    const [busy, setBusy] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [keyOpen, setKeyOpen] = useState(false);
    const [keyReason, setKeyReason] = useState<string | null>(null);
    const onToken = useCallback((t: string | null) => setToken(t), []);

    const paying = Boolean(ownKey) || workspaceKey;
    const usesDemo = !paying;
    const task = tasks.find((t) => t.key === selected) ?? null;
    const samples = picks.filter((p) => p.kind === 'sample');
    const mine = picks.filter((p) => p.kind !== 'sample');

    function run(taskKey: string) {
        setBusy(true);
        setErrors({});
        router.post(
            '/runs',
            {
                task: taskKey,
                prompt: taskKey === 'chat' ? prompt : null,
                input: taskKey === 'cv' ? input : null,
                picks: taskKey === 'chat' ? chosen : [],
                model: paying ? model : null,
                effort: paying ? effort : null,
                turnstile: token,
            },
            {
                headers: keyHeaders(),
                onError: (errs) => {
                    setErrors(errs);

                    if (errs.key) {
                        setKeyReason(errs.key);
                        setKeyOpen(true);
                    }
                },
                onFinish: () => setBusy(false),
            },
        );
    }

    function toggle(value: string) {
        setChosen((c) =>
            c.includes(value) ? c.filter((v) => v !== value) : [...c, value],
        );
    }

    return (
        <>
            <Head title="Run a task" />
            <PageShell className="max-w-5xl gap-8">
                <section className="space-y-3 pt-2">
                    <h1 className="text-2xl font-semibold tracking-tight text-balance sm:text-3xl">
                        An AI agent that works inside your systems
                    </h1>
                    <p className="max-w-2xl text-sm text-pretty text-muted-foreground sm:text-base">
                        Give it a task. It reads and writes through your
                        system&apos;s API, asks before anything risky, and logs
                        every step. Try it on a sample business below, or
                        connect your own.
                    </p>
                    <div className="flex flex-wrap items-center gap-2 text-xs">
                        {ownKey ? (
                            <Pill tone="green">
                                <KeyRound className="size-3" /> Your key in this
                                browser
                            </Pill>
                        ) : workspaceKey ? (
                            <Pill tone="green">
                                <KeyRound className="size-3" /> Workspace key
                            </Pill>
                        ) : demo.enabled ? (
                            <Pill tone="blue">
                                Free demo: {demo.left} of {demo.perDay} runs
                                left today
                            </Pill>
                        ) : (
                            <Pill tone="amber">Add your key to run tasks</Pill>
                        )}
                        <Button
                            variant="link"
                            size="sm"
                            className="h-auto px-1 text-xs"
                            onClick={() => {
                                setKeyReason(null);
                                setKeyOpen(true);
                            }}
                        >
                            {ownKey ? 'Change key' : 'Use my own Claude key'}
                        </Button>
                    </div>
                </section>

                <section className="space-y-3">
                    <h2 className="text-sm font-semibold">
                        Try a ready-made task
                    </h2>
                    <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                        {tasks.map((t) => {
                            const Icon = TASK_ICONS[t.key] ?? Building2;
                            const active = selected === t.key;

                            return (
                                <button
                                    key={t.key}
                                    type="button"
                                    onClick={() =>
                                        t.input
                                            ? setSelected(t.key)
                                            : run(t.key)
                                    }
                                    disabled={busy}
                                    className={cn(
                                        'group flex min-h-28 flex-col gap-2 rounded-xl border bg-card p-4 text-left transition-colors hover:border-primary/40 disabled:opacity-60',
                                        active && 'border-primary',
                                    )}
                                >
                                    <span className="flex items-center justify-between gap-2">
                                        <Pill>
                                            <Icon className="size-3" />{' '}
                                            {t.system}
                                        </Pill>
                                        <ArrowRight className="size-4 text-muted-foreground transition-transform group-hover:translate-x-0.5" />
                                    </span>
                                    <span className="text-sm font-medium text-pretty">
                                        {t.title}
                                    </span>
                                </button>
                            );
                        })}
                    </div>
                    {task?.input && (
                        <div className="grid gap-2 rounded-xl border bg-card p-4">
                            <Label htmlFor="task-input">{task.input}</Label>
                            <Textarea
                                id="task-input"
                                rows={8}
                                value={input}
                                onChange={(e) => setInput(e.target.value)}
                                placeholder="Your CV...&#10;&#10;---&#10;&#10;The job post..."
                            />
                            <InputError message={errors.input} />
                            <div className="flex justify-end gap-2">
                                <Button
                                    variant="ghost"
                                    onClick={() => setSelected('chat')}
                                >
                                    Cancel
                                </Button>
                                <Button
                                    onClick={() => run(task.key)}
                                    disabled={busy || input.trim() === ''}
                                >
                                    {busy && <Spinner />} Run
                                </Button>
                            </div>
                        </div>
                    )}
                </section>

                <section className="space-y-3 rounded-xl border bg-card p-4">
                    <h2 className="text-sm font-semibold">
                        Or tell it what to do
                    </h2>
                    <Textarea
                        rows={4}
                        value={prompt}
                        onChange={(e) => setPrompt(e.target.value)}
                        placeholder="Find patients who missed their last visit and draft a reminder for each."
                        aria-label="Task"
                    />
                    <InputError message={errors.prompt} />
                    <div className="space-y-2">
                        <p className="text-xs font-medium text-muted-foreground">
                            Systems it may use
                        </p>
                        <div className="flex flex-wrap gap-2">
                            {[...samples, ...mine].map((p) => (
                                <button
                                    key={p.value}
                                    type="button"
                                    onClick={() => toggle(p.value)}
                                    aria-pressed={chosen.includes(p.value)}
                                    className={cn(
                                        'rounded-full border px-3 py-1.5 text-xs transition-colors',
                                        chosen.includes(p.value)
                                            ? 'border-primary bg-primary text-primary-foreground'
                                            : 'hover:bg-accent',
                                    )}
                                >
                                    {p.label}
                                </button>
                            ))}
                            {auth?.user ? (
                                <Link
                                    href="/connect"
                                    className="inline-flex items-center gap-1 rounded-full border border-dashed px-3 py-1.5 text-xs text-muted-foreground hover:bg-accent"
                                >
                                    <Plug className="size-3" /> Connect your
                                    system
                                </Link>
                            ) : null}
                        </div>
                    </div>
                    {paying && (
                        <div className="grid gap-3 sm:grid-cols-2">
                            <div className="grid gap-1">
                                <Label htmlFor="model" className="text-xs">
                                    Model
                                </Label>
                                <NativeSelect
                                    id="model"
                                    value={model}
                                    onChange={(e) => setModel(e.target.value)}
                                >
                                    {Object.entries(models).map(
                                        ([id, label]) => (
                                            <option key={id} value={id}>
                                                {label}
                                            </option>
                                        ),
                                    )}
                                </NativeSelect>
                            </div>
                            <div className="grid gap-1">
                                <Label htmlFor="effort" className="text-xs">
                                    Effort
                                </Label>
                                <NativeSelect
                                    id="effort"
                                    value={effort}
                                    onChange={(e) => setEffort(e.target.value)}
                                >
                                    {efforts.map((e) => (
                                        <option key={e} value={e}>
                                            {e}
                                        </option>
                                    ))}
                                </NativeSelect>
                            </div>
                        </div>
                    )}
                    <div className="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
                        <p className="flex items-start gap-1.5 text-xs text-muted-foreground">
                            <ShieldCheck className="mt-0.5 size-3.5 shrink-0" />
                            Anything that changes data waits for your OK.
                        </p>
                        <Button
                            onClick={() => run('chat')}
                            disabled={busy || prompt.trim() === ''}
                            className="sm:w-auto"
                        >
                            {busy && <Spinner />} Run task
                        </Button>
                    </div>
                </section>

                {usesDemo && demo.enabled && turnstileKey && (
                    <section className="space-y-1">
                        <Turnstile siteKey={turnstileKey} onToken={onToken} />
                        <InputError message={errors.turnstile} />
                    </section>
                )}
                {!auth?.user && (
                    <p className="text-center text-xs text-muted-foreground">
                        Want it on your own API, WhatsApp, CRM or shop?{' '}
                        <Link href="/login" className="underline">
                            Log in
                        </Link>{' '}
                        with an invite to connect your systems.
                    </p>
                )}
            </PageShell>
            <KeyDialog
                open={keyOpen}
                onOpenChange={setKeyOpen}
                reason={keyReason}
            />
        </>
    );
}
