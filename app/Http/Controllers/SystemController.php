<?php

namespace App\Http\Controllers;

use App\Agent\Import\McpImporter;
use App\Agent\Import\OpenApiImporter;
use App\Agent\Net\BlockedRequest;
use App\Models\InviteCode;
use App\Models\System;
use App\Models\Tool;
use App\Support\Table\TableQuery;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;
use RuntimeException;

/**
 * "Connect your system": API specs and MCP servers. Signed-in accounts only,
 * and accounts exist only through invite codes, so random visitors can never
 * point the server at an address of their choosing.
 */
class SystemController extends Controller
{
    public function index(Request $request): Response
    {
        $query = TableQuery::from($request, ['name' => 'name', 'created' => 'created_at'], 'created', 'desc');
        $systems = System::query()->withCount('tools')->where('user_id', $request->user()->id)
            ->when($query->search !== '', fn ($q) => $q->where('name', 'like', "%{$query->search}%"));

        return Inertia::render('connect/index', [
            'systems' => $query->paginate($systems)->through(fn (System $s) => [
                'id' => $s->id, 'name' => $s->name, 'kind' => $s->kind, 'base_url' => $s->base_url,
                'tools' => $s->tools_count, 'created_at' => $s->created_at?->toIso8601String(),
            ]),
            'query' => $query->toArray(),
            'samples' => System::query()->withCount('tools')->where('kind', 'sample')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request, OpenApiImporter $openApi, McpImporter $mcp): RedirectResponse
    {
        $data = $request->validate([
            'type' => ['required', 'in:url,paste,mcp'],
            'name' => ['required', 'string', 'max:60'],
            'url' => ['nullable', 'required_unless:type,paste', 'url:https', 'max:500'],
            'spec' => ['nullable', 'required_if:type,paste', 'string', 'max:2000000'],
            'base_url' => ['nullable', 'url:https', 'max:500'],
            'auth_header' => ['nullable', 'string', 'max:60', 'regex:/^[A-Za-z0-9-]+$/'],
            'auth_value' => ['nullable', 'string', 'max:2000'],
        ]);
        abort_if(System::query()->where('user_id', $request->user()->id)->count() >= 20, 422, 'Up to 20 systems per workspace.');

        try {
            $system = match ($data['type']) {
                'mcp' => $mcp->import($request->user(), $data['name'], $data['url'], $data['auth_header'] ?? null, $data['auth_value'] ?? null),
                'url' => $openApi->import($request->user(), $data['name'], $openApi->fetch($data['url']), $data['base_url'] ?? null, $data['auth_header'] ?? null, $data['auth_value'] ?? null, $data['url']),
                default => $openApi->import($request->user(), $data['name'], $data['spec'], $data['base_url'] ?? null, $data['auth_header'] ?? null, $data['auth_value'] ?? null),
            };
        } catch (BlockedRequest|InvalidArgumentException|RuntimeException $e) {
            throw ValidationException::withMessages(['url' => $e->getMessage()]);
        }

        return redirect()->route('systems.show', $system)->with('success', "Found {$system->tools()->count()} tools.");
    }

    public function show(Request $request, System $system): Response
    {
        $this->own($request, $system);
        $query = TableQuery::from($request, ['name' => 'name', 'method' => 'method', 'rule' => 'rule'], 'name');
        $tools = Tool::query()->where('system_id', $system->id)
            ->when($query->search !== '', fn ($q) => $q->where(fn ($q) => $q->where('name', 'like', "%{$query->search}%")->orWhere('path', 'like', "%{$query->search}%")))
            ->when(in_array($request->query('rule'), Tool::RULES, true), fn ($q) => $q->where('rule', $request->query('rule')));

        return Inertia::render('connect/system', [
            'system' => [
                'id' => $system->id, 'name' => $system->name, 'kind' => $system->kind, 'base_url' => $system->base_url,
                'auth_header' => $system->auth_header, 'has_auth' => (bool) $system->auth_value,
                'counts' => Tool::query()->where('system_id', $system->id)->selectRaw('rule, count(*) as n')->groupBy('rule')->pluck('n', 'rule'),
            ],
            'tools' => $query->paginate($tools)->through(fn (Tool $t) => [
                'id' => $t->id, 'name' => $t->name, 'description' => $t->description,
                'method' => $t->method, 'path' => $t->path, 'rule' => $t->rule, 'schema' => $t->input_schema,
            ]),
            'query' => $query->toArray() + ['rule' => $request->query('rule')],
        ]);
    }

    public function rules(Request $request, System $system): RedirectResponse
    {
        $this->own($request, $system);
        $data = $request->validate([
            'rules' => ['required', 'array', 'max:200'],
            'rules.*.id' => ['required', 'integer'],
            'rules.*.rule' => ['required', Rule::in(Tool::RULES)],
        ]);
        foreach ($data['rules'] as $r) {
            Tool::query()->where('system_id', $system->id)->whereKey($r['id'])->update(['rule' => $r['rule']]);
        }

        return back()->with('success', 'Rules saved.');
    }

    public function destroy(Request $request, System $system): RedirectResponse
    {
        $this->own($request, $system);
        $system->delete();

        return redirect()->route('systems.index')->with('success', 'System removed.');
    }

    private function own(Request $request, System $system): void
    {
        abort_unless($system->user_id === $request->user()->id, 404);
    }

    public static function inviteValid(?string $code): ?InviteCode
    {
        $invite = $code ? InviteCode::query()->where('code', trim($code))->first() : null;

        return $invite?->usable() ? $invite : null;
    }
}
