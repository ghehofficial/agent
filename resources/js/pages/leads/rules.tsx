import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import InputError from '@/components/input-error';
import {
    NativeSelect,
    PageHeader,
    PageShell,
    Panel,
    Textarea,
} from '@/components/portal/page';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useBeforeUnload } from '@/hooks/use-close-guard';
import { useConfirm } from '@/hooks/use-confirm';
import { cn } from '@/lib/utils';

type Level = 'draft' | 'safe' | 'full';
type Action = 'send' | 'ask' | 'handoff';

const LEVELS: { value: Level; title: string; body: string }[] = [
    {
        value: 'draft',
        title: 'Drafts only',
        body: 'The agent writes every reply; you send it.',
    },
    {
        value: 'safe',
        title: 'Safe replies',
        body: 'Greetings, FAQ answers and links go out. Prices and refunds wait for you.',
    },
    {
        value: 'full',
        title: 'Follow my rules',
        body: 'Each kind of reply does what you set below.',
    },
];

const ACTIONS: Record<Action, string> = {
    send: 'Send',
    ask: 'Ask me',
    handoff: 'Hand to a person',
};

export default function LeadRules({
    settings,
    kinds,
}: {
    settings: {
        level: Level;
        rules: Record<string, Action>;
        business_info: string | null;
        handoff_contact: string | null;
        stop_word: string;
        enabled: boolean;
    };
    kinds: Record<string, string>;
}) {
    const form = useForm({
        level: settings.level,
        rules: settings.rules,
        business_info: settings.business_info ?? '',
        handoff_contact: settings.handoff_contact ?? '',
        stop_word: settings.stop_word,
        enabled: settings.enabled,
    });
    const { confirm, confirmDialog } = useConfirm();
    useBeforeUnload(form.isDirty);
    const errors = form.errors as Record<string, string>;

    async function save() {
        const ok = await confirm({
            title: 'Save lead rules?',
            description: `Auto-reply: ${LEVELS.find((l) => l.value === form.data.level)?.title}. ${form.data.enabled ? 'Lead reply is on.' : 'Lead reply is off.'} New messages follow these rules at once.`,
            actionLabel: 'Save',
        });

        if (ok) {
            form.put('/leads/rules', {
                preserveScroll: true,
                onSuccess: () => form.setDefaults(),
            });
        }
    }

    return (
        <>
            <Head title="Lead rules" />
            <PageShell className="max-w-3xl">
                <Link
                    href="/leads"
                    className="inline-flex items-center gap-1 text-xs text-muted-foreground hover:text-foreground"
                >
                    <ArrowLeft className="size-3.5" /> Leads
                </Link>
                <PageHeader
                    title="Lead rules"
                    description="Decide what the agent may send on its own."
                    actions={
                        <Button
                            onClick={() => void save()}
                            disabled={!form.isDirty || form.processing}
                        >
                            {form.processing && <Spinner />} Save
                        </Button>
                    }
                />
                <label className="flex items-center gap-3 rounded-xl border bg-card p-4 text-sm">
                    <Checkbox
                        checked={form.data.enabled}
                        onCheckedChange={(v) =>
                            form.setData('enabled', v === true)
                        }
                    />
                    Reply to new leads
                </label>
                <Panel title="Auto-reply">
                    <div className="grid gap-2 p-4" role="radiogroup">
                        {LEVELS.map((l) => (
                            <button
                                key={l.value}
                                type="button"
                                role="radio"
                                aria-checked={form.data.level === l.value}
                                onClick={() => form.setData('level', l.value)}
                                className={cn(
                                    'rounded-lg border p-3 text-left',
                                    form.data.level === l.value &&
                                        'border-primary bg-primary/5',
                                )}
                            >
                                <p className="text-sm font-medium">{l.title}</p>
                                <p className="text-xs text-muted-foreground">
                                    {l.body}
                                </p>
                            </button>
                        ))}
                    </div>
                </Panel>
                {form.data.level === 'full' && (
                    <Panel title="Per kind of reply">
                        <div className="divide-y">
                            {Object.entries(kinds).map(([key, label]) => (
                                <div
                                    key={key}
                                    className="flex items-center justify-between gap-3 px-4 py-2.5"
                                >
                                    <span className="text-sm">{label}</span>
                                    <NativeSelect
                                        className="h-8 w-40"
                                        aria-label={`Rule for ${label}`}
                                        value={form.data.rules[key] ?? 'ask'}
                                        onChange={(e) =>
                                            form.setData('rules', {
                                                ...form.data.rules,
                                                [key]: e.target.value as Action,
                                            })
                                        }
                                    >
                                        {Object.entries(ACTIONS).map(
                                            ([v, t]) => (
                                                <option key={v} value={v}>
                                                    {t}
                                                </option>
                                            ),
                                        )}
                                    </NativeSelect>
                                </div>
                            ))}
                        </div>
                    </Panel>
                )}
                <Panel
                    title="What the agent knows"
                    description="Products, prices, delivery areas, hours, booking link. It answers only from this."
                >
                    <div className="grid gap-4 p-4">
                        <Textarea
                            rows={8}
                            value={form.data.business_info}
                            onChange={(e) =>
                                form.setData('business_info', e.target.value)
                            }
                            aria-label="Business info"
                        />
                        <InputError message={errors.business_info} />
                        <div className="grid gap-3 sm:grid-cols-2">
                            <div className="grid gap-1.5">
                                <Label htmlFor="handoff">
                                    Who takes over (shown to the customer)
                                </Label>
                                <Input
                                    id="handoff"
                                    value={form.data.handoff_contact}
                                    onChange={(e) =>
                                        form.setData(
                                            'handoff_contact',
                                            e.target.value,
                                        )
                                    }
                                    placeholder="Our team at 0917 000 0000"
                                />
                            </div>
                            <div className="grid gap-1.5">
                                <Label htmlFor="stop">Opt-out word</Label>
                                <Input
                                    id="stop"
                                    value={form.data.stop_word}
                                    onChange={(e) =>
                                        form.setData(
                                            'stop_word',
                                            e.target.value,
                                        )
                                    }
                                />
                                <InputError message={errors.stop_word} />
                            </div>
                        </div>
                    </div>
                </Panel>
            </PageShell>
            {confirmDialog}
        </>
    );
}
