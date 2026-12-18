<?php

namespace App\Http\Controllers;

use App\Agent\Engine\Picks;
use App\Models\Trigger;
use App\Support\Table\TableQuery;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class TriggerController extends Controller
{
    public function index(Request $request): Response
    {
        $query = TableQuery::from($request, ['name' => 'name', 'event' => 'event', 'last' => 'last_run_at'], 'name');
        $triggers = Trigger::query()->where('user_id', $request->user()->id)
            ->when($query->search !== '', fn ($q) => $q->where(fn ($q) => $q->where('name', 'like', "%{$query->search}%")->orWhere('event', 'like', "%{$query->search}%")));

        return Inertia::render('triggers/index', [
            'triggers' => $query->paginate($triggers)->through(fn (Trigger $t) => [
                'id' => $t->id, 'name' => $t->name, 'event' => $t->event, 'task' => $t->task,
                'picks' => $t->system_ids ?? [], 'enabled' => $t->enabled,
                'url' => url("/api/hooks/trigger/{$t->id}"),
                'last_run_at' => $t->last_run_at?->toIso8601String(), 'last_status' => $t->last_status,
            ]),
            'query' => $query->toArray(),
            'picks' => Picks::options($request->user()),
            'newSecret' => session('trigger_secret'),
        ]);
    }

    public function save(Request $request, ?Trigger $trigger = null): RedirectResponse
    {
        if ($trigger) {
            abort_unless($trigger->user_id === $request->user()->id, 404);
        }
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'event' => ['required', 'string', 'max:60', 'regex:/^[A-Za-z0-9._:-]+$/'],
            'task' => ['required', 'string', 'max:4000'],
            'picks' => ['nullable', 'array', 'max:20'],
            'enabled' => ['boolean'],
        ]);
        $attrs = ['name' => $data['name'], 'event' => $data['event'], 'task' => $data['task'], 'system_ids' => $data['picks'] ?? [], 'enabled' => $data['enabled'] ?? true];
        if ($trigger) {
            $trigger->update($attrs);

            return back()->with('success', 'Trigger saved.');
        }
        $secret = 'whsec_'.Str::random(40);
        Trigger::query()->create($attrs + ['user_id' => $request->user()->id, 'secret' => $secret]);

        return back()->with('success', 'Trigger added. Copy the signing secret now; it is shown once.')->with('trigger_secret', $secret);
    }

    public function rotate(Request $request, Trigger $trigger): RedirectResponse
    {
        abort_unless($trigger->user_id === $request->user()->id, 404);
        $secret = 'whsec_'.Str::random(40);
        $trigger->update(['secret' => $secret]);

        return back()->with('success', 'New signing secret made. Copy it now; it is shown once.')->with('trigger_secret', $secret);
    }

    public function destroy(Request $request, Trigger $trigger): RedirectResponse
    {
        abort_unless($trigger->user_id === $request->user()->id, 404);
        $trigger->delete();

        return back()->with('success', 'Trigger removed.');
    }
}
