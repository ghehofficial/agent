<?php

namespace App\Agent\Tools;

use Closure;

final class ToolDef
{
    /**
     * @param  array<string, mixed>  $schema
     * @param  Closure(array<string, mixed>): ToolResult  $run
     */
    public function __construct(
        public readonly string $name,
        public readonly string $label,
        public readonly string $system,
        public readonly string $rule,
        public readonly string $description,
        public readonly array $schema,
        public readonly Closure $run,
    ) {}

    /** @return array<string, mixed> */
    public function forApi(): array
    {
        return [
            'name' => $this->name,
            'description' => "[{$this->system}] {$this->description}",
            'input_schema' => Schema::normalize($this->schema),
        ];
    }
}
