<?php

namespace App\Agent\Engine;

use App\Agent\Llm\Llm;
use App\Agent\Net\BlockedRequest;
use App\Agent\Tools\Schema;
use App\Agent\Tools\ToolDef;
use App\Agent\Tools\ToolRegistry;
use App\Agent\Tools\ToolResult;
use App\Models\Run;
use App\Models\RunStep;
use Illuminate\Support\Str;
use Throwable;

/**
 * Our own loop over the Messages API: one model call per advance(), tools
 * marked Ask pause the run until a person approves, skips or edits them,
 * and every call, approval and result lands in the audit log.
 */
class AgentEngine
{
    public function __construct(private Llm $llm, private ToolRegistry $registry) {}

    /** @param  array<string, mixed>  $attrs */
    public function start(array $attrs, string $prompt): Run
    {
        $run = Run::query()->create($attrs + [
            'title' => Str::limit(trim(preg_replace('/\s+/', ' ', $prompt) ?? ''), 80),
            'messages' => [['role' => 'user', 'content' => $prompt]],
            'status' => 'running',
        ]);
        $this->log($run, 'user', null, null, ['text' => Str::limit($prompt, 4000)]);

        return $run;
    }

    // One step: finish pending tool calls, or make the next model call
    public function advance(Run $run, string $apiKey): Run
    {
        if ($run->status !== 'running') {
            return $run;
        }
        $tools = $this->registry->forRun($run);

        if ($run->pending) {
            if (collect($run->pending)->contains('status', 'waiting')) {
                $run->update(['status' => 'waiting']);

                return $run;
            }
            $this->flushPending($run);
        }

        if ($run->steps >= config('agent.max_steps')) {
            $this->log($run, 'note', null, null, null, 'Stopped after '.config('agent.max_steps').' model calls. Ask again to continue.');
            $run->update(['status' => 'done']);

            return $run;
        }

        try {
            $response = $this->llm->create($apiKey, array_filter([
                'model' => $run->model,
                'maxTokens' => config('agent.max_tokens'),
                'system' => [['type' => 'text', 'text' => SystemPrompt::for($run, $tools), 'cache_control' => ['type' => 'ephemeral']]],
                'messages' => $run->messages,
                'tools' => $tools ? array_values(array_map(fn (ToolDef $t) => $t->forApi(), $tools)) : null,
                'outputConfig' => ['effort' => $run->effort],
            ], fn ($v) => $v !== null));
        } catch (Throwable $e) {
            $this->log($run, 'error', null, null, null, self::safeError($e));
            $run->update(['status' => 'failed', 'error' => self::safeError($e)]);

            return $run;
        }

        $messages = $run->messages;
        $messages[] = ['role' => 'assistant', 'content' => $response['content']];
        $run->fill([
            'messages' => $messages,
            'steps' => $run->steps + 1,
            'input_tokens' => $run->input_tokens + (int) ($response['usage']['input_tokens'] ?? 0) + (int) ($response['usage']['cache_read_input_tokens'] ?? 0),
            'output_tokens' => $run->output_tokens + (int) ($response['usage']['output_tokens'] ?? 0),
        ]);

        foreach ($response['content'] as $block) {
            if (($block['type'] ?? '') === 'text' && trim($block['text'] ?? '') !== '') {
                $this->log($run, 'text', null, null, null, $block['text']);
            }
        }

        match ($response['stop_reason']) {
            'tool_use' => $this->handleToolUse($run, $response['content'], $tools),
            'refusal' => $this->finish($run, 'failed', 'The model declined this request.'),
            'max_tokens' => $this->finish($run, 'done', 'The reply hit the length limit. Ask again to continue.'),
            'pause_turn' => $run->save(),
            default => $this->finish($run, 'done'),
        };

        return $run;
    }

    /**
     * A person's decision on a paused tool call.
     *
     * @param  array<string, mixed>|null  $edited
     */
    public function decide(Run $run, string $toolUseId, string $action, ?array $edited = null): Run
    {
        $tools = $this->registry->forRun($run);
        $pending = $run->pending ?? [];
        foreach ($pending as $i => $p) {
            if ($p['id'] !== $toolUseId || $p['status'] !== 'waiting') {
                continue;
            }
            $step = RunStep::query()->whereKey($p['step_id'] ?? 0)->first();
            if ($action === 'skip') {
                $pending[$i] = ['status' => 'done', 'result' => 'The user declined this action. Do not try it again.', 'error' => true] + $p;
                $step?->update(['status' => 'skipped']);
            } else {
                $input = $edited ?? $p['input'];
                $def = $tools[$p['name']] ?? null;
                $result = $def ? $this->runTool($def, $input) : ToolResult::error('This tool is no longer available.');
                $note = $edited !== null ? 'The user edited the input before approving. Input used: '.json_encode($input)."\n" : '';
                $pending[$i] = ['status' => 'done', 'result' => $note.$result->content, 'error' => $result->error] + $p;
                $step?->update(['status' => $edited !== null ? 'edited' : 'approved', 'input' => $input]);
                $this->log($run, 'tool', $def, $p['id'], $input, $result->content, $result->error ? 'error' : 'ok');
            }
        }
        $run->pending = $pending;
        $run->status = collect($pending)->contains('status', 'waiting') ? 'waiting' : 'running';
        $run->save();

        return $run;
    }

    // Follow-up question after a run finished
    public function reply(Run $run, string $text): Run
    {
        $messages = $run->messages;
        if ((end($messages)['role'] ?? '') !== 'assistant') {
            return $run;
        }
        $messages[] = ['role' => 'user', 'content' => $text];
        $run->update(['messages' => $messages, 'status' => 'running', 'error' => null]);
        $this->log($run, 'user', null, null, ['text' => Str::limit($text, 4000)]);

        return $run;
    }

    // Server-side loop for webhooks, triggers and the API; stops at approvals
    public function runToEnd(Run $run, string $apiKey, int $maxCalls = 12): Run
    {
        for ($i = 0; $i < $maxCalls && $run->status === 'running'; $i++) {
            $run = $this->advance($run, $apiKey);
        }

        return $run;
    }

    /**
     * @param  list<array<string, mixed>>  $content
     * @param  array<string, ToolDef>  $tools
     */
    private function handleToolUse(Run $run, array $content, array $tools): void
    {
        $pending = [];
        foreach ($content as $block) {
            if (($block['type'] ?? '') !== 'tool_use') {
                continue;
            }
            $input = is_array($block['input'] ?? null) ? $block['input'] : [];
            $def = $tools[$block['name']] ?? null;
            $item = ['id' => $block['id'], 'name' => $block['name'], 'input' => $input];

            if (! $def) {
                $step = $this->log($run, 'tool', null, $block['id'], $input, 'This tool is blocked or not available.', 'blocked', $block['name']);
                $pending[] = $item + ['status' => 'done', 'result' => 'This tool is blocked or not available.', 'error' => true, 'step_id' => $step->id];
            } elseif ($def->rule === 'ask') {
                $step = $this->log($run, 'approval', $def, $block['id'], $input, null, 'waiting');
                $pending[] = $item + ['status' => 'waiting', 'step_id' => $step->id, 'label' => $def->label, 'system' => $def->system, 'schema' => $def->schema];
            } else {
                $result = $this->runToolTimed($def, $input, $ms);
                $step = $this->log($run, 'tool', $def, $block['id'], $input, $result->content, $result->error ? 'error' : 'ok', null, $ms);
                $pending[] = $item + ['status' => 'done', 'result' => $result->content, 'error' => $result->error, 'step_id' => $step->id];
            }
        }
        $run->pending = $pending;
        $waiting = collect($pending)->contains('status', 'waiting');
        $run->status = $waiting ? 'waiting' : 'running';
        if (! $waiting) {
            $this->flushPending($run);
        }
        $run->save();
    }

    // All tool results go back together in one user message
    private function flushPending(Run $run): void
    {
        $limit = config('agent.tool_result_limit');
        $results = array_map(fn ($p) => [
            'type' => 'tool_result',
            'tool_use_id' => $p['id'],
            'content' => mb_substr((string) $p['result'], 0, $limit),
            'is_error' => (bool) ($p['error'] ?? false),
        ], $run->pending ?? []);
        $messages = $run->messages;
        $messages[] = ['role' => 'user', 'content' => $results];
        $run->messages = $messages;
        $run->pending = null;
    }

    /** @param  array<string, mixed>  $input */
    private function runTool(ToolDef $def, array $input): ToolResult
    {
        return $this->runToolTimed($def, $input, $ms);
    }

    /** @param  array<string, mixed>  $input */
    private function runToolTimed(ToolDef $def, array $input, ?int &$ms): ToolResult
    {
        $start = microtime(true);
        try {
            $missing = Schema::missing($def->schema, $input);
            $result = $missing ? ToolResult::error($missing) : ($def->run)($input);
        } catch (BlockedRequest $e) {
            $result = ToolResult::error('Blocked: '.$e->getMessage());
        } catch (Throwable $e) {
            report($e);
            $result = ToolResult::error(self::safeError($e));
        }
        $ms = (int) round((microtime(true) - $start) * 1000);

        return $result->limited(config('agent.tool_result_limit'));
    }

    private function finish(Run $run, string $status, ?string $note = null): void
    {
        if ($note) {
            $this->log($run, $status === 'failed' ? 'error' : 'note', null, null, null, $note);
        }
        $run->fill(['status' => $status, 'error' => $status === 'failed' ? $note : null])->save();
    }

    /** @param  array<string, mixed>|null  $input */
    private function log(Run $run, string $kind, ?ToolDef $def, ?string $toolUseId, ?array $input, ?string $output = null, string $status = 'ok', ?string $tool = null, ?int $ms = null): RunStep
    {
        return RunStep::query()->create([
            'run_id' => $run->id, 'kind' => $kind,
            'tool' => $def->label ?? $tool, 'system' => $def?->system,
            'tool_use_id' => $toolUseId, 'input' => $input,
            'output' => $output !== null ? Mask::secrets(mb_substr($output, 0, 4000)) : null,
            'status' => $status, 'ms' => $ms,
        ]);
    }

    public static function safeError(Throwable $e): string
    {
        $msg = Mask::secrets($e->getMessage());
        if (str_contains($msg, 'authentication_error') || str_contains($msg, 'invalid x-api-key')) {
            return 'The Claude API key was not accepted.';
        }
        if (str_contains($msg, 'rate_limit') || str_contains($msg, 'overloaded')) {
            return 'Claude is busy right now. Try again in a minute.';
        }

        return Str::limit($msg, 300);
    }
}
