<?php

namespace App\Agent\Tools;

use App\Agent\Import\McpClient;
use App\Agent\Leads\LeadTools;
use App\Agent\Net\SafeHttp;
use App\Agent\Samples\SampleSystems;
use App\Models\Connector;
use App\Models\Lead;
use App\Models\Run;
use App\Models\System;
use App\Models\Tool;

/**
 * The tools one run may use: its systems (minus blocked tools), the
 * workspace's connectors it asked for, and lead tools for lead replies.
 */
class ToolRegistry
{
    public function __construct(
        private SampleSystems $samples,
        private OpenApiExecutor $openApi,
        private SafeHttp $http,
        private ConnectorTools $connectors,
        private LeadTools $leadTools,
    ) {}

    /** @return array<string, ToolDef> */
    public function forRun(Run $run): array
    {
        $defs = [];
        $systems = System::query()->with('tools')->whereIn('id', $run->system_ids ?? [])
            ->where(fn ($q) => $q->whereNull('user_id')->when($run->user_id, fn ($q) => $q->orWhere('user_id', $run->user_id)))
            ->get();

        foreach ($systems as $system) {
            foreach ($system->tools as $tool) {
                if ($tool->rule === 'block') {
                    continue;
                }
                $name = $this->uniqueName($system->slug.'__'.$tool->name, $defs);
                $defs[$name] = new ToolDef(
                    $name, $tool->name, $system->name, $tool->rule, (string) $tool->description, $tool->input_schema,
                    fn (array $in) => $this->execute($system, $tool, $in, $run),
                );
            }
        }

        if ($run->user_id) {
            $kinds = (array) ($run->context['connectors'] ?? []);
            $connectors = Connector::query()->where('user_id', $run->user_id)->whereIn('kind', $kinds)->get();
            foreach ($connectors as $c) {
                foreach ($this->connectors->for($c) as $def) {
                    $defs[$def->name] = $def;
                }
            }
            if ($leadId = $run->context['lead_id'] ?? null) {
                $lead = Lead::query()->where('user_id', $run->user_id)->whereKey($leadId)->first();
                foreach ($lead ? $this->leadTools->for($lead, $run) : [] as $def) {
                    $defs[$def->name] = $def;
                }
            }
        }

        return $defs;
    }

    /** @param  array<string, mixed>  $in */
    private function execute(System $system, Tool $tool, array $in, Run $run): ToolResult
    {
        return match ($system->kind) {
            'sample' => $this->samples->execute($system->slug, $tool->name, $in, self::visitorKey($run)),
            'openapi' => $this->openApi->execute($tool, $in),
            'mcp' => (new McpClient($this->http, (string) $system->base_url,
                $system->auth_header && $system->auth_value ? [$system->auth_header => $system->auth_value] : []))->call($tool->name, $in),
            default => ToolResult::error('Unknown system type.'),
        };
    }

    public static function visitorKey(Run $run): string
    {
        return $run->user_id ? 'u'.$run->user_id : (string) $run->visitor;
    }

    /** @param  array<string, ToolDef>  $defs */
    private function uniqueName(string $raw, array $defs): string
    {
        $name = substr((string) preg_replace('/[^A-Za-z0-9_-]/', '_', $raw), 0, 60);
        $candidate = $name;
        for ($i = 2; isset($defs[$candidate]); $i++) {
            $candidate = substr($name, 0, 57).'_'.$i;
        }

        return $candidate;
    }
}
