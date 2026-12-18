<?php

use App\Agent\Leads\LeadResponder;
use App\Agent\Llm\Llm;
use App\Models\Connector;
use App\Models\LeadMessage;
use App\Models\LeadSetting;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Tests\Support\FakeLlm;

beforeEach(function () {
    Http::fake();
    $this->llm = new FakeLlm;
    app()->instance(Llm::class, $this->llm);
    $this->user = User::factory()->create(['claude_key' => 'sk-ant-workspace-key-000000000000000']);
    Connector::query()->create(['user_id' => $this->user->id, 'kind' => 'whatsapp', 'secrets' => ['phone_number_id' => '111', 'token' => 'EAAx', 'app_secret' => 's']]);
    $this->responder = app(LeadResponder::class);
});

it('drafts replies in draft mode and logs the run', function () {
    $this->llm->replies = [
        FakeLlm::tool('t1', 'lead__send_reply', ['text' => 'Hi Ana! Yes we deliver.', 'kind' => 'greeting']),
        FakeLlm::text('Drafted.'),
    ];
    $in = $this->responder->receive($this->user, 'whatsapp', '639170000000', 'Ana', '+639170000000', 'Do you deliver?');
    $this->responder->respond($in);

    $draft = LeadMessage::query()->where('direction', 'out')->sole();
    expect($draft->status)->toBe('draft')->and($draft->run_id)->not->toBeNull()
        ->and($this->llm->calls[0]['key'])->toBe('sk-ant-workspace-key-000000000000000');
    Http::assertNothingSent();
});

it('does not reply to a lead a person took over', function () {
    $in = $this->responder->receive($this->user, 'whatsapp', '639170000000', 'Ana', '+639170000000', 'Hello');
    $in->lead->update(['status' => 'handed']);
    $this->responder->respond($in->fresh());

    expect($this->llm->calls)->toBe([])->and($in->fresh()->reason)->toBe('A person has taken over');
});

it('does not reply when lead reply is off', function () {
    LeadSetting::for($this->user)->update(['enabled' => false]);
    $in = $this->responder->receive($this->user, 'whatsapp', '639170000000', 'Ana', '+639170000000', 'Hello');
    $this->responder->respond($in);

    expect($this->llm->calls)->toBe([]);
});
