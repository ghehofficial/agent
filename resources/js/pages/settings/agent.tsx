import { Head, useForm } from '@inertiajs/react';
import { Copy } from 'lucide-react';
import { toast } from 'sonner';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { ConfirmAction } from '@/components/portal/confirm-action';
import { NativeSelect } from '@/components/portal/page';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useBeforeUnload } from '@/hooks/use-close-guard';

type Props = {
    savedKey: string | null;
    model: string;
    effort: string;
    models: Record<string, string>;
    efforts: string[];
    hasToken: boolean;
    newToken: string | null;
};

export default function AgentSettings(props: Props) {
    const form = useForm({ key: '', model: props.model, effort: props.effort });
    useBeforeUnload(form.isDirty);

    return (
        <>
            <Head title="Agent settings" />
            <div className="space-y-6">
                <Heading
                    variant="small"
                    title="Workspace Claude key"
                    description="Used for lead replies, triggers, embeds and the API, where no browser is there to send a key. Stored encrypted."
                />
                <div className="grid gap-4">
                    <div className="grid gap-1.5">
                        <Label htmlFor="key">Claude API key</Label>
                        <Input
                            id="key"
                            type="password"
                            autoComplete="off"
                            placeholder={
                                props.savedKey
                                    ? `Saved, ends ${props.savedKey}`
                                    : 'sk-ant-...'
                            }
                            value={form.data.key}
                            onChange={(e) =>
                                form.setData('key', e.target.value)
                            }
                        />
                        <InputError message={form.errors.key} />
                    </div>
                    <div className="grid gap-3 sm:grid-cols-2">
                        <div className="grid gap-1.5">
                            <Label htmlFor="model">Model</Label>
                            <NativeSelect
                                id="model"
                                value={form.data.model}
                                onChange={(e) =>
                                    form.setData('model', e.target.value)
                                }
                            >
                                {Object.entries(props.models).map(
                                    ([id, label]) => (
                                        <option key={id} value={id}>
                                            {label}
                                        </option>
                                    ),
                                )}
                            </NativeSelect>
                        </div>
                        <div className="grid gap-1.5">
                            <Label htmlFor="effort">Effort</Label>
                            <NativeSelect
                                id="effort"
                                value={form.data.effort}
                                onChange={(e) =>
                                    form.setData('effort', e.target.value)
                                }
                            >
                                {props.efforts.map((e) => (
                                    <option key={e} value={e}>
                                        {e}
                                    </option>
                                ))}
                            </NativeSelect>
                        </div>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        <Button
                            onClick={() =>
                                form.put('/settings/agent', {
                                    preserveScroll: true,
                                    onSuccess: () => form.reset('key'),
                                })
                            }
                            disabled={form.processing || !form.isDirty}
                        >
                            {form.processing && <Spinner />} Save
                        </Button>
                        {props.savedKey && (
                            <ConfirmAction
                                trigger={
                                    <Button variant="ghost">Remove key</Button>
                                }
                                title="Remove the workspace key?"
                                description="Lead replies, triggers and embeds stop until you add a key again."
                                confirmLabel="Remove"
                                destructive
                                method="delete"
                                url="/settings/agent/key"
                            />
                        )}
                    </div>
                </div>

                <Heading
                    variant="small"
                    title="API token"
                    description="For your backend: POST /api/v1/runs with Authorization: Bearer <token>."
                />
                {props.newToken && (
                    <div className="space-y-2 rounded-xl border border-amber-500/40 bg-amber-500/5 p-4">
                        <p className="text-sm font-medium">
                            Copy it now: it is shown once
                        </p>
                        <div className="flex items-center gap-2">
                            <code className="min-w-0 flex-1 truncate rounded bg-muted px-2 py-1.5 text-xs">
                                {props.newToken}
                            </code>
                            <Button
                                variant="outline"
                                size="sm"
                                onClick={() =>
                                    void navigator.clipboard
                                        .writeText(props.newToken ?? '')
                                        .then(() =>
                                            toast.success('Token copied'),
                                        )
                                }
                            >
                                <Copy className="size-3.5" /> Copy
                            </Button>
                        </div>
                    </div>
                )}
                <ConfirmAction
                    trigger={
                        <Button variant="outline">
                            {props.hasToken
                                ? 'Make a new token'
                                : 'Make a token'}
                        </Button>
                    }
                    title={
                        props.hasToken
                            ? 'Replace the API token?'
                            : 'Make an API token?'
                    }
                    description={
                        props.hasToken
                            ? 'The old token stops working at once.'
                            : 'Anyone with the token can run tasks on your workspace key. Keep it on your server.'
                    }
                    confirmLabel="Make token"
                    method="post"
                    url="/settings/agent/token"
                />
            </div>
        </>
    );
}
