<?php

namespace App\Agent\Import;

use App\Agent\Net\SafeHttp;
use App\Models\System;
use App\Models\Tool;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Turns an OpenAPI 3 or Swagger 2 JSON spec into tools. Reads are allowed,
 * deletes are blocked and everything else asks first, until the user changes it.
 */
class OpenApiImporter
{
    private const METHODS = ['get', 'post', 'put', 'patch', 'delete'];

    private const MAX_TOOLS = 100;

    /** @var array<string, mixed> */
    private array $spec = [];

    public function __construct(private SafeHttp $http) {}

    public function fetch(string $url): string
    {
        $response = $this->http->send('GET', $url, ['Accept' => 'application/json']);
        if (! $response->successful()) {
            throw new InvalidArgumentException("The spec URL answered with HTTP {$response->status()}.");
        }
        if (strlen($response->body()) > 2_000_000) {
            throw new InvalidArgumentException('The spec is larger than 2 MB.');
        }

        return $response->body();
    }

    public function import(User $user, string $name, string $json, ?string $baseUrl, ?string $authHeader, ?string $authValue, ?string $sourceUrl = null): System
    {
        $spec = json_decode($json, true, 64);
        if (! is_array($spec) || ! isset($spec['paths']) || ! is_array($spec['paths'])) {
            throw new InvalidArgumentException('This is not an OpenAPI or Swagger spec in JSON. YAML specs: convert them to JSON first.');
        }
        $this->spec = $spec;

        $base = $baseUrl ?: $this->serverUrl($sourceUrl);
        if (! $base || ! str_starts_with($base, 'https://')) {
            throw new InvalidArgumentException('Set the API base URL (it must start with https://).');
        }
        $this->http->check($base);

        $tools = $this->tools();
        if ($tools === []) {
            throw new InvalidArgumentException('The spec has no operations.');
        }

        return DB::transaction(function () use ($user, $name, $base, $authHeader, $authValue, $sourceUrl, $tools) {
            $system = System::query()->create([
                'user_id' => $user->id, 'kind' => 'openapi',
                'slug' => Str::limit(Str::slug($name, '_'), 20, '') ?: 'api',
                'name' => $name ?: ($this->spec['info']['title'] ?? 'API'),
                'base_url' => rtrim($base, '/'), 'auth_header' => $authHeader ?: null,
                'auth_value' => $authValue ?: null, 'source' => $sourceUrl,
            ]);
            foreach ($tools as $t) {
                Tool::query()->create(['system_id' => $system->id] + $t);
            }

            return $system;
        });
    }

    /** @return list<array<string, mixed>> */
    public function tools(): array
    {
        $out = [];
        $names = [];
        foreach ($this->spec['paths'] as $path => $ops) {
            if (! is_array($ops)) {
                continue;
            }
            $shared = $ops['parameters'] ?? [];
            foreach (self::METHODS as $method) {
                if (! isset($ops[$method]) || ! is_array($ops[$method]) || count($out) >= self::MAX_TOOLS) {
                    continue;
                }
                $op = $ops[$method];
                $name = $this->name($op['operationId'] ?? "{$method}_{$path}", $names);
                $names[] = $name;
                [$schema, $meta] = $this->schema(array_merge($shared, $op['parameters'] ?? []), $op);

                $out[] = [
                    'name' => $name,
                    'description' => Str::limit(trim(($op['summary'] ?? '').' '.($op['description'] ?? '')) ?: strtoupper($method)." {$path}", 500, ''),
                    'method' => strtoupper($method),
                    'path' => $path,
                    'input_schema' => $schema,
                    'meta' => $meta,
                    'rule' => match ($method) {
                        'get' => 'allow', 'delete' => 'block', default => 'ask'
                    },
                ];
            }
        }

        return $out;
    }

    /**
     * @param  list<mixed>  $params
     * @param  array<string, mixed>  $op
     * @return array{0: array<string, mixed>, 1: array<string, mixed>}
     */
    private function schema(array $params, array $op): array
    {
        $props = [];
        $required = [];
        $meta = ['params' => [], 'body' => false];

        foreach ($params as $p) {
            $p = $this->deref($p);
            if (! is_array($p) || ! in_array($p['in'] ?? '', ['path', 'query'], true) || ! isset($p['name'])) {
                continue;
            }
            $schema = $this->clean($this->deref($p['schema'] ?? ['type' => $p['type'] ?? 'string']));
            if (! empty($p['description'])) {
                $schema['description'] = Str::limit((string) $p['description'], 300, '');
            }
            $props[$p['name']] = $schema;
            $meta['params'][] = ['name' => $p['name'], 'in' => $p['in']];
            if (($p['required'] ?? false) || $p['in'] === 'path') {
                $required[] = $p['name'];
            }
        }

        // OpenAPI 3 body, or a Swagger 2 "in: body" parameter
        $body = $this->deref($op['requestBody'] ?? null);
        $bodySchema = $body['content']['application/json']['schema'] ?? null;
        foreach ($params as $p) {
            $p = $this->deref($p);
            if (is_array($p) && ($p['in'] ?? '') === 'body') {
                $bodySchema = $p['schema'] ?? null;
                $body = ['required' => $p['required'] ?? false];
            }
        }
        if (is_array($bodySchema)) {
            $props['body'] = $this->clean($this->deref($bodySchema)) + ['description' => 'JSON request body'];
            $meta['body'] = true;
            if ($body['required'] ?? false) {
                $required[] = 'body';
            }
        }

        return [['type' => 'object', 'properties' => (object) $props, 'required' => array_values(array_unique($required))], $meta];
    }

    private function deref(mixed $node, int $depth = 0): mixed
    {
        if (! is_array($node) || ! isset($node['$ref']) || ! is_string($node['$ref']) || $depth > 8) {
            return $node;
        }
        if (! str_starts_with($node['$ref'], '#/')) {
            return ['type' => 'object'];
        }
        $target = $this->spec;
        foreach (explode('/', substr($node['$ref'], 2)) as $key) {
            $key = str_replace(['~1', '~0'], ['/', '~'], $key);
            if (! is_array($target) || ! array_key_exists($key, $target)) {
                return ['type' => 'object'];
            }
            $target = $target[$key];
        }

        return $this->deref($target, $depth + 1);
    }

    /**
     * Keep the JSON Schema keywords models understand, resolving refs as we go.
     *
     * @return array<string, mixed>
     */
    private function clean(mixed $s, int $depth = 0): array
    {
        $s = $this->deref($s);
        if (! is_array($s) || $depth > 5) {
            return ['type' => 'object'];
        }
        $out = [];
        foreach (['type', 'description', 'enum', 'format', 'minimum', 'maximum', 'default', 'required'] as $k) {
            if (array_key_exists($k, $s)) {
                $out[$k] = $k === 'description' ? Str::limit((string) $s[$k], 300, '') : $s[$k];
            }
        }
        if (isset($out['type']) && is_array($out['type'])) {
            $out['type'] = array_values(array_filter($out['type'], fn ($t) => $t !== 'null'))[0] ?? 'string';
        }
        if (isset($s['properties']) && is_array($s['properties'])) {
            $out['type'] = 'object';
            $props = [];
            foreach (array_slice($s['properties'], 0, 60, true) as $k => $v) {
                $props[$k] = $this->clean($v, $depth + 1);
            }
            $out['properties'] = (object) $props;
        }
        if (isset($s['items'])) {
            $out['items'] = $this->clean($s['items'], $depth + 1);
        }
        foreach (['anyOf', 'oneOf', 'allOf'] as $k) {
            if (isset($s[$k]) && is_array($s[$k])) {
                $out['anyOf'] = array_map(fn ($x) => $this->clean($x, $depth + 1), array_slice($s[$k], 0, 8));
            }
        }
        if (isset($out['required']) && ! is_array($out['required'])) {
            unset($out['required']);
        }

        return $out ?: ['type' => 'string'];
    }

    private function serverUrl(?string $sourceUrl): ?string
    {
        $url = $this->spec['servers'][0]['url'] ?? null;
        if (is_string($url) && str_starts_with($url, 'https://')) {
            return $url;
        }
        if (isset($this->spec['host'])) {
            return 'https://'.$this->spec['host'].($this->spec['basePath'] ?? '');
        }
        if ($sourceUrl && is_string($url) && str_starts_with($url, '/')) {
            $p = parse_url($sourceUrl);

            return 'https://'.($p['host'] ?? '').$url;
        }

        return null;
    }

    /** @param  list<string>  $taken */
    private function name(string $raw, array $taken): string
    {
        $name = trim((string) preg_replace('/[^A-Za-z0-9_]+/', '_', $raw), '_');
        $name = Str::limit($name !== '' ? $name : 'operation', 50, '');
        $candidate = $name;
        for ($i = 2; in_array($candidate, $taken, true); $i++) {
            $candidate = "{$name}_{$i}";
        }

        return $candidate;
    }
}
