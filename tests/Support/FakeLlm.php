<?php

namespace Tests\Support;

use App\Agent\Llm\Llm;
use RuntimeException;

// Scripted model replies, recording every request
class FakeLlm implements Llm
{
    /** @var list<array<string, mixed>> */
    public array $replies = [];

    /** @var list<array{key: string, params: array<string, mixed>}> */
    public array $calls = [];

    public function create(string $apiKey, array $params): array
    {
        $this->calls[] = ['key' => $apiKey, 'params' => $params];
        $reply = array_shift($this->replies);
        if ($reply === null) {
            throw new RuntimeException('No scripted reply left.');
        }

        return $reply + ['usage' => ['input_tokens' => 10, 'output_tokens' => 5]];
    }

    public static function text(string $text): array
    {
        return ['content' => [['type' => 'text', 'text' => $text]], 'stop_reason' => 'end_turn'];
    }

    /** @param  array<string, mixed>  $input */
    public static function tool(string $id, string $name, array $input): array
    {
        return ['content' => [['type' => 'tool_use', 'id' => $id, 'name' => $name, 'input' => $input]], 'stop_reason' => 'tool_use'];
    }
}
