import { router } from '@inertiajs/react';
import {
    CheckCircle2,
    Download,
    FileSpreadsheet,
    TriangleAlert,
    Upload,
} from 'lucide-react';
import { useRef, useState } from 'react';
import type { ChangeEvent, DragEvent } from 'react';
import { NativeSelect } from '@/components/portal/page';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Spinner } from '@/components/ui/spinner';
import { DISCARD, useBeforeUnload } from '@/hooks/use-close-guard';
import { useConfirm } from '@/hooks/use-confirm';
import { cn } from '@/lib/utils';
import { downloadFile, parseCsv, toCsvLine } from './csv';
import type { ImportConfig, ImportField, ImportResult } from './types';

type Parsed = { name: string; headers: string[]; rows: string[][] };

const normalise = (text: string) =>
    text.toLowerCase().replace(/[^a-z0-9]/g, '');

/** Which header column each field reads from, guessed from the names. */
function guessMapping(fields: ImportField[], headers: string[]) {
    const wanted = headers.map(normalise);

    return Object.fromEntries(
        fields.map((field) => {
            const names = [
                field.key,
                field.label,
                ...(field.aliases ?? []),
            ].map(normalise);

            return [field.key, wanted.findIndex((h) => names.includes(h))];
        }),
    ) as Record<string, number>;
}

export function ImportDialog({
    open,
    onOpenChange,
    config,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    config: ImportConfig;
}) {
    const max = config.maxRows ?? 200;
    const input = useRef<HTMLInputElement>(null);
    const [parsed, setParsed] = useState<Parsed | null>(null);
    const [mapping, setMapping] = useState<Record<string, number>>({});
    const [error, setError] = useState<string | null>(null);
    const [dragging, setDragging] = useState(false);
    const [processing, setProcessing] = useState(false);
    const [result, setResult] = useState<ImportResult | null>(null);

    function reset() {
        setParsed(null);
        setMapping({});
        setError(null);
        setResult(null);

        if (input.current) {
            input.current.value = '';
        }
    }

    const { confirm, confirmDialog } = useConfirm();
    const pending = parsed !== null && result === null;

    useBeforeUnload(pending);

    async function close(next: boolean) {
        if (next || processing) {
            return;
        }

        if (pending && !(await confirm(DISCARD))) {
            return;
        }

        onOpenChange(false);
        // Let the closing animation finish before the content changes.
        window.setTimeout(reset, 200);
    }

    async function review() {
        const ok = await confirm({
            title: `Import ${records.length} ${records.length === 1 ? 'row' : 'rows'}?`,
            description: `Each row becomes one of the ${config.noun}. Rows that can't be imported are skipped and listed with the reason.`,
            actionLabel: 'Import',
        });

        if (ok) {
            submit();
        }
    }

    async function read(file: File | undefined) {
        setError(null);

        if (!file) {
            return;
        }

        if (!/\.(csv|txt)$/i.test(file.name) && file.type !== 'text/csv') {
            setError(
                'That is not a CSV file. In Excel or Google Sheets, use File → Save as / Download → CSV.',
            );

            return;
        }

        const [headers = [], ...rows] = parseCsv(await file.text());

        if (headers.length === 0 || rows.length === 0) {
            setError('The file has no rows under its header line.');

            return;
        }

        setParsed({
            name: file.name,
            headers: headers.map((h) => h.trim()),
            rows,
        });
        setMapping(guessMapping(config.fields, headers));
    }

    function template() {
        downloadFile(
            `${config.template}.csv`,
            '﻿' +
                [
                    toCsvLine(config.fields.map((f) => f.key)),
                    toCsvLine(config.fields.map((f) => f.example ?? '')),
                ].join('\r\n') +
                '\r\n',
            'text/csv;charset=utf-8',
        );
    }

    const records =
        parsed?.rows.map((row) =>
            Object.fromEntries(
                config.fields.map((field) => [
                    field.key,
                    mapping[field.key] >= 0
                        ? (row[mapping[field.key]] ?? '').trim()
                        : '',
                ]),
            ),
        ) ?? [];

    const missing = config.fields.filter(
        (field) => field.required && !(mapping[field.key] >= 0),
    );
    const tooMany = records.length > max;

    function submit() {
        setProcessing(true);
        setError(null);

        router.post(
            config.url,
            { rows: records },
            {
                preserveScroll: true,
                onFlash: (flash) => {
                    const data = (flash as { import?: ImportResult }).import;

                    if (data) {
                        setResult(data);
                    }
                },
                onError: (errors) =>
                    setError(
                        Object.values(errors)[0] ??
                            'The import was refused. Check the file and try again.',
                    ),
                onFinish: () => setProcessing(false),
            },
        );
    }

    function onDrop(event: DragEvent) {
        event.preventDefault();
        setDragging(false);
        void read(event.dataTransfer.files[0]);
    }

    return (
        <>
            <Dialog open={open} onOpenChange={(next) => void close(next)}>
                <DialogContent className="sm:max-w-2xl">
                    <DialogHeader>
                        <DialogTitle>Import {config.noun}</DialogTitle>
                        <DialogDescription>
                            {config.description ??
                                `Add ${config.noun} in bulk from a CSV file. Up to ${max} rows at a time.`}
                        </DialogDescription>
                    </DialogHeader>

                    {result ? (
                        <Outcome result={result} noun={config.noun} />
                    ) : !parsed ? (
                        <div className="space-y-4">
                            <label
                                onDragOver={(e) => {
                                    e.preventDefault();
                                    setDragging(true);
                                }}
                                onDragLeave={() => setDragging(false)}
                                onDrop={onDrop}
                                className={cn(
                                    'flex cursor-pointer flex-col items-center gap-2 rounded-xl border-2 border-dashed px-4 py-10 text-center transition-colors hover:border-brand-blue/50 hover:bg-accent/40',
                                    dragging &&
                                        'border-brand-blue bg-accent/60',
                                )}
                            >
                                <Upload
                                    className="size-7 text-muted-foreground"
                                    aria-hidden
                                />
                                <span className="text-sm font-medium">
                                    Drop a CSV file here, or click to choose one
                                </span>
                                <span className="text-xs text-muted-foreground">
                                    Excel and Google Sheets both save as CSV.
                                </span>
                                <input
                                    ref={input}
                                    type="file"
                                    accept=".csv,text/csv"
                                    className="sr-only"
                                    onChange={(
                                        e: ChangeEvent<HTMLInputElement>,
                                    ) => void read(e.target.files?.[0])}
                                />
                            </label>

                            <div className="flex flex-wrap items-center justify-between gap-3 rounded-lg bg-muted/50 px-3 py-2.5 text-xs">
                                <span className="text-muted-foreground">
                                    Columns:{' '}
                                    {config.fields.map((field, index) => (
                                        <span key={field.key}>
                                            {index > 0 && ', '}
                                            <span className="font-medium text-foreground">
                                                {field.key}
                                            </span>
                                            {!field.required && ' (optional)'}
                                        </span>
                                    ))}
                                </span>
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    onClick={template}
                                >
                                    <Download /> Template
                                </Button>
                            </div>
                        </div>
                    ) : (
                        <div className="min-w-0 space-y-4">
                            <div className="flex items-center gap-2 text-sm">
                                <FileSpreadsheet
                                    className="size-4 shrink-0 text-muted-foreground"
                                    aria-hidden
                                />
                                <span className="truncate font-medium">
                                    {parsed.name}
                                </span>
                                <span className="shrink-0 text-muted-foreground tabular-nums">
                                    · {records.length}{' '}
                                    {records.length === 1 ? 'row' : 'rows'}
                                </span>
                                <Button
                                    variant="link"
                                    size="sm"
                                    className="ml-auto h-auto p-0"
                                    onClick={reset}
                                >
                                    Choose another
                                </Button>
                            </div>

                            <div className="grid gap-3 sm:grid-cols-3">
                                {config.fields.map((field) => (
                                    <label
                                        key={field.key}
                                        className="grid gap-1.5"
                                    >
                                        <span className="text-xs font-medium">
                                            {field.label}
                                            {field.required && (
                                                <span className="text-destructive">
                                                    {' '}
                                                    *
                                                </span>
                                            )}
                                        </span>
                                        <NativeSelect
                                            value={mapping[field.key]}
                                            onChange={(e) =>
                                                setMapping({
                                                    ...mapping,
                                                    [field.key]: Number(
                                                        e.target.value,
                                                    ),
                                                })
                                            }
                                            aria-invalid={
                                                field.required &&
                                                !(mapping[field.key] >= 0)
                                            }
                                        >
                                            <option value={-1}>
                                                — Not in file —
                                            </option>
                                            {parsed.headers.map(
                                                (header, index) => (
                                                    <option
                                                        key={index}
                                                        value={index}
                                                    >
                                                        {header ||
                                                            `Column ${index + 1}`}
                                                    </option>
                                                ),
                                            )}
                                        </NativeSelect>
                                    </label>
                                ))}
                            </div>

                            <div className="overflow-x-auto rounded-lg border">
                                <table className="w-full text-xs">
                                    <thead className="bg-muted/50 text-left text-muted-foreground">
                                        <tr>
                                            <th className="px-3 py-2 font-medium">
                                                Row
                                            </th>
                                            {config.fields.map((field) => (
                                                <th
                                                    key={field.key}
                                                    className="px-3 py-2 font-medium"
                                                >
                                                    {field.label}
                                                </th>
                                            ))}
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y">
                                        {records
                                            .slice(0, 5)
                                            .map((record, index) => (
                                                <tr key={index}>
                                                    <td className="px-3 py-1.5 text-muted-foreground tabular-nums">
                                                        {index + 2}
                                                    </td>
                                                    {config.fields.map(
                                                        (field) => (
                                                            <td
                                                                key={field.key}
                                                                className="max-w-48 truncate px-3 py-1.5"
                                                            >
                                                                {record[
                                                                    field.key
                                                                ] || (
                                                                    <span className="text-muted-foreground">
                                                                        —
                                                                    </span>
                                                                )}
                                                            </td>
                                                        ),
                                                    )}
                                                </tr>
                                            ))}
                                    </tbody>
                                </table>
                                {records.length > 5 && (
                                    <p className="border-t px-3 py-1.5 text-xs text-muted-foreground">
                                        …and {records.length - 5} more
                                    </p>
                                )}
                            </div>

                            {missing.length > 0 && (
                                <Notice>
                                    Choose a column for{' '}
                                    {missing.map((f) => f.label).join(', ')}.
                                </Notice>
                            )}
                            {tooMany && (
                                <Notice>
                                    {records.length} rows is more than the {max}{' '}
                                    an import can hold. Split the file into
                                    parts.
                                </Notice>
                            )}
                        </div>
                    )}

                    {error && <Notice>{error}</Notice>}

                    <DialogFooter className="gap-2">
                        {result ? (
                            <>
                                <Button variant="secondary" onClick={reset}>
                                    Import another file
                                </Button>
                                <Button onClick={() => void close(false)}>
                                    Done
                                </Button>
                            </>
                        ) : (
                            <>
                                <Button
                                    variant="secondary"
                                    onClick={() => void close(false)}
                                    disabled={processing}
                                >
                                    Cancel
                                </Button>
                                {parsed && (
                                    <Button
                                        onClick={() => void review()}
                                        disabled={
                                            processing ||
                                            missing.length > 0 ||
                                            tooMany
                                        }
                                    >
                                        {processing && <Spinner />}
                                        Import {records.length}{' '}
                                        {records.length === 1 ? 'row' : 'rows'}
                                    </Button>
                                )}
                            </>
                        )}
                    </DialogFooter>
                </DialogContent>
            </Dialog>
            {confirmDialog}
        </>
    );
}

function Notice({ children }: { children: React.ReactNode }) {
    return (
        <p className="flex items-start gap-2 rounded-lg border border-destructive/25 bg-destructive/5 px-3 py-2 text-xs text-destructive">
            <TriangleAlert className="mt-px size-3.5 shrink-0" aria-hidden />
            <span>{children}</span>
        </p>
    );
}

function Outcome({ result, noun }: { result: ImportResult; noun: string }) {
    return (
        <div className="space-y-3">
            <p className="flex items-center gap-2 text-sm">
                <CheckCircle2
                    className={cn(
                        'size-5',
                        result.created > 0
                            ? 'text-emerald-600 dark:text-emerald-400'
                            : 'text-muted-foreground',
                    )}
                    aria-hidden
                />
                <span>
                    <span className="font-semibold tabular-nums">
                        {result.created}
                    </span>{' '}
                    {result.created === 1 ? noun.replace(/s$/, '') : noun}{' '}
                    imported
                    {result.failed.length > 0 &&
                        `, ${result.failed.length} ${result.failed.length === 1 ? 'row' : 'rows'} skipped`}
                    .
                </span>
            </p>
            {result.failed.length > 0 && (
                <ul className="max-h-60 divide-y overflow-y-auto rounded-lg border text-xs">
                    {result.failed.map((failure) => (
                        <li key={failure.row} className="flex gap-3 px-3 py-2">
                            <span className="w-14 shrink-0 text-muted-foreground tabular-nums">
                                Row {failure.row}
                            </span>
                            <span>{failure.message}</span>
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );
}
