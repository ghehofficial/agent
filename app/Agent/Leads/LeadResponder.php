<?php

namespace App\Agent\Leads;

use App\Agent\Engine\AgentEngine;
use App\Models\Connector;
use App\Models\Lead;
use App\Models\LeadMessage;
use App\Models\LeadSetting;
use App\Models\Run;
use App\Models\User;

class LeadResponder
{
    public function __construct(private AgentEngine $engine) {}

    // Store the message, then let the agent answer unless the lead is off-limits
    public function receive(User $user, string $channel, string $externalId, ?string $name, ?string $phone, string $text, ?string $messageId = null, bool $opensWindow = true): ?LeadMessage
    {
        if ($messageId && LeadMessage::query()->where('external_id', $messageId)->exists()) {
            return null; // Meta retries webhooks
        }
        $lead = Lead::query()->firstOrCreate(
            ['user_id' => $user->id, 'channel' => $channel, 'external_id' => $externalId],
            ['name' => $name, 'phone' => $phone, 'status' => 'new'],
        );
        // Only a message the customer sent on the channel opens WhatsApp's 24h window
        $lead->fill(['name' => $lead->name ?: $name] + ($opensWindow ? ['last_in_at' => now()] : []))->save();
        $message = LeadMessage::query()->create([
            'lead_id' => $lead->id, 'direction' => 'in', 'body' => mb_substr($text, 0, 4000),
            'status' => 'queued', 'external_id' => $messageId,
        ]);

        $settings = LeadSetting::for($user);
        if (strcasecmp(trim($text), $settings->stop_word) === 0) {
            $lead->update(['opted_out' => true, 'status' => 'closed']);
            $message->update(['status' => 'received', 'reason' => 'Opted out']);

            return $message;
        }

        return $message;
    }

    // Runs after the webhook has already answered Meta
    public function respond(LeadMessage $message): void
    {
        $lead = $message->lead;
        $user = $lead->user;
        $settings = LeadSetting::for($user);
        $skip = match (true) {
            $message->status !== 'queued' => 'Already handled',
            $lead->opted_out => 'Opted out',
            $lead->status === 'handed' => 'A person has taken over',
            ! $settings->enabled => 'Lead reply is off',
            ! $user->claude_key => 'No Claude API key saved',
            default => null,
        };
        if ($skip) {
            $message->update(['status' => 'received', 'reason' => $skip === 'Already handled' ? $message->reason : $skip]);

            return;
        }
        $message->update(['status' => 'received']);

        $history = $lead->messages()->latest('id')->limit(10)->get()->reverse()
            ->map(fn (LeadMessage $m) => ($m->direction === 'in' ? 'Customer' : 'Business').": {$m->body}")->implode("\n");
        $connectors = Connector::query()->where('user_id', $user->id)->whereIn('kind', ['shopify'])->pluck('kind')->all();

        $run = $this->engine->start([
            'user_id' => $user->id, 'source' => 'lead', 'task' => 'lead',
            'system_ids' => [], 'context' => ['lead_id' => $lead->id, 'connectors' => $connectors],
            'model' => $user->model ?: config('agent.default_model'),
            'effort' => $user->effort ?: config('agent.default_effort'),
            'key_source' => 'workspace',
        ], "New message from {$lead->name} ({$lead->phone}) on ".ucfirst($lead->channel).".\n\nConversation so far:\n{$history}\n\nAnswer the latest message, then log and rate the lead.");
        $run->update(['title' => 'Lead: '.($lead->name ?: $lead->phone)]);
        $message->update(['run_id' => $run->id]);

        $this->engine->runToEnd($run, (string) $user->claude_key);
    }

    public static function pendingRuns(User $user): int
    {
        return Run::query()->where('user_id', $user->id)->where('status', 'waiting')->count();
    }
}
