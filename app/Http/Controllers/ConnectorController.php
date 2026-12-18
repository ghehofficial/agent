<?php

namespace App\Http\Controllers;

use App\Agent\Connectors\Ghl;
use App\Agent\Connectors\Sheets;
use App\Agent\Connectors\Shopify;
use App\Agent\Connectors\WhatsApp;
use App\Agent\Engine\Mask;
use App\Agent\Tools\ConnectorTools;
use App\Models\Connector;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

// Ready-made connectors: each business pastes keys from its own accounts
class ConnectorController extends Controller
{
    private const SETTINGS = [
        'whatsapp' => [],
        'ghl' => ['pipeline_id', 'stage_id'],
        'sheets' => ['spreadsheet_id', 'sheet_name'],
        'shopify' => [],
    ];

    public function index(Request $request): Response
    {
        $have = Connector::query()->where('user_id', $request->user()->id)->get()->keyBy('kind');

        return Inertia::render('connectors/index', [
            'connectors' => collect(Connector::KINDS)->map(function (string $kind) use ($have) {
                $c = $have->get($kind);

                return [
                    'kind' => $kind,
                    'label' => ConnectorTools::LABELS[$kind],
                    'fields' => collect(self::fields($kind))->map(fn ($label, $key) => [
                        'key' => $key, 'label' => $label,
                        'secret' => ! in_array($key, ['phone_number_id', 'waba_id', 'location_id', 'shop'], true),
                        'value' => $c ? (in_array($key, ['phone_number_id', 'waba_id', 'location_id', 'shop'], true) ? $c->secret($key) : ($c->secret($key) ? '•••• saved' : null)) : null,
                    ])->values(),
                    'settings' => $c?->settings ?? (object) [],
                    'settingKeys' => self::SETTINGS[$kind],
                    'status' => $c?->status ?? 'none',
                    'error' => $c?->last_error,
                    'verified_at' => $c?->verified_at?->toIso8601String(),
                    'webhook' => $c ? self::webhook($c) : null,
                    'verify_token' => $c && $kind === 'whatsapp' ? $c->secret('verify_token') : null,
                    'service_email' => $c && $kind === 'sheets' ? Sheets::serviceEmail($c) : null,
                ];
            })->values(),
        ]);
    }

    public function save(Request $request, string $kind): RedirectResponse
    {
        abort_unless(in_array($kind, Connector::KINDS, true), 404);
        $rules = collect(self::fields($kind))->mapWithKeys(fn ($l, $k) => ["secrets.$k" => ['nullable', 'string', 'max:'.($k === 'service_account' ? 6000 : 1000)]])->all();
        foreach (self::SETTINGS[$kind] as $k) {
            $rules["settings.$k"] = ['nullable', 'string', 'max:200'];
        }
        $data = $request->validate($rules);

        $connector = Connector::query()->firstOrNew(['user_id' => $request->user()->id, 'kind' => $kind]);
        $secrets = $connector->exists ? $connector->secrets : [];
        foreach ($data['secrets'] ?? [] as $k => $v) {
            if (is_string($v) && trim($v) !== '' && ! str_starts_with($v, '••••')) {
                $secrets[$k] = trim($v);
            }
        }
        if ($kind === 'whatsapp' && empty($secrets['verify_token'])) {
            $secrets['verify_token'] = Str::random(24);
        }
        $connector->fill([
            'secrets' => $secrets,
            'settings' => array_filter($data['settings'] ?? [], fn ($v) => $v !== null && $v !== ''),
            'status' => 'new', 'last_error' => null,
        ])->save();
        Cache::forget("sheets.token.{$connector->id}");

        return back()->with('success', ConnectorTools::LABELS[$kind].' saved. Send a test to check it.');
    }

    public function test(Request $request, string $kind, WhatsApp $wa, Ghl $ghl, Sheets $sheets, Shopify $shopify): RedirectResponse
    {
        $c = Connector::query()->where('user_id', $request->user()->id)->where('kind', $kind)->firstOrFail();
        try {
            $name = match ($kind) {
                'whatsapp' => $wa->test($c), 'ghl' => $ghl->test($c),
                'sheets' => $sheets->test($c), 'shopify' => $shopify->test($c),
            };
            $c->update(['status' => 'ok', 'last_error' => null, 'verified_at' => now()]);

            return back()->with('success', "Connected: {$name}");
        } catch (Throwable $e) {
            $c->update(['status' => 'error', 'last_error' => Mask::secrets(Str::limit($e->getMessage(), 300))]);

            return back()->with('error', Mask::secrets(Str::limit($e->getMessage(), 300)));
        }
    }

    public function destroy(Request $request, string $kind): RedirectResponse
    {
        Connector::query()->where('user_id', $request->user()->id)->where('kind', $kind)->delete();

        return back()->with('success', 'Disconnected.');
    }

    /** @return array<string, string> */
    public static function fields(string $kind): array
    {
        return match ($kind) {
            'whatsapp' => WhatsApp::FIELDS, 'ghl' => Ghl::FIELDS,
            'sheets' => Sheets::FIELDS, 'shopify' => Shopify::FIELDS, default => [],
        };
    }

    public static function webhook(Connector $c): ?string
    {
        return match ($c->kind) {
            'whatsapp' => url("/api/hooks/whatsapp/{$c->id}"),
            'shopify' => url("/api/hooks/shopify/{$c->id}"),
            'ghl' => url("/api/hooks/ghl/{$c->id}/".substr(hash_hmac('sha256', $c->id, (string) config('app.key')), 0, 32)),
            default => null,
        };
    }
}
