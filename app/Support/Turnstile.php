<?php

namespace App\Support;

use Illuminate\Support\Facades\Http;
use Throwable;

// Cloudflare Turnstile check; skipped when no secret is configured
final class Turnstile
{
    public static function passes(?string $token, ?string $ip): bool
    {
        $secret = config('agent.turnstile.secret');
        if (! $secret) {
            return true;
        }
        if (! $token) {
            return false;
        }
        try {
            return (bool) Http::asForm()->timeout(8)->post('https://challenges.cloudflare.com/turnstile/v0/siteverify', [
                'secret' => $secret, 'response' => $token, 'remoteip' => $ip,
            ])->json('success');
        } catch (Throwable) {
            return false;
        }
    }
}
