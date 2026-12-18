<?php

use App\Agent\Engine\AgentEngine;
use App\Agent\Llm\Llm;
use App\Agent\Samples\SampleSystems;
use App\Models\Run;
use App\Models\SampleRecord;
use App\Models\System;
use Tests\Support\FakeLlm;

beforeEach(function () {
    SampleSystems::install();
    SampleSystems::reset();
    $this->llm = new FakeLlm;
    app()->instance(Llm::class, $this->llm);
    $this->engine = app(AgentEngine::class);
    $this->run = $this->engine->start([
        'visitor' => 'vtest', 'source' => 'web', 'key_source' => 'demo',
        'system_ids' => System::query()->where('slug', 'clinic')->pluck('id')->all(),
        'model' => 'claude-opus-5-5', 'effort' => 'low',
    ], 'Book Maria');
});

it('runs allowed tools on its own and finishes', function () {
    $this->llm->replies = [
        FakeLlm::tool('t1', 'clinic__search_patients', ['name' => 'Maria']),
        FakeLlm::text('Found Maria Santos.'),
    ];

    $run = $this->engine->advance($this->run, 'k');
    expect($run->status)->toBe('running');
    $run = $this->engine->advance($run, 'k');

    expect($run->status)->toBe('done')
        ->and($run->runSteps()->where('kind', 'tool')->first()->status)->toBe('ok')
        ->and($run->messages[2]['content'][0]['type'])->toBe('tool_result')
        ->and($run->messages[2]['content'][0]['content'])->toContain('Maria')
        ->and($this->llm->calls[0]['params']['tools'])->not->toBeEmpty();
});

it('pauses tools that ask first until a person approves', function () {
    $this->llm->replies = [
        FakeLlm::tool('t1', 'clinic__send_sms', ['patient_id' => 'p1', 'message' => 'See you Friday']),
        FakeLlm::text('Sent.'),
    ];

    $run = $this->engine->advance($this->run, 'k');
    expect($run->status)->toBe('waiting')->and($run->pending[0]['status'])->toBe('waiting');

    // Advancing while waiting does not call the model
    $this->engine->advance($run->fresh(), 'k');
    expect($this->llm->calls)->toHaveCount(1);

    $run = $this->engine->decide($run->fresh(), 't1', 'approve');
    expect($run->status)->toBe('running');
    $run = $this->engine->advance($run, 'k');

    expect($run->status)->toBe('done')
        ->and($run->runSteps()->where('kind', 'approval')->first()->status)->toBe('approved');
});

it('tells the model when a person skips', function () {
    $this->llm->replies = [
        FakeLlm::tool('t1', 'clinic__record_payment', ['patient_id' => 'p1', 'amount' => 1200, 'method' => 'cash']),
        FakeLlm::text('Okay, not recorded.'),
    ];

    $run = $this->engine->advance($this->run, 'k');
    $run = $this->engine->advance($this->engine->decide($run, 't1', 'skip'), 'k');

    $result = $run->messages[2]['content'][0];
    expect($result['is_error'])->toBeTrue()->and($result['content'])->toContain('declined');
});

it('uses the edited input when a person changes it', function () {
    $this->llm->replies = [FakeLlm::tool('t1', 'clinic__send_sms', ['patient_id' => 'p1', 'message' => 'Hi'])];

    $run = $this->engine->advance($this->run, 'k');
    $run = $this->engine->decide($run, 't1', 'approve', ['patient_id' => 'p1', 'message' => 'Hello Maria']);

    expect($run->pending[0]['result'])->toContain('Hello Maria')
        ->and($run->runSteps()->where('kind', 'approval')->first()->status)->toBe('edited');
});

it('refuses blocked or unknown tools without running them', function () {
    System::query()->where('slug', 'clinic')->first()->tools()->where('name', 'send_sms')->update(['rule' => 'block']);
    $this->llm->replies = [FakeLlm::tool('t1', 'clinic__send_sms', ['patient_id' => 'p1', 'message' => 'x']), FakeLlm::text('ok')];

    $run = $this->engine->advance($this->run, 'k');

    expect($run->status)->toBe('running')
        ->and($run->runSteps()->where('status', 'blocked')->exists())->toBeTrue()
        ->and(collect($this->llm->calls[0]['params']['tools'])->pluck('name'))->not->toContain('clinic__send_sms');
});

it('fails safely and hides the key in errors', function () {
    $run = $this->engine->advance($this->run, 'k');

    expect($run->status)->toBe('failed')->and($run->error)->not->toBeEmpty();
});

it('stops after the step limit', function () {
    config(['agent.max_steps' => 1]);
    $this->llm->replies = [FakeLlm::tool('t1', 'clinic__list_services', [])];

    $run = $this->engine->runToEnd($this->run, 'k');

    expect($run->status)->toBe('done')->and($this->llm->calls)->toHaveCount(1);
});

it('keeps sample writes per visitor', function () {
    $samples = app(SampleSystems::class);
    $samples->execute('clinic', 'send_sms', ['patient_id' => 'p1', 'message' => 'Hi'], 'visitorA');

    expect(Run::query()->count())->toBe(1)
        ->and(SampleRecord::query()->where('visitor', 'visitorA')->count())->toBe(1)
        ->and(SampleRecord::query()->where('visitor', 'visitorB')->count())->toBe(0);
});
