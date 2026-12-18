<?php

namespace App\Http\Controllers;

use App\Models\InviteCode;
use App\Models\Run;
use App\Models\Setting;
use App\Models\User;
use App\Support\Table\TableQuery;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class AdminController extends Controller
{
    public function index(Request $request): Response
    {
        $query = TableQuery::from($request, ['created' => 'created_at', 'code' => 'code'], 'created', 'desc');
        $codes = InviteCode::query()->when($query->search !== '', fn ($q) => $q->where(fn ($q) => $q->where('code', 'like', "%{$query->search}%")->orWhere('note', 'like', "%{$query->search}%")));

        return Inertia::render('admin/index', [
            'codes' => $query->paginate($codes)->through(fn (InviteCode $c) => [
                'id' => $c->id, 'code' => $c->code, 'note' => $c->note, 'uses_left' => $c->uses_left, 'used' => $c->used,
                'expires_at' => $c->expires_at?->toIso8601String(), 'usable' => $c->usable(),
            ]),
            'query' => $query->toArray(),
            'flags' => ['enabled' => Setting::flag('enabled'), 'demo_enabled' => Setting::flag('demo_enabled')],
            'stats' => [
                'users' => User::query()->count(),
                'runs_today' => Run::query()->where('created_at', '>=', today())->count(),
                'demo_today' => Run::query()->where('key_source', 'demo')->where('created_at', '>=', today())->count(),
                'tokens_today' => (int) Run::query()->where('created_at', '>=', today())->selectRaw('sum(input_tokens + output_tokens) as t')->value('t'),
                'demo_key' => (bool) config('agent.demo_key'),
            ],
        ]);
    }

    public function invite(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'note' => ['nullable', 'string', 'max:100'],
            'uses' => ['required', 'integer', 'min:1', 'max:100'],
            'days' => ['nullable', 'integer', 'min:1', 'max:365'],
        ]);
        InviteCode::query()->create([
            'code' => strtoupper(Str::random(4).'-'.Str::random(4)), 'note' => $data['note'] ?? null,
            'uses_left' => $data['uses'], 'expires_at' => isset($data['days']) ? now()->addDays($data['days']) : null,
        ]);

        return back()->with('success', 'Invite code made.');
    }

    public function revoke(InviteCode $code): RedirectResponse
    {
        $code->delete();

        return back()->with('success', 'Invite code removed.');
    }

    public function flags(Request $request): RedirectResponse
    {
        $data = $request->validate(['enabled' => ['required', 'boolean'], 'demo_enabled' => ['required', 'boolean']]);
        Setting::put('enabled', $data['enabled']);
        Setting::put('demo_enabled', $data['demo_enabled']);

        return back()->with('success', 'Saved.');
    }
}
