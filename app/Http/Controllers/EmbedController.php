<?php

namespace App\Http\Controllers;

use App\Agent\Engine\AgentEngine;
use App\Agent\Engine\KeyResolver;
use App\Agent\Engine\Picks;
use App\Http\Presenters\RunPresenter;
use App\Models\Embed;
use App\Models\Run;
use App\Support\Table\TableQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The embed widget: a script tag adds a bubble that opens an iframe served
 * from here. The iframe may only be framed by the sites listed, and runs
 * use the workspace's own Claude key with the same rules and audit log.
 */
class EmbedController extends Controller
{
    public function __construct(private AgentEngine $engine) {}

    public function index(Request $request): Response
    {
        $query = TableQuery::from($request, ['title' => 'title', 'created' => 'created_at'], 'created', 'desc');
        $embeds = Embed::query()->where('user_id', $request->user()->id)
            ->when($query->search !== '', fn ($q) => $q->where('title', 'like', "%{$query->search}%"));

        return Inertia::render('embed/index', [
            'query' => $query->toArray(),
            'embeds' => $query->paginate($embeds)->through(fn (Embed $e) => [
                'id' => $e->id, 'key' => $e->public_key, 'title' => $e->title, 'origins' => $e->origins,
                'picks' => $e->system_ids ?? [], 'tasks' => $e->tasks ?? [], 'enabled' => $e->enabled,
                'snippet' => '<script src="'.url('/embed.js').'" data-key="'.$e->public_key.'" async></script>',
            ]),
            'picks' => Picks::options($request->user()),
            'hasKey' => (bool) $request->user()->claude_key,
        ]);
    }

    public function save(Request $request, ?Embed $embed = null): RedirectResponse
    {
        if ($embed) {
            abort_unless($embed->user_id === $request->user()->id, 404);
        }
        $data = $request->validate([
            'title' => ['required', 'string', 'max:40'],
            'origins' => ['required', 'array', 'min:1', 'max:10'],
            'origins.*' => ['required', 'string', 'regex:#^https://[A-Za-z0-9.-]+(:\d+)?$#'],
            'picks' => ['nullable', 'array', 'max:20'],
            'tasks' => ['nullable', 'array', 'max:6'],
            'tasks.*' => ['string', 'max:300'],
            'enabled' => ['boolean'],
        ]);
        $attrs = [
            'title' => $data['title'], 'origins' => array_values(array_unique(array_map(fn ($o) => rtrim(strtolower($o), '/'), $data['origins']))),
            'system_ids' => $data['picks'] ?? [], 'tasks' => array_values(array_filter($data['tasks'] ?? [])), 'enabled' => $data['enabled'] ?? true,
        ];
        $embed ? $embed->update($attrs) : Embed::query()->create($attrs + ['user_id' => $request->user()->id, 'public_key' => 'emb_'.Str::random(32)]);

        return back()->with('success', 'Embed saved.');
    }

    public function destroy(Request $request, Embed $embed): RedirectResponse
    {
        abort_unless($embed->user_id === $request->user()->id, 404);
        $embed->delete();

        return back()->with('success', 'Embed removed.');
    }

    public function script(): HttpResponse
    {
        return response(view('embed.script', ['base' => url('/')])->render(), 200, [
            'Content-Type' => 'application/javascript; charset=utf-8',
            'Cache-Control' => 'public, max-age=300',
        ]);
    }

    public function frame(string $key): HttpResponse
    {
        $embed = $this->embed($key);
        $ancestors = implode(' ', $embed->origins);

        return response(view('embed.frame', ['embed' => $embed, 'base' => url('/')])->render(), 200, [
            'Content-Security-Policy' => "frame-ancestors {$ancestors}",
        ]);
    }

    // API used by the frame (no session: third-party frames get no cookies)
    public function start(Request $request, string $key): JsonResponse
    {
        $embed = $this->embed($key);
        $this->limit($request, $embed);
        $data = $request->validate(['prompt' => ['required', 'string', 'max:4000']]);
        $owner = $embed->user;
        abort_unless((bool) $owner->claude_key, 409, 'This assistant is not set up yet.');
        $picks = Picks::split($embed->system_ids, $owner);

        $run = $this->engine->start([
            'user_id' => $owner->id, 'visitor' => KeyResolver::visitor($request), 'source' => 'embed',
            'system_ids' => $picks['systems'],
            'context' => ['connectors' => $picks['connectors'], 'embed_id' => $embed->id, 'owner_id' => $owner->id],
            'model' => $owner->model ?: config('agent.default_model'), 'effort' => $owner->effort ?: config('agent.default_effort'),
            'key_source' => 'embed',
        ], $data['prompt']);

        return response()->json(['run' => RunPresenter::present($run)]);
    }

    public function advance(Request $request, string $key, Run $run): JsonResponse
    {
        $embed = $this->guard($request, $key, $run);
        $this->limit($request, $embed);

        return response()->json(['run' => RunPresenter::present($this->engine->advance($run, (string) $embed->user->claude_key))]);
    }

    public function decide(Request $request, string $key, Run $run): JsonResponse
    {
        $this->guard($request, $key, $run);
        $data = $request->validate(['tool_use_id' => ['required', 'string', 'max:100'], 'action' => ['required', 'in:approve,skip']]);

        return response()->json(['run' => RunPresenter::present($run->status === 'waiting' ? $this->engine->decide($run, $data['tool_use_id'], $data['action']) : $run)]);
    }

    public function reply(Request $request, string $key, Run $run): JsonResponse
    {
        $this->guard($request, $key, $run);
        $data = $request->validate(['text' => ['required', 'string', 'max:4000']]);
        if (in_array($run->status, ['done', 'stopped'], true)) {
            $this->engine->reply($run, $data['text']);
        }

        return response()->json(['run' => RunPresenter::present($run->refresh())]);
    }

    private function guard(Request $request, string $key, Run $run): Embed
    {
        $embed = $this->embed($key);
        abort_unless($run->source === 'embed' && ($run->context['embed_id'] ?? null) === $embed->id && KeyResolver::owns($request, $run), 404);

        return $embed;
    }

    private function embed(string $key): Embed
    {
        return Embed::query()->with('user')->where('public_key', $key)->where('enabled', true)->firstOrFail();
    }

    private function limit(Request $request, Embed $embed): void
    {
        $k = "embed:{$embed->id}:".$request->ip();
        abort_if(RateLimiter::tooManyAttempts($k, 120), 429, 'Too many requests. Try again later.');
        RateLimiter::hit($k, 3600);
    }
}
