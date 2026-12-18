<?php

use App\Agent\Engine\Mask;
use App\Agent\Import\OpenApiImporter;
use App\Agent\Leads\ReplyPolicy;
use App\Agent\Llm\Llm;
use App\Agent\Net\HostResolver;
use App\Models\Embed;
use App\Models\LeadSetting;
use App\Models\Run;
use App\Models\User;
use Tests\Support\FakeLlm;
use Tests\Support\FakeResolver;

it('masks keys and tokens', function () {
    $text = 'key sk-ant-api03-abcdefghijklmnop token EAAabcdefghijklmnopqrstuvwxyz shpat_1234567890ab Bearer abcdefghijklmnop';

    expect(Mask::secrets($text))->not->toContain('abcdefghijklmnop')
        ->not->toContain('shpat_1234567890ab')
        ->toContain('sk-ant-••••');
});

it('imports an OpenAPI spec with safe default rules', function () {
    $spec = json_encode([
        'openapi' => '3.0.0',
        'servers' => [['url' => 'https://api.example.com']],
        'paths' => [
            '/patients' => [
                'get' => ['operationId' => 'listPatients', 'summary' => 'List patients'],
                'post' => ['operationId' => 'createPatient', 'requestBody' => ['content' => ['application/json' => ['schema' => ['type' => 'object', 'properties' => ['name' => ['type' => 'string']]]]]]],
            ],
            '/patients/{id}' => [
                'delete' => ['operationId' => 'deletePatient', 'parameters' => [['name' => 'id', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'string']]]],
            ],
        ],
    ]);

    app()->instance(HostResolver::class, new FakeResolver);
    $system = app(OpenApiImporter::class)->import(User::factory()->create(), 'Clinic API', $spec, null, 'Authorization', 'Bearer x');
    $rules = $system->tools()->pluck('rule', 'name');

    expect($system->base_url)->toBe('https://api.example.com')
        ->and($rules->values()->sort()->values()->all())->toBe(['allow', 'ask', 'block'])
        ->and($system->auth_value)->toBe('Bearer x')
        ->and($system->getRawOriginal('auth_value'))->not->toBe('Bearer x');
});

it('decides lead replies by level and kind', function () {
    $s = new LeadSetting(['level' => 'draft', 'rules' => ['greeting' => 'send', 'refund' => 'handoff', 'price' => 'ask']]);
    expect(ReplyPolicy::decide($s, 'greeting'))->toBe('ask')
        ->and(ReplyPolicy::decide($s, 'refund'))->toBe('handoff');

    $s->level = 'safe';
    expect(ReplyPolicy::decide($s, 'greeting'))->toBe('send')->and(ReplyPolicy::decide($s, 'price'))->toBe('ask');

    $s->level = 'full';
    expect(ReplyPolicy::decide($s, 'price'))->toBe('send')->and(ReplyPolicy::decide($s, 'refund'))->toBe('handoff');
});

it('lets only listed sites frame an embed', function () {
    $embed = Embed::query()->create(['user_id' => User::factory()->create()->id, 'public_key' => 'emb_abc123', 'origins' => ['https://shop.example.com']]);

    $this->get("/embed/{$embed->public_key}")->assertOk()
        ->assertHeader('Content-Security-Policy', 'frame-ancestors https://shop.example.com')
        ->assertHeaderMissing('X-Frame-Options');
    $this->get('/embed.js')->assertOk()->assertHeader('Content-Type', 'application/javascript; charset=utf-8');
});

it('keeps embed runs to the visitor that started them', function () {
    $owner = User::factory()->create(['claude_key' => 'sk-ant-owner-key-0000000000000000000']);
    Embed::query()->create(['user_id' => $owner->id, 'public_key' => 'emb_k1', 'origins' => ['https://a.example.com']]);
    app()->instance(Llm::class, new FakeLlm);

    $visitor = str_repeat('a', 32);
    $run = $this->withHeader('X-Agent-Visitor', $visitor)->postJson('/api/embed/emb_k1/runs', ['prompt' => 'Hi'])->assertOk()->json('run');

    $this->withHeader('X-Agent-Visitor', str_repeat('b', 32))->postJson("/api/embed/emb_k1/runs/{$run['id']}/advance")->assertNotFound();
    expect(Run::query()->sole()->key_source)->toBe('embed');
});
