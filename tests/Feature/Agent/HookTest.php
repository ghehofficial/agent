<?php

use App\Jobs\RespondToLead;
use App\Jobs\RunTrigger;
use App\Models\Connector;
use App\Models\Lead;
use App\Models\LeadMessage;
use App\Models\Trigger;
use App\Models\User;
use Illuminate\Support\Facades\Bus;

beforeEach(function () {
    Bus::fake();
    $this->user = User::factory()->create();
    $this->wa = Connector::query()->create([
        'user_id' => $this->user->id, 'kind' => 'whatsapp',
        'secrets' => ['phone_number_id' => '111', 'waba_id' => '222', 'token' => 'EAAtoken', 'app_secret' => 'appsecret', 'verify_token' => 'verify-me'],
    ]);
});

function waPayload(string $text, string $id = 'wamid.1'): array
{
    return ['entry' => [['changes' => [['value' => [
        'metadata' => ['phone_number_id' => '111'],
        'contacts' => [['wa_id' => '639170000000', 'profile' => ['name' => 'Ana']]],
        'messages' => [['from' => '639170000000', 'id' => $id, 'type' => 'text', 'text' => ['body' => $text]]],
    ]]]]]];
}

function waPost($test, Connector $c, array $payload, ?string $secret = 'appsecret')
{
    $body = json_encode($payload);

    return $test->call('POST', "/api/hooks/whatsapp/{$c->id}", [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $body, (string) $secret),
    ], $body);
}

it('answers Meta\'s subscription check only with the right token', function () {
    $this->get("/api/hooks/whatsapp/{$this->wa->id}?hub_mode=subscribe&hub_verify_token=verify-me&hub_challenge=42")->assertOk()->assertSee('42');
    $this->get("/api/hooks/whatsapp/{$this->wa->id}?hub_mode=subscribe&hub_verify_token=nope&hub_challenge=42")->assertForbidden();
});

it('refuses WhatsApp messages with a bad signature', function () {
    waPost($this, $this->wa, waPayload('hi'), 'wrong')->assertUnauthorized();

    expect(Lead::query()->count())->toBe(0);
});

it('stores a signed WhatsApp message and replies after the response', function () {
    waPost($this, $this->wa, waPayload('How much?'))->assertOk();

    $lead = Lead::query()->sole();
    expect($lead->name)->toBe('Ana')->and($lead->last_in_at)->not->toBeNull()
        ->and(LeadMessage::query()->sole()->status)->toBe('queued');
    Bus::assertDispatchedAfterResponse(RespondToLead::class);
});

it('ignores Meta retries of the same message', function () {
    waPost($this, $this->wa, waPayload('hi', 'wamid.same'));
    waPost($this, $this->wa, waPayload('hi', 'wamid.same'));

    expect(LeadMessage::query()->count())->toBe(1);
});

it('opts the lead out on the stop word', function () {
    waPost($this, $this->wa, waPayload('stop'));

    expect(Lead::query()->sole()->opted_out)->toBeTrue();
    Bus::assertNotDispatchedAfterResponse(RespondToLead::class);
});

it('does not open the WhatsApp window for GoHighLevel form leads', function () {
    $ghl = Connector::query()->create(['user_id' => $this->user->id, 'kind' => 'ghl', 'secrets' => ['token' => 'pit-x', 'location_id' => 'L1']]);
    $token = substr(hash_hmac('sha256', $ghl->id, (string) config('app.key')), 0, 32);

    $this->postJson("/api/hooks/ghl/{$ghl->id}/wrongtoken", ['phone' => '+63 917 000 0001'])->assertNotFound();
    $this->postJson("/api/hooks/ghl/{$ghl->id}/{$token}", ['phone' => '+63 917 000 0001', 'full_name' => 'Ben', 'message' => 'Hi'])->assertOk();

    expect(Lead::query()->sole()->last_in_at)->toBeNull();
});

it('checks Shopify signatures', function () {
    $shop = Connector::query()->create(['user_id' => $this->user->id, 'kind' => 'shopify', 'secrets' => ['shop' => 's.myshopify.com', 'token' => 'shpat_x', 'api_secret' => 'shh']]);
    $body = '{"id":1}';

    $this->call('POST', "/api/hooks/shopify/{$shop->id}", [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_SHOPIFY_HMAC_SHA256' => 'bad'], $body)->assertUnauthorized();
    $this->call('POST', "/api/hooks/shopify/{$shop->id}", [], [], [], [
        'CONTENT_TYPE' => 'application/json', 'HTTP_X_SHOPIFY_TOPIC' => 'orders/create',
        'HTTP_X_SHOPIFY_HMAC_SHA256' => base64_encode(hash_hmac('sha256', $body, 'shh', true)),
    ], $body)->assertOk();
});

it('runs a trigger only with a valid signature', function () {
    $trigger = Trigger::query()->create(['user_id' => $this->user->id, 'name' => 'T', 'event' => 'order.created', 'task' => 'Check', 'secret' => 'whsec_abc']);
    $body = '{"order":1}';
    $send = fn (string $sig, array $extra = []) => $this->call('POST', "/api/hooks/trigger/{$trigger->id}", [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_AGENT_SIGNATURE' => $sig] + $extra, $body);
    $good = 'sha256='.hash_hmac('sha256', $body, 'whsec_abc');

    $send('sha256=bad')->assertUnauthorized();
    $send($good, ['HTTP_X_AGENT_TIMESTAMP' => (string) (time() - 3600)])->assertUnauthorized();
    Bus::assertNotDispatchedAfterResponse(RunTrigger::class);

    $send($good)->assertOk();
    Bus::assertDispatchedAfterResponse(RunTrigger::class);
});
