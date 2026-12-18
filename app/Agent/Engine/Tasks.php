<?php

namespace App\Agent\Engine;

use Illuminate\Support\Carbon;

// Ready-made tasks on the home page
final class Tasks
{
    /** @return array<string, array{title: string, system: string, label: string, systems: list<string>, prompt: string, input: ?string}> */
    public static function all(): array
    {
        $friday = today()->next(Carbon::FRIDAY)->format('l j F');

        return [
            'clinic' => [
                'title' => 'Book a patient, text a reminder, record the payment',
                'system' => 'Sample clinic', 'label' => 'Clinic', 'systems' => ['clinic'], 'input' => null,
                'prompt' => "Book Maria Santos for a cleaning on {$friday} at 10:00, text her a reminder, and record her PHP 1,200 cash payment.",
            ],
            'fleet' => [
                'title' => 'Assign tomorrow\'s deliveries, flag expired papers',
                'system' => 'Sample fleet', 'label' => 'Fleet', 'systems' => ['fleet'], 'input' => null,
                'prompt' => 'Assign tomorrow\'s deliveries to available drivers and vehicles. Flag any vehicle with expired papers or papers expiring within 30 days.',
            ],
            'lead' => [
                'title' => 'Reply to a new WhatsApp lead and log it',
                'system' => 'Sample lead inbox', 'label' => 'Leads', 'systems' => ['leads'], 'input' => null,
                'prompt' => "New WhatsApp message from Ana Cruz (+63 917 555 0123): \"Hi! Do you deliver to Talisay? How much for 3 boxes?\"\nReply to her, log her in the CRM and the leads sheet, and rate the lead.",
            ],
            'shop' => [
                'title' => 'Answer "where is my order?", follow up abandoned carts',
                'system' => 'Sample shop', 'label' => 'Shop', 'systems' => ['shop'], 'input' => null,
                'prompt' => 'A customer asks on WhatsApp: "Where is my order 1001?" Find it and write the answer. Then follow up the abandoned carts from the last week.',
            ],
            'cv' => [
                'title' => 'Match my CV to this job post',
                'system' => 'Your text', 'label' => 'CV', 'systems' => [], 'input' => 'Paste your CV, then the job post',
                'prompt' => "Compare my CV with the job post below. Give: a match score out of 10 with one line why, the 5 strongest matches, the gaps and how to address each, and a 120-word cover letter opening. Use only what is in the text.\n\n",
            ],
        ];
    }
}
