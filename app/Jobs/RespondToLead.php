<?php

namespace App\Jobs;

use App\Agent\Leads\LeadResponder;
use App\Models\LeadMessage;
use Illuminate\Foundation\Queue\Queueable;

// Dispatched after the webhook response, so Meta gets its 200 at once
class RespondToLead
{
    use Queueable;

    public function __construct(public int $messageId) {}

    public function handle(LeadResponder $responder): void
    {
        $message = LeadMessage::query()->find($this->messageId);
        if ($message) {
            $responder->respond($message);
        }
    }
}
