<?php

namespace App\Http\Presenters;

use App\Agent\Tools\ConnectorTools;
use App\Models\Run;
use App\Models\RunStep;

final class RunPresenter
{
    /** @return array<string, mixed> */
    public static function present(Run $run): array
    {
        $run->loadMissing('runSteps');

        return [
            'id' => $run->id,
            'title' => $run->title,
            'status' => $run->status,
            'model' => config('agent.models')[$run->model] ?? $run->model,
            'effort' => $run->effort,
            'key_source' => $run->key_source,
            'source' => $run->source,
            'error' => $run->error,
            'calls' => $run->steps,
            'tokens' => $run->input_tokens + $run->output_tokens,
            'systems' => $run->systems()->pluck('name')->merge(collect($run->context['connectors'] ?? [])->map(fn ($k) => ConnectorTools::LABELS[$k] ?? $k))->values(),
            'steps' => $run->runSteps->map(fn (RunStep $s) => self::step($s))->values(),
            'pending' => collect($run->pending ?? [])->where('status', 'waiting')->map(fn ($p) => [
                'id' => $p['id'], 'label' => $p['label'] ?? $p['name'], 'system' => $p['system'] ?? '',
                'input' => (object) $p['input'], 'schema' => $p['schema'] ?? null,
            ])->values(),
            'created_at' => $run->created_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    public static function step(RunStep $s): array
    {
        return [
            'id' => $s->id, 'kind' => $s->kind, 'tool' => $s->tool, 'system' => $s->system,
            'input' => $s->input, 'output' => $s->output, 'status' => $s->status, 'ms' => $s->ms,
            'at' => $s->created_at?->toIso8601String(),
        ];
    }
}
