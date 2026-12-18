import { Pencil, ShieldAlert } from 'lucide-react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import { Textarea } from '@/components/portal/page';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import type { JsonSchema, PendingCall } from '@/types';

type Decision = (
    id: string,
    action: 'approve' | 'skip',
    input?: Record<string, unknown>,
) => Promise<void>;

function display(value: unknown): string {
    if (value === null || value === undefined) {
        return '';
    }

    return typeof value === 'string' ? value : JSON.stringify(value);
}

// One tool call waiting for a person: read it, edit it, approve or skip
export function ApprovalCard({
    call,
    onDecide,
    allowEdit = true,
}: {
    call: PendingCall;
    onDecide: Decision;
    allowEdit?: boolean;
}) {
    const [editing, setEditing] = useState(false);
    const [busy, setBusy] = useState<'approve' | 'skip' | null>(null);
    const [values, setValues] = useState<Record<string, string>>(() =>
        Object.fromEntries(
            Object.entries(call.input).map(([k, v]) => [k, display(v)]),
        ),
    );
    const [error, setError] = useState<string | null>(null);
    const props: Record<string, JsonSchema> = call.schema?.properties ?? {};
    const keys = Array.from(
        new Set([...Object.keys(props), ...Object.keys(call.input)]),
    );

    function edited(): Record<string, unknown> | null {
        const out: Record<string, unknown> = {};

        for (const key of keys) {
            const raw = values[key] ?? '';
            const type = props[key]?.type;

            if (raw === '' && !call.schema?.required?.includes(key)) {
                continue;
            }

            if (type === 'number' || type === 'integer') {
                const n = Number(raw);

                if (Number.isNaN(n)) {
                    setError(`${key} must be a number.`);

                    return null;
                }

                out[key] = n;
            } else if (type === 'boolean') {
                out[key] = raw === 'true';
            } else if (type === 'object' || type === 'array') {
                try {
                    out[key] = JSON.parse(
                        raw || (type === 'array' ? '[]' : '{}'),
                    );
                } catch {
                    setError(`${key} must be valid JSON.`);

                    return null;
                }
            } else {
                out[key] = raw;
            }
        }

        return out;
    }

    async function decide(action: 'approve' | 'skip') {
        setError(null);
        let input: Record<string, unknown> | undefined;

        if (action === 'approve' && editing) {
            const result = edited();

            if (!result) {
                return;
            }

            input = result;
        }

        setBusy(action);

        try {
            await onDecide(call.id, action, input);
        } catch (e) {
            setError(e instanceof Error ? e.message : 'Could not save.');
        } finally {
            setBusy(null);
        }
    }

    return (
        <div className="space-y-3 rounded-xl border border-amber-500/40 bg-amber-500/5 p-4">
            <div className="flex items-start gap-2">
                <ShieldAlert className="mt-0.5 size-4 shrink-0 text-amber-600" />
                <div className="min-w-0">
                    <p className="text-sm font-medium">{call.label}</p>
                    <p className="text-xs text-muted-foreground">
                        {call.system} wants to do this. Check it first.
                    </p>
                </div>
            </div>
            <dl className="grid gap-2">
                {keys.map((key) => (
                    <div key={key} className="grid gap-1">
                        {editing ? (
                            <>
                                <Label
                                    htmlFor={`${call.id}-${key}`}
                                    className="text-xs"
                                >
                                    {key}
                                </Label>
                                {(values[key] ?? '').length > 60 ? (
                                    <Textarea
                                        id={`${call.id}-${key}`}
                                        rows={3}
                                        value={values[key] ?? ''}
                                        onChange={(e) =>
                                            setValues((v) => ({
                                                ...v,
                                                [key]: e.target.value,
                                            }))
                                        }
                                    />
                                ) : (
                                    <Input
                                        id={`${call.id}-${key}`}
                                        value={values[key] ?? ''}
                                        onChange={(e) =>
                                            setValues((v) => ({
                                                ...v,
                                                [key]: e.target.value,
                                            }))
                                        }
                                    />
                                )}
                            </>
                        ) : (
                            <>
                                <dt className="text-xs text-muted-foreground">
                                    {key}
                                </dt>
                                <dd className="text-sm break-words whitespace-pre-wrap">
                                    {display(call.input[key]) || '—'}
                                </dd>
                            </>
                        )}
                    </div>
                ))}
            </dl>
            <InputError message={error ?? undefined} />
            <div className="flex flex-wrap justify-end gap-2">
                <Button
                    variant="ghost"
                    size="sm"
                    onClick={() => decide('skip')}
                    disabled={busy !== null}
                >
                    {busy === 'skip' && <Spinner />} Skip
                </Button>
                {allowEdit && !editing && (
                    <Button
                        variant="outline"
                        size="sm"
                        onClick={() => setEditing(true)}
                        disabled={busy !== null}
                    >
                        <Pencil className="size-3.5" /> Edit
                    </Button>
                )}
                <Button
                    size="sm"
                    onClick={() => decide('approve')}
                    disabled={busy !== null}
                >
                    {busy === 'approve' && <Spinner />}
                    {editing ? 'Approve with changes' : 'Approve'}
                </Button>
            </div>
        </div>
    );
}
