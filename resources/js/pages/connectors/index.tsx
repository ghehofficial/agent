import { Head, Link, router, useForm } from '@inertiajs/react';
import {
    Copy,
    FileSpreadsheet,
    MessageCircle,
    ShoppingBag,
    Users,
} from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import { Drawer } from '@/components/agent/drawer';
import { GuidePlayer } from '@/components/agent/guide-player';
import type { GuideStep } from '@/components/agent/guide-player';
import InputError from '@/components/input-error';
import { ConfirmAction } from '@/components/portal/confirm-action';
import {
    PageHeader,
    PageShell,
    Pill,
    Textarea,
} from '@/components/portal/page';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { timeAgo } from '@/lib/agent';

type Kind = 'whatsapp' | 'ghl' | 'sheets' | 'shopify';

type Card = {
    kind: Kind;
    label: string;
    fields: {
        key: string;
        label: string;
        secret: boolean;
        value: string | null;
    }[];
    settings: Record<string, string>;
    settingKeys: string[];
    status: 'none' | 'new' | 'ok' | 'error';
    error: string | null;
    verified_at: string | null;
    webhook: string | null;
    verify_token: string | null;
    service_email: string | null;
};

const ICONS = {
    whatsapp: MessageCircle,
    ghl: Users,
    sheets: FileSpreadsheet,
    shopify: ShoppingBag,
};

const BLURB: Record<Kind, string> = {
    whatsapp: 'Reply to customers who message your WhatsApp number.',
    ghl: 'Save leads as contacts, notes and opportunities in GoHighLevel.',
    sheets: 'Add each lead as a row in your Google Sheet.',
    shopify:
        'Look up orders, products and customers; follow up abandoned carts.',
};

const SETTING_LABELS: Record<string, string> = {
    pipeline_id: 'Pipeline ID (optional)',
    stage_id: 'Stage ID (optional)',
    spreadsheet_id: 'Spreadsheet ID (from its link)',
    sheet_name: 'Sheet (tab) name',
};

const GUIDES: Record<Kind, GuideStep[]> = {
    whatsapp: [
        {
            title: 'Create a Meta app',
            body: 'At developers.facebook.com, create an app of type Business and add the WhatsApp product. It uses your own Meta account, not ours.',
        },
        {
            title: 'Copy the two IDs',
            body: 'In WhatsApp > API Setup, copy the Phone number ID and the WhatsApp Business Account ID into the fields below.',
        },
        {
            title: 'Make a permanent token',
            body: 'In Business settings > System users, add a system user, assign your app, and generate a token with whatsapp_business_messaging and whatsapp_business_management.',
        },
        {
            title: 'Copy the app secret',
            body: 'In App settings > Basic, copy the App secret. It lets us check that messages really come from Meta.',
        },
        {
            title: 'Point Meta here',
            body: 'Save, then in WhatsApp > Configuration paste the Callback URL and Verify token shown below, and subscribe to the messages field.',
        },
        {
            title: 'Test it',
            body: 'Press Test, then message your number from your phone. Meta may limit how many new conversations an unverified business can start; replies to customers who message first work.',
        },
    ],
    ghl: [
        {
            title: 'Make a private integration',
            body: 'In GoHighLevel, open Settings > Private Integrations and create one with contacts and opportunities read/write access.',
        },
        {
            title: 'Copy the token',
            body: 'Copy the token into Private integration token below.',
        },
        {
            title: 'Copy the location ID',
            body: 'Your sub-account (location) ID is in Settings > Business Profile, or in the address bar after /location/.',
        },
        {
            title: 'Choose a pipeline (optional)',
            body: 'To open an opportunity for each lead, add the pipeline and stage IDs.',
        },
        {
            title: 'Send new leads here (optional)',
            body: 'In Automation, add a workflow with a Webhook action pointing to the URL shown below, so form leads get a reply too.',
        },
    ],
    sheets: [
        {
            title: 'Turn on the Sheets API',
            body: 'In console.cloud.google.com, create or pick a project and enable the Google Sheets API.',
        },
        {
            title: 'Create a service account',
            body: 'In IAM & Admin > Service accounts, create one, then add a JSON key and download it.',
        },
        {
            title: 'Paste the key',
            body: 'Open the JSON file and paste all of it into the field below.',
        },
        {
            title: 'Share your sheet',
            body: 'Share the spreadsheet with the service account email (shown after saving) as Editor.',
        },
        {
            title: 'Say which sheet',
            body: 'Paste the spreadsheet ID from its link (between /d/ and /edit) and the tab name, then press Test.',
        },
    ],
    shopify: [
        {
            title: 'Create a custom app',
            body: 'In your Shopify admin, open Settings > Apps and create a custom app for your own store (Develop apps or the Dev Dashboard).',
        },
        {
            title: 'Give it access',
            body: 'Allow read_orders, read_products, read_customers and write_customers in the Admin API scopes.',
        },
        {
            title: 'Install and copy',
            body: 'Install the app, then copy the Admin API access token and the API secret key.',
        },
        {
            title: 'Your store address',
            body: 'Enter yourstore.myshopify.com, save, and press Test.',
        },
        {
            title: 'Webhooks (optional)',
            body: 'To run a task on a Shopify event, add a webhook to the URL shown below, then add a Trigger with an event like shopify:orders/create.',
        },
    ],
};

function copy(text: string) {
    void navigator.clipboard
        .writeText(text)
        .then(() => toast.success('Copied'));
}

function CopyRow({ label, value }: { label: string; value: string }) {
    return (
        <div className="grid gap-1">
            <span className="text-xs text-muted-foreground">{label}</span>
            <div className="flex items-center gap-2">
                <code className="min-w-0 flex-1 truncate rounded bg-muted px-2 py-1.5 text-xs">
                    {value}
                </code>
                <Button
                    variant="outline"
                    size="icon"
                    className="size-8"
                    onClick={() => copy(value)}
                    aria-label={`Copy ${label}`}
                >
                    <Copy className="size-3.5" />
                </Button>
            </div>
        </div>
    );
}

function SetupDrawer({ card, onClose }: { card: Card; onClose: () => void }) {
    const form = useForm({
        secrets: Object.fromEntries(
            card.fields.map((f) => [f.key, f.value ?? '']),
        ) as Record<string, string>,
        settings: Object.fromEntries(
            card.settingKeys.map((k) => [k, card.settings[k] ?? '']),
        ) as Record<string, string>,
    });
    const [testing, setTesting] = useState(false);
    const errors = form.errors as Record<string, string>;

    function save() {
        form.put(`/connectors/${card.kind}`, {
            preserveScroll: true,
            onSuccess: () => form.setDefaults(),
        });
    }

    function test() {
        setTesting(true);
        router.post(
            `/connectors/${card.kind}/test`,
            {},
            { preserveScroll: true, onFinish: () => setTesting(false) },
        );
    }

    return (
        <Drawer
            open
            onClose={onClose}
            dirty={form.isDirty}
            wide
            title={`Set up ${card.label}`}
            description="Use keys from your own account. They are stored encrypted and never shown again."
            footer={
                <>
                    {card.status !== 'none' && (
                        <ConfirmAction
                            trigger={
                                <Button
                                    variant="ghost"
                                    className="mr-auto text-destructive"
                                >
                                    Disconnect
                                </Button>
                            }
                            title={`Disconnect ${card.label}?`}
                            description="Saved keys are deleted. The agent stops using it right away."
                            confirmLabel="Disconnect"
                            destructive
                            method="delete"
                            url={`/connectors/${card.kind}`}
                        />
                    )}
                    {card.status !== 'none' && (
                        <Button
                            variant="outline"
                            onClick={test}
                            disabled={testing || form.isDirty}
                        >
                            {testing && <Spinner />} Test
                        </Button>
                    )}
                    <Button
                        onClick={save}
                        disabled={form.processing || !form.isDirty}
                    >
                        {form.processing && <Spinner />} Save
                    </Button>
                </>
            }
        >
            <div className="grid gap-5">
                <GuidePlayer steps={GUIDES[card.kind]} />
                {card.status === 'error' && card.error && (
                    <p className="rounded-lg border border-destructive/40 bg-destructive/5 p-3 text-xs">
                        {card.error}
                    </p>
                )}
                <div className="grid gap-3">
                    {card.fields.map((f) => (
                        <div key={f.key} className="grid gap-1.5">
                            <Label htmlFor={`f-${f.key}`}>{f.label}</Label>
                            {f.key === 'service_account' ? (
                                <Textarea
                                    id={`f-${f.key}`}
                                    rows={4}
                                    className="font-mono text-xs"
                                    value={form.data.secrets[f.key]}
                                    onFocus={() =>
                                        form.data.secrets[f.key].startsWith(
                                            '••••',
                                        ) &&
                                        form.setData('secrets', {
                                            ...form.data.secrets,
                                            [f.key]: '',
                                        })
                                    }
                                    onChange={(e) =>
                                        form.setData('secrets', {
                                            ...form.data.secrets,
                                            [f.key]: e.target.value,
                                        })
                                    }
                                />
                            ) : (
                                <Input
                                    id={`f-${f.key}`}
                                    type={f.secret ? 'password' : 'text'}
                                    autoComplete="off"
                                    value={form.data.secrets[f.key]}
                                    onFocus={() =>
                                        form.data.secrets[f.key].startsWith(
                                            '••••',
                                        ) &&
                                        form.setData('secrets', {
                                            ...form.data.secrets,
                                            [f.key]: '',
                                        })
                                    }
                                    onChange={(e) =>
                                        form.setData('secrets', {
                                            ...form.data.secrets,
                                            [f.key]: e.target.value,
                                        })
                                    }
                                />
                            )}
                            <InputError message={errors[`secrets.${f.key}`]} />
                        </div>
                    ))}
                    {card.settingKeys.map((k) => (
                        <div key={k} className="grid gap-1.5">
                            <Label htmlFor={`s-${k}`}>
                                {SETTING_LABELS[k] ?? k}
                            </Label>
                            <Input
                                id={`s-${k}`}
                                value={form.data.settings[k]}
                                onChange={(e) =>
                                    form.setData('settings', {
                                        ...form.data.settings,
                                        [k]: e.target.value,
                                    })
                                }
                            />
                            <InputError message={errors[`settings.${k}`]} />
                        </div>
                    ))}
                </div>
                {(card.webhook || card.verify_token || card.service_email) && (
                    <div className="grid gap-3 rounded-xl border p-4">
                        {card.webhook && (
                            <CopyRow
                                label={
                                    card.kind === 'whatsapp'
                                        ? 'Callback URL'
                                        : 'Webhook URL'
                                }
                                value={card.webhook}
                            />
                        )}
                        {card.verify_token && (
                            <CopyRow
                                label="Verify token"
                                value={card.verify_token}
                            />
                        )}
                        {card.service_email && (
                            <CopyRow
                                label="Share your sheet with"
                                value={card.service_email}
                            />
                        )}
                    </div>
                )}
            </div>
        </Drawer>
    );
}

export default function ConnectorsIndex({
    connectors,
}: {
    connectors: Card[];
}) {
    const [open, setOpen] = useState<Kind | null>(null);
    const card = connectors.find((c) => c.kind === open) ?? null;

    return (
        <>
            <Head title="Connect" />
            <PageShell>
                <PageHeader
                    title="Connect"
                    description="Bring your own accounts. Each business uses its own WhatsApp, CRM, Google and Shopify keys."
                    actions={
                        <Button asChild variant="outline">
                            <Link href="/connect">Your own API or MCP</Link>
                        </Button>
                    }
                />
                <div className="grid gap-3 sm:grid-cols-2">
                    {connectors.map((c) => {
                        const Icon = ICONS[c.kind];

                        return (
                            <div
                                key={c.kind}
                                className="flex flex-col gap-3 rounded-xl border bg-card p-4"
                            >
                                <div className="flex items-start justify-between gap-2">
                                    <div className="flex items-center gap-2">
                                        <span className="flex size-9 items-center justify-center rounded-lg bg-muted">
                                            <Icon className="size-4" />
                                        </span>
                                        <span className="text-sm font-semibold">
                                            {c.label}
                                        </span>
                                    </div>
                                    {c.status === 'ok' ? (
                                        <Pill tone="green">Connected</Pill>
                                    ) : c.status === 'error' ? (
                                        <Pill tone="red">Needs attention</Pill>
                                    ) : c.status === 'new' ? (
                                        <Pill tone="amber">Not tested</Pill>
                                    ) : (
                                        <Pill>Not set up</Pill>
                                    )}
                                </div>
                                <p className="text-sm text-muted-foreground">
                                    {BLURB[c.kind]}
                                </p>
                                <div className="mt-auto flex items-center justify-between gap-2">
                                    <span className="text-xs text-muted-foreground">
                                        {c.verified_at
                                            ? `Checked ${timeAgo(c.verified_at)}`
                                            : ''}
                                    </span>
                                    <Button
                                        size="sm"
                                        variant={
                                            c.status === 'none'
                                                ? 'default'
                                                : 'outline'
                                        }
                                        onClick={() => setOpen(c.kind)}
                                    >
                                        {c.status === 'none'
                                            ? 'Set up'
                                            : 'Manage'}
                                    </Button>
                                </div>
                            </div>
                        );
                    })}
                </div>
                <p className="text-xs text-muted-foreground">
                    WhatsApp replies follow your{' '}
                    <Link href="/leads/rules" className="underline">
                        lead rules
                    </Link>
                    . Google Sheets, GoHighLevel and Shopify can also be picked
                    for any task on the home page.
                </p>
            </PageShell>
            {card && (
                <SetupDrawer
                    key={card.kind}
                    card={card}
                    onClose={() => setOpen(null)}
                />
            )}
        </>
    );
}
