<?php

namespace App\Http\Controllers;

use App\Http\Presenters\RunPresenter;
use App\Models\RunStep;
use App\Support\Table\TableQuery;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AuditController extends Controller
{
    public function index(Request $request): Response
    {
        $query = TableQuery::from($request, ['time' => 'run_steps.id', 'tool' => 'run_steps.tool', 'status' => 'run_steps.status'], 'time', 'desc');
        $steps = RunStep::query()->select('run_steps.*', 'runs.title as run_title')
            ->join('runs', 'runs.id', '=', 'run_steps.run_id')
            ->where('runs.user_id', $request->user()->id)
            ->whereIn('run_steps.kind', ['tool', 'approval'])
            ->when($query->search !== '', fn ($q) => $q->where(fn ($q) => $q->where('tool', 'like', "%{$query->search}%")->orWhere('system', 'like', "%{$query->search}%")->orWhere('runs.title', 'like', "%{$query->search}%")))
            ->when(in_array($request->query('status'), ['ok', 'error', 'waiting', 'approved', 'edited', 'skipped', 'blocked'], true), fn ($q) => $q->where('run_steps.status', $request->query('status')));

        return Inertia::render('audit/index', [
            'steps' => $query->paginate($steps)->through(fn (RunStep $s) => RunPresenter::step($s) + [
                'run_id' => $s->run_id, 'run_title' => $s->getAttribute('run_title'),
            ]),
            'query' => $query->toArray() + ['status' => $request->query('status')],
        ]);
    }
}
