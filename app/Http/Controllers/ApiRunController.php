<?php

namespace App\Http\Controllers;

use App\Agent\Engine\AgentEngine;
use App\Agent\Engine\Picks;
use App\Http\Presenters\RunPresenter;
use App\Models\Run;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

// HTTP API for backends: Bearer token from Settings
class ApiRunController extends Controller
{
    public function __construct(private AgentEngine $engine) {}

    public function store(Request $request): JsonResponse
    {
        $user = $this->user($request);
        $data = $request->validate([
            'task' => ['required', 'string', 'max:20000'],
            'systems' => ['nullable', 'array', 'max:20'],
        ]);
        abort_unless((bool) $user->claude_key, 409, 'Save a Claude API key in Settings first.');
        $picks = Picks::split($data['systems'] ?? [], $user);
        $run = $this->engine->start([
            'user_id' => $user->id, 'source' => 'api', 'system_ids' => $picks['systems'],
            'context' => ['connectors' => $picks['connectors']],
            'model' => $user->model ?: config('agent.default_model'), 'effort' => $user->effort ?: config('agent.default_effort'),
            'key_source' => 'workspace',
        ], $data['task']);
        $run = $this->engine->runToEnd($run, (string) $user->claude_key, 8);

        return response()->json(['run' => RunPresenter::present($run)], 201);
    }

    // Token checked before the lookup, so run ids can't be probed
    public function show(Request $request, string $run): JsonResponse
    {
        $found = Run::query()->where('user_id', $this->user($request)->id)->findOrFail($run);

        return response()->json(['run' => RunPresenter::present($found)]);
    }

    private function user(Request $request): User
    {
        $token = (string) $request->bearerToken();
        $user = $token !== '' ? User::query()->where('api_token_hash', hash('sha256', $token))->first() : null;
        abort_unless($user !== null, 401, 'Invalid API token.');

        return $user;
    }
}
