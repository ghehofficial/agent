<?php

namespace App\Agent\Import;

use App\Agent\Net\SafeHttp;
use App\Models\System;
use App\Models\Tool;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class McpImporter
{
    public function __construct(private SafeHttp $http) {}

    public function import(User $user, string $name, string $url, ?string $authHeader, ?string $authValue): System
    {
        $headers = $authHeader && $authValue ? [$authHeader => $authValue] : [];
        $tools = (new McpClient($this->http, $url, $headers))->listTools();

        return DB::transaction(function () use ($user, $name, $url, $authHeader, $authValue, $tools) {
            $system = System::query()->create([
                'user_id' => $user->id, 'kind' => 'mcp',
                'slug' => Str::limit(Str::slug($name, '_'), 20, '') ?: 'mcp',
                'name' => $name ?: 'MCP server', 'base_url' => $url,
                'auth_header' => $authHeader ?: null, 'auth_value' => $authValue ?: null, 'source' => $url,
            ]);
            foreach ($tools as $t) {
                if (! isset($t['name']) || ! preg_match('/^[A-Za-z0-9_-]{1,64}$/', $t['name'])) {
                    continue;
                }
                $hints = $t['annotations'] ?? [];
                Tool::query()->updateOrCreate(['system_id' => $system->id, 'name' => $t['name']], [
                    'description' => Str::limit((string) ($t['description'] ?? $t['name']), 500, ''),
                    'input_schema' => $t['inputSchema'] ?? ['type' => 'object', 'properties' => (object) []],
                    'rule' => ($hints['readOnlyHint'] ?? false) ? 'allow' : (($hints['destructiveHint'] ?? false) ? 'block' : 'ask'),
                ]);
            }

            return $system;
        });
    }
}
