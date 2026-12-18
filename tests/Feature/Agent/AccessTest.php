<?php

use App\Agent\Llm\Llm;
use App\Agent\Samples\SampleSystems;
use App\Models\Run;
use App\Models\Setting;
use App\Models\System;
use App\Models\Trigger;
use App\Models\User;
use Tests\Support\FakeLlm;

beforeEach(function () {
    SampleSystems::install();
    config(['agent.demo_key' => 'sk-ant-demo-key-for-tests-000000000000', 'agent.turnstile.secret' => null]);
    app()->instance(Llm::class, new FakeLlm);
});

it('shows the home page to guests', function () {
    $this->get('/')->assertOk()->assertInertia(fn ($p) => $p->component('home')->has('tasks', 5));
});

it('lets a guest start a demo run on sample systems', function () {
    $this->post('/runs', ['task' => 'clinic'])->assertRedirect();

    $run = Run::query()->sole();
    expect($run->key_source)->toBe('demo')->and($run->user_id)->toBeNull()->and($run->visitor)->not->toBeNull();
    $this->get("/runs/{$run->id}")->assertOk();
});

it('hides a run from other visitors', function () {
    $this->post('/runs', ['task' => 'clinic']);
    $run = Run::query()->sole();

    $this->flushSession();
    $this->get("/runs/{$run->id}")->assertNotFound();
    $this->postJson("/runs/{$run->id}/advance")->assertNotFound();
});

it('caps free demo runs per visitor', function () {
    config(['agent.demo_runs_per_day' => 2]);

    $this->post('/runs', ['task' => 'clinic'])->assertRedirect();
    $this->post('/runs', ['task' => 'fleet'])->assertRedirect();
    $this->post('/runs', ['task' => 'shop'])->assertSessionHasErrors('key');

    expect(Run::query()->count())->toBe(2);
});

it('needs the visitor\'s own key for their own systems', function () {
    $user = User::factory()->create();
    $system = System::query()->create(['user_id' => $user->id, 'kind' => 'openapi', 'slug' => 'mine', 'name' => 'Mine']);

    $this->actingAs($user)->post('/runs', ['task' => 'chat', 'prompt' => 'Do it', 'picks' => [(string) $system->id]])
        ->assertSessionHasErrors('key');
});

it('uses the visitor\'s own key without storing it', function () {
    $key = 'sk-ant-api03-'.str_repeat('a', 40);
    $this->withHeader('X-Claude-Key', $key)->post('/runs', ['task' => 'clinic'])->assertRedirect();

    $run = Run::query()->sole();
    expect($run->key_source)->toBe('own')
        ->and(json_encode($run->toArray()))->not->toContain($key);
});

it('checks Turnstile before spending demo runs', function () {
    config(['agent.turnstile.secret' => 'secret']);

    $this->post('/runs', ['task' => 'clinic'])->assertSessionHasErrors('turnstile');
    expect(Run::query()->count())->toBe(0);
});

it('keeps workspace pages for signed-in accounts', function (string $url) {
    $this->get($url)->assertRedirect('/login');
})->with(['/runs', '/connect', '/connectors', '/leads', '/audit', '/embeds', '/triggers', '/settings/agent']);

it('opens every workspace page for an account', function (string $url, string $page) {
    $this->actingAs(User::factory()->create())->get($url)->assertOk()->assertInertia(fn ($p) => $p->component($page));
})->with([
    ['/runs', 'runs/index'], ['/connect', 'connect/index'], ['/connectors', 'connectors/index'],
    ['/leads', 'leads/index'], ['/leads/rules', 'leads/rules'], ['/audit', 'audit/index'],
    ['/embeds', 'embed/index'], ['/triggers', 'triggers/index'], ['/settings/agent', 'settings/agent'], ['/docs', 'docs'],
]);

it('keeps one account out of another\'s systems', function () {
    $owner = User::factory()->create();
    $system = System::query()->create(['user_id' => $owner->id, 'kind' => 'openapi', 'slug' => 's', 'name' => 'S']);

    $this->actingAs(User::factory()->create())->get("/connect/{$system->id}")->assertNotFound();
    $this->delete("/connect/{$system->id}")->assertNotFound();
});

it('limits admin to admins', function () {
    $this->actingAs(User::factory()->create())->get('/admin')->assertNotFound();
    $this->actingAs(User::factory()->create(['is_admin' => true]))->get('/admin')->assertOk();
});

it('pauses everything but admin with the off switch', function () {
    $trigger = Trigger::query()->create(['user_id' => User::factory()->create()->id, 'name' => 'T', 'event' => 'e', 'task' => 't', 'secret' => 's']);
    Setting::put('enabled', false);

    $this->get('/')->assertStatus(503);
    $this->postJson("/api/hooks/trigger/{$trigger->id}")->assertStatus(503);
    $this->actingAs(User::factory()->create(['is_admin' => true]))->get('/')->assertOk();
});

it('sets security headers and refuses framing', function () {
    $this->get('/')->assertHeader('X-Frame-Options', 'DENY')->assertHeader('X-Content-Type-Options', 'nosniff');
});

it('refuses a bad API token', function () {
    $this->postJson('/api/v1/runs', ['task' => 'x'])->assertUnauthorized();
    $this->withToken('agt_wrong')->getJson('/api/v1/runs/01ARZ3NDEKTSV4RRFFQ69G5FAV')->assertUnauthorized();
});
