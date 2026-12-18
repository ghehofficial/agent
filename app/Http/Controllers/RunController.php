<?php

namespace App\Http\Controllers;

use App\Agent\Engine\AgentEngine;
use App\Agent\Engine\KeyResolver;
use App\Agent\Engine\NeedsKey;
use App\Agent\Engine\Picks;
use App\Agent\Engine\Tasks;
use App\Http\Presenters\RunPresenter;
use App\Models\Run;
use App\Models\RunStep;
use App\Models\System;
use App\Support\Table\TableQuery;
use App\Support\Turnstile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class RunController extends Controller
{
    public function __construct(private AgentEngine $engine, private KeyResolver $keys) {}

    public function index(Request $request): Response
    {
        $query = TableQuery::from($request, ['created' => 'created_at', 'title' => 'title', 'status' => 'status'], 'created', 'desc');
        $runs = Run::query()->where('user_id', $request->user()->id)
            ->when($query->search !== '', fn ($q) => $q->where('title', 'like', '%'.$query->search.'%'))
            ->when(in_array($request->query('status'), ['running', 'waiting', 'done', 'failed', 'stopped'], true), fn ($q) => $q->where('status', $request->query('status')));

        return Inertia::render('runs/index', [
            'runs' => $query->paginate($runs)->through(fn (Run $r) => [
                'id' => $r->id, 'title' => $r->title, 'status' => $r->status, 'source' => $r->source,
                'calls' => $r->steps, 'created_at' => $r->created_at?->toIso8601String(),
            ]),
            'query' => $query->toArray() + ['status' => $request->query('status')],
        ]);
    }

    public function store(Request $request): RedirectResponse|JsonResponse
    {
        $data = $request->validate([
            'task' => ['nullable', 'string', 'in:'.implode(',', array_keys(Tasks::all())).',chat'],
            'prompt' => ['nullable', 'string', 'max:20000'],
            'input' => ['nullable', 'string', 'max:30000'],
            'picks' => ['nullable', 'array', 'max:20'],
            'picks.*' => ['string', 'max:40'],
            'model' => ['nullable', 'string'],
            'effort' => ['nullable', 'string'],
            'turnstile' => ['nullable', 'string', 'max:4000'],
        ]);
        $user = $request->user();
        $task = Tasks::all()[$data['task'] ?? ''] ?? null;

        if ($task) {
            if ($task['input'] && trim((string) ($data['input'] ?? '')) === '') {
                throw ValidationException::withMessages(['input' => 'Paste the text first.']);
            }
            $prompt = $task['prompt'].($data['input'] ?? '');
            $picks = ['systems' => System::query()->where('kind', 'sample')->whereIn('slug', $task['systems'])->pluck('id')->all(), 'connectors' => []];
        } else {
            $prompt = trim((string) ($data['prompt'] ?? ''));
            if ($prompt === '') {
                throw ValidationException::withMessages(['prompt' => 'Tell the agent what to do.']);
            }
            $picks = Picks::split($data['picks'] ?? [], $user);
        }

        $demo = ! $this->keys->ownKey($request) && ! $user?->claude_key;
        if ($demo && ! Turnstile::passes($data['turnstile'] ?? null, $request->ip())) {
            throw ValidationException::withMessages(['turnstile' => 'Please confirm you are human, then try again.']);
        }
        try {
            if ($demo && $picks['connectors'] !== []) {
                throw new NeedsKey('Your connectors need your own Claude API key.');
            }
            $key = $this->keys->forStart($request, $picks['systems'], $data['model'] ?? null, $data['effort'] ?? null);
        } catch (NeedsKey $e) {
            throw ValidationException::withMessages(['key' => $e->getMessage()]);
        }

        $run = $this->engine->start([
            'user_id' => $user?->id,
            'visitor' => $user ? null : KeyResolver::visitor($request),
            'source' => 'web', 'task' => $data['task'] ?? null,
            'system_ids' => $picks['systems'], 'context' => ['connectors' => $picks['connectors']],
            'model' => $key['model'], 'effort' => $key['effort'], 'key_source' => $key['source'],
        ], $prompt);

        return redirect()->route('runs.show', $run);
    }

    public function show(Request $request, Run $run): Response
    {
        abort_unless(KeyResolver::owns($request, $run), 404);

        return Inertia::render('runs/show', ['run' => RunPresenter::present($run)]);
    }

    public function advance(Request $request, Run $run): JsonResponse
    {
        abort_unless(KeyResolver::owns($request, $run), 404);
        try {
            $key = $this->keys->forRun($request, $run);
        } catch (NeedsKey $e) {
            return response()->json(['needs_key' => $e->getMessage(), 'run' => RunPresenter::present($run)], 409);
        }

        return response()->json(['run' => RunPresenter::present($this->engine->advance($run, $key))]);
    }

    public function decide(Request $request, Run $run): JsonResponse
    {
        abort_unless(KeyResolver::owns($request, $run), 404);
        $data = $request->validate([
            'tool_use_id' => ['required', 'string', 'max:100'],
            'action' => ['required', 'in:approve,skip'],
            'input' => ['nullable', 'array'],
        ]);
        if ($run->status !== 'waiting') {
            return response()->json(['run' => RunPresenter::present($run)]);
        }

        return response()->json(['run' => RunPresenter::present($this->engine->decide($run, $data['tool_use_id'], $data['action'], $data['input'] ?? null))]);
    }

    public function reply(Request $request, Run $run): JsonResponse
    {
        abort_unless(KeyResolver::owns($request, $run), 404);
        $data = $request->validate(['text' => ['required', 'string', 'max:20000']]);
        if (in_array($run->status, ['done', 'stopped'], true)) {
            $this->engine->reply($run, $data['text']);
        }

        return response()->json(['run' => RunPresenter::present($run->refresh())]);
    }

    public function stop(Request $request, Run $run): JsonResponse
    {
        abort_unless(KeyResolver::owns($request, $run), 404);
        foreach ($run->pending ?? [] as $p) {
            if (($p['status'] ?? '') === 'waiting') {
                RunStep::query()->whereKey($p['step_id'] ?? 0)->update(['status' => 'skipped']);
            }
        }
        if (in_array($run->status, ['running', 'waiting'], true)) {
            $run->update(['status' => 'stopped', 'pending' => null]);
            // Keep the conversation valid: answer any open tool calls
            $last = collect($run->messages)->last();
            if (($last['role'] ?? '') === 'assistant' && collect($last['content'] ?? [])->contains('type', 'tool_use')) {
                $messages = $run->messages;
                $messages[] = ['role' => 'user', 'content' => collect($last['content'])->where('type', 'tool_use')->map(fn ($b) => [
                    'type' => 'tool_result', 'tool_use_id' => $b['id'], 'content' => 'The user stopped the run.', 'is_error' => true,
                ])->values()->all()];
                $messages[] = ['role' => 'assistant', 'content' => [['type' => 'text', 'text' => 'Stopped.']]];
                $run->update(['messages' => $messages]);
            }
        }

        return response()->json(['run' => RunPresenter::present($run->refresh())]);
    }

    public function retry(Request $request, Run $run): JsonResponse
    {
        abort_unless(KeyResolver::owns($request, $run), 404);
        if ($run->status === 'failed' && (collect($run->messages)->last()['role'] ?? '') === 'user') {
            $run->update(['status' => 'running', 'error' => null]);
        }

        return response()->json(['run' => RunPresenter::present($run->refresh())]);
    }
}
