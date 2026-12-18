<?php

namespace App\Agent\Leads;

use App\Agent\Connectors\Ghl;
use App\Agent\Connectors\Sheets;
use App\Agent\Connectors\WhatsApp;
use App\Agent\Engine\Mask;
use App\Agent\Tools\ToolDef;
use App\Agent\Tools\ToolResult;
use App\Models\Connector;
use App\Models\Lead;
use App\Models\LeadMessage;
use App\Models\LeadSetting;
use App\Models\Run;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Tools for replying to one real lead. The engine runs them straight away;
 * the auto-reply rules here decide whether a reply sends or waits as a draft.
 */
class LeadTools
{
    public function __construct(private WhatsApp $wa, private Ghl $ghl, private Sheets $sheets) {}

    /** @return list<ToolDef> */
    public function for(Lead $lead, Run $run): array
    {
        $settings = LeadSetting::for($lead->user);
        $o = fn (array $props, array $req = []) => ['type' => 'object', 'properties' => (object) $props, 'required' => $req];
        $s = fn (string $d) => ['type' => 'string', 'description' => $d];
        $def = fn (string $name, string $desc, array $schema, \Closure $run) => new ToolDef("lead__{$name}", $name, 'Lead', 'allow', $desc, $schema, $run);

        return [
            $def('get_business_info', 'The business FAQ, prices, hours and links.', $o([]),
                fn () => ToolResult::text($settings->business_info ?: 'No business info saved yet. Keep the reply general and offer a person.')),
            $def('send_reply', 'Reply to the lead on WhatsApp. Say what kind of reply it is.', $o([
                'text' => $s('Reply text'),
                'kind' => ['type' => 'string', 'enum' => array_keys(LeadSetting::KINDS)],
            ], ['text', 'kind']), fn (array $in) => $this->reply($lead, $settings, $run, (string) $in['text'], (string) $in['kind'])),
            $def('log_to_crm', 'Save the lead in GoHighLevel with a note.', $o(['summary' => $s('One-line summary')], ['summary']),
                fn (array $in) => $this->crm($lead, (string) $in['summary'])),
            $def('add_sheet_row', 'Add the lead as a row in Google Sheets.', $o(['summary' => $s('One-line summary')], ['summary']),
                fn (array $in) => $this->sheet($lead, (string) $in['summary'])),
            $def('rate_lead', 'Rate the lead hot, warm or cold.', $o(['rating' => ['type' => 'string', 'enum' => ['hot', 'warm', 'cold']], 'reason' => $s('Why')], ['rating', 'reason']),
                function (array $in) use ($lead) {
                    $lead->update(['rating' => $in['rating'], 'summary' => $in['reason']]);

                    return ToolResult::text("Rated {$in['rating']}.");
                }),
            $def('hand_to_person', 'Hand the conversation to a person and stop replying.', $o(['reason' => $s('Why')], ['reason']),
                fn (array $in) => $this->handoff($lead, $settings, (string) $in['reason'])),
        ];
    }

    private function reply(Lead $lead, LeadSetting $settings, Run $run, string $text, string $kind): ToolResult
    {
        $decision = ReplyPolicy::decide($settings, $kind);
        $message = new LeadMessage(['lead_id' => $lead->id, 'direction' => 'out', 'body' => $text, 'kind' => $kind, 'run_id' => $run->id]);

        if ($decision === 'handoff') {
            $message->fill(['status' => 'draft', 'reason' => 'Your rules hand this kind of message to a person'])->save();
            $this->handoff($lead, $settings, 'Rules say a person handles '.(LeadSetting::KINDS[$kind] ?? $kind));

            return ToolResult::text('Saved as a draft and handed to a person. Stop replying.');
        }
        if ($decision === 'ask') {
            $message->fill(['status' => 'draft', 'reason' => 'Waiting for approval ('.(LeadSetting::KINDS[$kind] ?? $kind).')'])->save();
            $lead->update(['status' => 'draft']);

            return ToolResult::text('Saved as a draft. A person will approve it before it sends.');
        }

        return self::deliver($this->wa, $lead, $message) ? ToolResult::text('Reply sent.') : ToolResult::error('Could not send: '.$message->reason.'. Saved as a draft.');
    }

    // Sends one outgoing message now, or leaves it as a draft with the reason
    public static function deliver(WhatsApp $wa, Lead $lead, LeadMessage $message): bool
    {
        $connector = Connector::query()->where('user_id', $lead->user_id)->where('kind', 'whatsapp')->first();
        $why = match (true) {
            $lead->opted_out => 'The customer opted out',
            $lead->channel !== 'whatsapp' || ! $lead->phone => 'No WhatsApp number for this lead',
            ! $connector => 'WhatsApp is not connected',
            ! $lead->windowOpen() => 'More than 24 hours since the customer\'s last message; only approved templates can be sent',
            default => null,
        };
        if ($why === null) {
            try {
                $message->external_id = $wa->sendText($connector, (string) $lead->phone, $message->body);
                $message->fill(['status' => 'sent', 'reason' => null])->save();
                $lead->update(['status' => 'replied']);

                return true;
            } catch (Throwable $e) {
                $why = Mask::secrets(mb_substr($e->getMessage(), 0, 250));
            }
        }
        $message->fill(['status' => 'draft', 'reason' => $why])->save();
        $lead->update(['status' => 'draft']);

        return false;
    }

    private function crm(Lead $lead, string $summary): ToolResult
    {
        $c = Connector::query()->where('user_id', $lead->user_id)->where('kind', 'ghl')->first();
        if (! $c) {
            return ToolResult::text('No CRM connected; skipped.');
        }
        try {
            $new = $lead->crm_contact_id === null;
            $id = $this->ghl->upsertContact($c, ['name' => $lead->name, 'phone' => $lead->phone, 'source' => ucfirst($lead->channel)]);
            $this->ghl->addNote($c, $id, $summary);
            if ($new) {
                $this->ghl->openOpportunity($c, $id, (string) ($lead->name ?: $lead->phone));
            }
            $lead->update(['crm_contact_id' => $id]);

            return ToolResult::text('Saved in GoHighLevel.');
        } catch (Throwable $e) {
            return ToolResult::error($e->getMessage());
        }
    }

    private function sheet(Lead $lead, string $summary): ToolResult
    {
        $c = Connector::query()->where('user_id', $lead->user_id)->where('kind', 'sheets')->first();
        if (! $c) {
            return ToolResult::text('No sheet connected; skipped.');
        }
        if ($lead->sheet_logged) {
            return ToolResult::text('Already in the sheet.');
        }
        try {
            $this->sheets->append($c, [now()->toDateTimeString(), $lead->name, $lead->phone, ucfirst($lead->channel), $lead->rating, $summary]);
            $lead->update(['sheet_logged' => true]);

            return ToolResult::text('Row added to Google Sheets.');
        } catch (Throwable $e) {
            return ToolResult::error($e->getMessage());
        }
    }

    private function handoff(Lead $lead, LeadSetting $settings, string $reason): ToolResult
    {
        $lead->update(['status' => 'handed', 'summary' => $lead->summary ?: $reason]);
        Log::info('Lead handed to a person', ['lead' => $lead->id, 'contact' => $settings->handoff_contact, 'reason' => $reason]);

        return ToolResult::text('Handed to a person. Stop replying.');
    }
}
