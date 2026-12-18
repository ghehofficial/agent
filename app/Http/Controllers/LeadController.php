<?php

namespace App\Http\Controllers;

use App\Agent\Connectors\WhatsApp;
use App\Agent\Leads\LeadTools;
use App\Models\Connector;
use App\Models\Lead;
use App\Models\LeadMessage;
use App\Models\LeadSetting;
use App\Support\Table\TableQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class LeadController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $query = TableQuery::from($request, ['last' => 'updated_at', 'name' => 'name', 'rating' => 'rating', 'status' => 'status'], 'last', 'desc');
        $leads = Lead::query()->where('user_id', $user->id)
            ->when($query->search !== '', fn ($q) => $q->where(fn ($q) => $q->where('name', 'like', "%{$query->search}%")->orWhere('phone', 'like', "%{$query->search}%")))
            ->when(in_array($request->query('status'), ['new', 'draft', 'replied', 'handed', 'closed'], true), fn ($q) => $q->where('status', $request->query('status')))
            ->when(in_array($request->query('rating'), ['hot', 'warm', 'cold'], true), fn ($q) => $q->where('rating', $request->query('rating')))
            ->withCount(['messages as drafts_count' => fn ($q) => $q->where('status', 'draft')])
            ->with(['messages' => fn ($q) => $q->latest('id')->limit(1)]);

        return Inertia::render('leads/index', [
            'leads' => $query->paginate($leads)->through(fn (Lead $l) => [
                'id' => $l->id, 'name' => $l->name ?: $l->phone, 'phone' => $l->phone, 'channel' => $l->channel,
                'rating' => $l->rating, 'status' => $l->status, 'drafts' => $l->drafts_count,
                'last' => $l->messages->first()?->body, 'updated_at' => $l->updated_at?->toIso8601String(),
            ]),
            'query' => $query->toArray() + ['status' => $request->query('status'), 'rating' => $request->query('rating')],
            'whatsapp' => Connector::query()->where('user_id', $user->id)->where('kind', 'whatsapp')->exists(),
            'level' => LeadSetting::for($user)->level,
        ]);
    }

    public function show(Request $request, Lead $lead): JsonResponse
    {
        $this->own($request, $lead);

        return response()->json([
            'lead' => [
                'id' => $lead->id, 'name' => $lead->name ?: $lead->phone, 'phone' => $lead->phone, 'channel' => $lead->channel,
                'rating' => $lead->rating, 'status' => $lead->status, 'summary' => $lead->summary,
                'crm' => (bool) $lead->crm_contact_id, 'sheet' => $lead->sheet_logged, 'opted_out' => $lead->opted_out,
                'window_closes' => $lead->last_in_at?->addDay()->toIso8601String(),
            ],
            'messages' => $lead->messages->map(fn (LeadMessage $m) => [
                'id' => $m->id, 'direction' => $m->direction, 'body' => $m->body, 'kind' => $m->kind,
                'status' => $m->status, 'reason' => $m->reason, 'run_id' => $m->run_id, 'at' => $m->created_at?->toIso8601String(),
            ]),
        ]);
    }

    public function send(Request $request, LeadMessage $message, WhatsApp $wa): RedirectResponse
    {
        $this->ownMessage($request, $message);
        $data = $request->validate(['body' => ['nullable', 'string', 'max:4000']]);
        if (! empty($data['body'])) {
            $message->body = $data['body'];
        }
        $sent = LeadTools::deliver($wa, $message->lead, $message);

        return back()->with($sent ? 'success' : 'error', $sent ? 'Reply sent.' : 'Not sent: '.$message->reason);
    }

    public function skip(Request $request, LeadMessage $message): RedirectResponse
    {
        $this->ownMessage($request, $message);
        $message->update(['status' => 'skipped', 'reason' => 'Skipped by you']);

        return back()->with('success', 'Draft skipped.');
    }

    public function takeover(Request $request, Lead $lead): RedirectResponse
    {
        $this->own($request, $lead);
        $lead->update(['status' => $request->boolean('release') ? 'new' : 'handed']);

        return back()->with('success', $request->boolean('release') ? 'The agent will reply again.' : 'You have taken over. The agent will not reply to this lead.');
    }

    public function rules(Request $request): Response
    {
        $s = LeadSetting::for($request->user());

        return Inertia::render('leads/rules', [
            'settings' => [
                'level' => $s->level, 'rules' => (object) ($s->rules + LeadSetting::DEFAULT_RULES), 'business_info' => $s->business_info,
                'handoff_contact' => $s->handoff_contact, 'stop_word' => $s->stop_word, 'enabled' => $s->enabled,
            ],
            'kinds' => LeadSetting::KINDS,
        ]);
    }

    public function saveRules(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'level' => ['required', Rule::in(LeadSetting::LEVELS)],
            'rules' => ['required', 'array'],
            'rules.*' => ['in:send,ask,handoff'],
            'business_info' => ['nullable', 'string', 'max:20000'],
            'handoff_contact' => ['nullable', 'string', 'max:200'],
            'stop_word' => ['required', 'string', 'max:20'],
            'enabled' => ['boolean'],
        ]);
        $data['rules'] = array_intersect_key($data['rules'], LeadSetting::KINDS) + LeadSetting::DEFAULT_RULES;
        LeadSetting::for($request->user())->update($data);

        return back()->with('success', 'Rules saved.');
    }

    private function own(Request $request, Lead $lead): void
    {
        abort_unless($lead->user_id === $request->user()->id, 404);
    }

    private function ownMessage(Request $request, LeadMessage $message): void
    {
        abort_unless($message->lead->user_id === $request->user()->id && $message->direction === 'out' && $message->status === 'draft', 404);
    }
}
