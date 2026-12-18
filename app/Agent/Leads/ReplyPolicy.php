<?php

namespace App\Agent\Leads;

use App\Models\LeadSetting;

// Draft: every reply waits. Safe auto: per-kind rules. Full auto: everything sends.
final class ReplyPolicy
{
    /** @return 'send'|'ask'|'handoff' */
    public static function decide(LeadSetting $settings, string $kind): string
    {
        $rule = $settings->rules[$kind] ?? LeadSetting::DEFAULT_RULES[$kind] ?? 'ask';
        if ($rule === 'handoff') {
            return 'handoff';
        }

        return match ($settings->level) {
            'full' => 'send',
            'safe' => $rule === 'send' ? 'send' : 'ask',
            default => 'ask',
        };
    }
}
