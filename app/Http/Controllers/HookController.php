<?php

namespace App\Http\Controllers;

use App\Agent\Connectors\Shopify;
use App\Agent\Connectors\WhatsApp;
use App\Agent\Leads\LeadResponder;
use App\Jobs\RespondToLead;
use App\Jobs\RunTrigger;
use App\Models\Connector;
use App\Models\Trigger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Incoming webhooks. Each is checked with its sender's signature or secret,
 * answered at once, and handled after the response is sent.
 */
class HookController extends Controller
{
    public function __construct(private LeadResponder $leads) {}

    // Meta's one-time subscription check
    public function whatsappVerify(Request $request, Connector $connector): Response
    {
        abort_unless($connector->kind === 'whatsapp', 404);
        $ok = $request->query('hub_mode') === 'subscribe'
            && hash_equals((string) $connector->secret('verify_token'), (string) $request->query('hub_verify_token'));

        return $ok ? response((string) $request->query('hub_challenge'), 200) : response('Forbidden', 403);
    }

    public function whatsapp(Request $request, Connector $connector): JsonResponse
    {
        abort_unless($connector->kind === 'whatsapp', 404);
        if (! WhatsApp::validSignature($request->getContent(), $request->header('X-Hub-Signature-256'), $connector->secret('app_secret'))) {
            return response()->json(['error' => 'bad signature'], 401);
        }
        foreach (WhatsApp::messages($request->json()->all()) as $m) {
            if ($m['phone_number_id'] !== $connector->secret('phone_number_id')) {
                continue;
            }
            $message = $this->leads->receive($connector->user, 'whatsapp', $m['from'], $m['name'], '+'.$m['from'], $m['text'], $m['id']);
            if ($message && $message->status === 'queued') {
                RespondToLead::dispatchAfterResponse($message->id);
            }
        }

        return response()->json(['ok' => true]);
    }

    // GoHighLevel workflow webhook (new lead); the secret is part of the URL
    public function ghl(Request $request, Connector $connector, string $token): JsonResponse
    {
        abort_unless($connector->kind === 'ghl', 404);
        abort_unless(hash_equals(substr(hash_hmac('sha256', $connector->id, (string) config('app.key')), 0, 32), $token), 404);
        $data = $request->json()->all();
        $phone = (string) ($data['phone'] ?? $data['contact']['phone'] ?? '');
        $name = trim((string) ($data['full_name'] ?? $data['name'] ?? $data['contact']['name'] ?? ''));
        $text = (string) ($data['message'] ?? $data['notes'] ?? 'New lead from GoHighLevel');
        $id = (string) ($data['contact_id'] ?? $data['id'] ?? $phone);
        if ($id === '') {
            return response()->json(['error' => 'no contact'], 422);
        }
        $channel = $phone !== '' && Connector::query()->where('user_id', $connector->user_id)->where('kind', 'whatsapp')->exists() ? 'whatsapp' : 'ghl';
        $externalId = $channel === 'whatsapp' ? (string) preg_replace('/\D+/', '', $phone) : $id;
        $message = $this->leads->receive($connector->user, $channel, $externalId, $name ?: null, $phone ?: null, $text, null, false);
        if ($message && $message->status === 'queued') {
            RespondToLead::dispatchAfterResponse($message->id);
        }

        return response()->json(['ok' => true]);
    }

    public function shopify(Request $request, Connector $connector): JsonResponse
    {
        abort_unless($connector->kind === 'shopify', 404);
        if (! Shopify::validSignature($request->getContent(), $request->header('X-Shopify-Hmac-Sha256'), $connector->secret('api_secret'))) {
            return response()->json(['error' => 'bad signature'], 401);
        }
        $topic = (string) $request->header('X-Shopify-Topic');
        $triggers = Trigger::query()->where('user_id', $connector->user_id)->where('enabled', true)->where('event', "shopify:{$topic}")->get();
        foreach ($triggers as $t) {
            RunTrigger::dispatchAfterResponse($t->id, $request->json()->all());
        }

        return response()->json(['ok' => true, 'triggers' => $triggers->count()]);
    }

    // Generic trigger: body signed with HMAC-SHA256 of the trigger's secret
    public function trigger(Request $request, Trigger $trigger): JsonResponse
    {
        $expected = 'sha256='.hash_hmac('sha256', $request->getContent(), $trigger->secret);
        if (! $trigger->enabled || ! hash_equals($expected, (string) $request->header('X-Agent-Signature'))) {
            return response()->json(['error' => 'bad signature'], 401);
        }
        $ts = (int) $request->header('X-Agent-Timestamp');
        if ($ts && abs(time() - $ts) > 300) {
            return response()->json(['error' => 'too old'], 401);
        }
        RunTrigger::dispatchAfterResponse($trigger->id, $request->json()->all());

        return response()->json(['ok' => true]);
    }
}
