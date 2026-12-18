<?php

namespace App\Http\Controllers;

use App\Agent\Engine\Mask;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

// The workspace's Claude key (needed for webhooks, triggers and embeds) and API token
class AgentSettingsController extends Controller
{
    public function edit(Request $request): Response
    {
        $u = $request->user();

        return Inertia::render('settings/agent', [
            'savedKey' => Mask::tail($u->claude_key),
            'model' => $u->model ?: config('agent.default_model'),
            'effort' => $u->effort ?: config('agent.default_effort'),
            'models' => config('agent.models'),
            'efforts' => config('agent.efforts'),
            'hasToken' => (bool) $u->api_token_hash,
            'newToken' => session('api_token'),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'key' => ['nullable', 'string', 'regex:/^sk-ant-[A-Za-z0-9_\-]{20,200}$/'],
            'model' => ['required', Rule::in(array_keys(config('agent.models')))],
            'effort' => ['required', Rule::in(config('agent.efforts'))],
        ], ['key.regex' => 'That does not look like a Claude API key (it starts with sk-ant-).']);
        $u = $request->user();
        $u->fill(['model' => $data['model'], 'effort' => $data['effort']]);
        if (! empty($data['key'])) {
            $u->claude_key = $data['key'];
        }
        $u->save();

        return back()->with('success', 'Saved.');
    }

    public function forgetKey(Request $request): RedirectResponse
    {
        $request->user()->forceFill(['claude_key' => null])->save();

        return back()->with('success', 'Key removed.');
    }

    public function token(Request $request): RedirectResponse
    {
        $token = 'agt_'.Str::random(48);
        $request->user()->forceFill(['api_token_hash' => hash('sha256', $token)])->save();

        return back()->with('success', 'New API token made. Copy it now; it is shown once.')->with('api_token', $token);
    }
}
