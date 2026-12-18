<?php

namespace App\Http\Controllers;

use App\Agent\Engine\KeyResolver;
use App\Agent\Engine\Picks;
use App\Agent\Engine\Tasks;
use App\Models\Setting;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class HomeController extends Controller
{
    public function __construct(private KeyResolver $keys) {}

    public function index(Request $request): Response
    {
        return Inertia::render('home', [
            'tasks' => collect(Tasks::all())->map(fn ($t, $k) => ['key' => $k] + $t)->values(),
            'picks' => Picks::options($request->user()),
            'demo' => [
                'enabled' => Setting::flag('demo_enabled') && (bool) config('agent.demo_key'),
                'left' => $this->keys->demoLeft($request),
                'perDay' => config('agent.demo_runs_per_day'),
            ],
            'turnstileKey' => config('agent.turnstile.site_key'),
            'models' => config('agent.models'),
            'efforts' => config('agent.efforts'),
            'defaults' => ['model' => config('agent.default_model'), 'effort' => config('agent.default_effort')],
            'workspaceKey' => (bool) $request->user()?->claude_key,
        ]);
    }

    public function docs(): Response
    {
        return Inertia::render('docs', [
            'hooks' => url('/api/hooks'),
            'api' => url('/api/v1'),
        ]);
    }
}
