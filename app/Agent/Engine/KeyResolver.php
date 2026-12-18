<?php

namespace App\Agent\Engine;

use App\Models\Run;
use App\Models\Setting;
use App\Models\System;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * Who pays for a run: the visitor's own key (sent from their browser with
 * each call, never stored), the workspace's saved key, or the free demo.
 */
class KeyResolver
{
    public const HEADER = 'X-Claude-Key';

    /**
     * For a new run.
     *
     * @param  list<int>  $systemIds
     * @return array{source: string, model: string, effort: string}
     */
    public function forStart(Request $request, array $systemIds, ?string $model, ?string $effort): array
    {
        if ($this->ownKey($request)) {
            return ['source' => 'own'] + $this->choice($model, $effort);
        }
        if ($request->user()?->claude_key) {
            return ['source' => 'workspace'] + $this->choice($model ?? $request->user()->model, $effort ?? $request->user()->effort);
        }

        $onlySamples = System::query()->whereIn('id', $systemIds)->where('kind', '!=', 'sample')->doesntExist();
        if (! Setting::flag('demo_enabled') || ! config('agent.demo_key')) {
            throw new NeedsKey('The free demo is off right now. Add your own Claude API key to run tasks.');
        }
        if (! $onlySamples) {
            throw new NeedsKey('Your own systems need your own Claude API key.');
        }
        $visitorKey = 'demo:'.self::visitor($request);
        $ipKey = 'demo-ip:'.$request->ip();
        if (RateLimiter::tooManyAttempts($visitorKey, config('agent.demo_runs_per_day'))
            || RateLimiter::tooManyAttempts($ipKey, config('agent.demo_runs_per_ip'))) {
            throw new NeedsKey('You have used today\'s free runs. Add your own Claude API key for unlimited runs, or come back tomorrow.');
        }
        RateLimiter::hit($visitorKey, 86400);
        RateLimiter::hit($ipKey, 86400);

        return ['source' => 'demo', 'model' => config('agent.demo_model'), 'effort' => config('agent.demo_effort')];
    }

    // The key for one advance of an existing run
    public function forRun(Request $request, Run $run): string
    {
        return match ($run->key_source) {
            'own' => $this->ownKey($request) ?? throw new NeedsKey('This run uses your own key. Add it again to continue.'),
            'workspace', 'embed' => $run->user?->claude_key ?? throw new NeedsKey('No Claude API key is saved for this workspace.'),
            'demo' => config('agent.demo_key') ?? throw new NeedsKey('The free demo is off right now.'),
            default => throw new NeedsKey('Unknown key source.'),
        };
    }

    public function demoLeft(Request $request): int
    {
        return max(0, RateLimiter::remaining('demo:'.self::visitor($request), config('agent.demo_runs_per_day')));
    }

    public function ownKey(Request $request): ?string
    {
        $key = trim((string) $request->header(self::HEADER));

        return preg_match('/^sk-ant-[A-Za-z0-9_\-]{20,200}$/', $key) ? $key : null;
    }

    /** @return array{model: string, effort: string} */
    private function choice(?string $model, ?string $effort): array
    {
        return [
            'model' => array_key_exists((string) $model, config('agent.models')) ? (string) $model : config('agent.default_model'),
            'effort' => in_array($effort, config('agent.efforts'), true) ? (string) $effort : config('agent.default_effort'),
        ];
    }

    // Anonymous visitor id: the session, or the embed frame's own token
    public static function visitor(Request $request): string
    {
        $embed = (string) $request->header('X-Agent-Visitor');
        if ($request->is('api/embed/*') && preg_match('/^[A-Za-z0-9]{24,64}$/', $embed)) {
            return 'e'.substr(hash('sha256', $embed), 0, 40);
        }
        if (! $request->hasSession()) {
            return 'ip'.substr(hash('sha256', (string) $request->ip()), 0, 40);
        }
        if (! $request->session()->has('visitor')) {
            $request->session()->put('visitor', Str::random(40));
        }

        return 'v'.substr(hash('sha256', (string) $request->session()->get('visitor')), 0, 40);
    }

    public static function owns(Request $request, Run $run): bool
    {
        if ($run->source === 'embed') {
            return $request->is('api/embed/*') && $run->visitor !== null && hash_equals($run->visitor, self::visitor($request));
        }
        if ($run->user_id !== null) {
            return $request->user()?->id === $run->user_id;
        }

        return $run->visitor !== null && hash_equals($run->visitor, self::visitor($request));
    }
}
