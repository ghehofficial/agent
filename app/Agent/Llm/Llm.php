<?php

namespace App\Agent\Llm;

interface Llm
{
    /**
     * One Messages API call. Returns the response in wire format:
     * content (list of blocks), stop_reason, usage.
     *
     * @param  array<string, mixed>  $params
     * @return array{content: list<array<string, mixed>>, stop_reason: ?string, usage: array<string, int>}
     */
    public function create(string $apiKey, array $params): array;
}
