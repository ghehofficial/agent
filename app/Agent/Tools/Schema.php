<?php

namespace App\Agent\Tools;

// JSON Schema cleanup: decoded JSON turns {} into [], which the API rejects
final class Schema
{
    /** @return array<string, mixed> */
    public static function normalize(mixed $schema): array
    {
        $schema = is_array($schema) ? $schema : (array) $schema;
        $schema['type'] ??= 'object';
        if (($schema['type'] ?? null) === 'object') {
            $schema['properties'] = self::props($schema['properties'] ?? []);
        }

        return $schema;
    }

    private static function props(mixed $props): object
    {
        $props = is_object($props) ? (array) $props : (is_array($props) ? $props : []);
        $out = [];
        foreach ($props as $k => $v) {
            $v = is_object($v) ? (array) $v : (is_array($v) ? $v : []);
            if (($v['type'] ?? null) === 'object' || isset($v['properties'])) {
                $v['properties'] = self::props($v['properties'] ?? []);
            }
            if (isset($v['items']) && is_array($v['items']) && isset($v['items']['properties'])) {
                $v['items']['properties'] = self::props($v['items']['properties']);
            }
            $out[(string) $k] = $v;
        }

        return (object) $out;
    }

    /**
     * Light check of required fields before running a tool.
     *
     * @param  array<string, mixed>  $schema
     * @param  array<string, mixed>  $input
     */
    public static function missing(array $schema, array $input): ?string
    {
        foreach ((array) ($schema['required'] ?? []) as $field) {
            if (! array_key_exists($field, $input) || $input[$field] === '' || $input[$field] === null) {
                return "Missing required field: {$field}";
            }
        }

        return null;
    }
}
