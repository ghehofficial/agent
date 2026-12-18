<?php

namespace App\Agent\Llm;

use Anthropic\Client;
use GuzzleHttp\Client as Guzzle;

class AnthropicLlm implements Llm
{
    public function create(string $apiKey, array $params): array
    {
        $client = new Client(apiKey: $apiKey, requestOptions: [
            'transporter' => new Guzzle(['timeout' => 110, 'connect_timeout' => 10]),
            'maxRetries' => 1,
        ]);

        $message = $client->messages->create(...$params);
        $wire = json_decode((string) json_encode($message), true);

        return [
            'content' => $wire['content'] ?? [],
            'stop_reason' => $wire['stop_reason'] ?? null,
            'usage' => $wire['usage'] ?? [],
        ];
    }
}
