<?php

namespace App\Agent\Tools;

use App\Agent\Net\SafeHttp;
use App\Models\Tool;

class OpenApiExecutor
{
    public function __construct(private SafeHttp $http) {}

    /** @param  array<string, mixed>  $in */
    public function execute(Tool $tool, array $in): ToolResult
    {
        $system = $tool->system;
        $path = (string) $tool->path;
        $query = [];

        foreach ($tool->meta['params'] ?? [] as $p) {
            if (! array_key_exists($p['name'], $in)) {
                continue;
            }
            $value = $in[$p['name']];
            if ($p['in'] === 'path') {
                $path = str_replace('{'.$p['name'].'}', rawurlencode((string) (is_scalar($value) ? $value : json_encode($value))), $path);
            } else {
                $query[$p['name']] = is_bool($value) ? ($value ? 'true' : 'false') : $value;
            }
        }
        if (preg_match('/\{[^}]+\}/', $path)) {
            return ToolResult::error('Missing a value for '.$path);
        }

        $url = rtrim((string) $system->base_url, '/').'/'.ltrim($path, '/');
        if ($query !== []) {
            $url .= '?'.http_build_query($query);
        }
        $headers = $system->auth_header && $system->auth_value ? [$system->auth_header => $system->auth_value] : [];
        $body = ($tool->meta['body'] ?? false) ? ($in['body'] ?? null) : null;

        $response = $this->http->send((string) $tool->method, $url, $headers, $body);
        $text = "HTTP {$response->status()}\n".$response->body();

        return $response->failed() ? ToolResult::error($text) : ToolResult::text($text);
    }
}
