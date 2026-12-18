<?php

namespace App\Agent\Connectors;

use App\Agent\Net\SafeHttp;
use App\Models\Connector;
use RuntimeException;

// WhatsApp Cloud API on the business's own Meta app
class WhatsApp
{
    public const FIELDS = [
        'phone_number_id' => 'Phone number ID',
        'waba_id' => 'WhatsApp Business Account ID',
        'token' => 'Access token (system user, permanent)',
        'app_secret' => 'App secret',
    ];

    public function __construct(private SafeHttp $http) {}

    public function test(Connector $c): string
    {
        $data = $this->call($c, 'GET', (string) $c->secret('phone_number_id').'?fields=display_phone_number,verified_name');

        return trim(($data['verified_name'] ?? '').' '.($data['display_phone_number'] ?? ''));
    }

    public function sendText(Connector $c, string $to, string $text): string
    {
        $data = $this->call($c, 'POST', $c->secret('phone_number_id').'/messages', [
            'messaging_product' => 'whatsapp', 'recipient_type' => 'individual',
            'to' => preg_replace('/\D+/', '', $to), 'type' => 'text',
            'text' => ['preview_url' => false, 'body' => mb_substr($text, 0, 4000)],
        ]);

        return (string) ($data['messages'][0]['id'] ?? '');
    }

    public function sendTemplate(Connector $c, string $to, string $template, string $language = 'en'): string
    {
        $data = $this->call($c, 'POST', $c->secret('phone_number_id').'/messages', [
            'messaging_product' => 'whatsapp', 'to' => preg_replace('/\D+/', '', $to), 'type' => 'template',
            'template' => ['name' => $template, 'language' => ['code' => $language]],
        ]);

        return (string) ($data['messages'][0]['id'] ?? '');
    }

    // Meta signs each webhook with the app secret
    public static function validSignature(string $body, ?string $header, ?string $secret): bool
    {
        if (! $secret || ! $header || ! str_starts_with($header, 'sha256=')) {
            return false;
        }

        return hash_equals('sha256='.hash_hmac('sha256', $body, $secret), $header);
    }

    /**
     * Incoming text messages from a webhook payload.
     *
     * @param  array<string, mixed>  $payload
     * @return list<array{phone_number_id: string, from: string, name: ?string, id: string, text: string}>
     */
    public static function messages(array $payload): array
    {
        $out = [];
        foreach ($payload['entry'] ?? [] as $entry) {
            foreach ($entry['changes'] ?? [] as $change) {
                $value = $change['value'] ?? [];
                $names = collect($value['contacts'] ?? [])->mapWithKeys(fn ($c) => [($c['wa_id'] ?? '') => $c['profile']['name'] ?? null]);
                foreach ($value['messages'] ?? [] as $m) {
                    $text = match ($m['type'] ?? '') {
                        'text' => $m['text']['body'] ?? '',
                        'button' => $m['button']['text'] ?? '',
                        'interactive' => $m['interactive']['button_reply']['title'] ?? $m['interactive']['list_reply']['title'] ?? '',
                        default => '['.($m['type'] ?? 'message').' received]',
                    };
                    $out[] = [
                        'phone_number_id' => (string) ($value['metadata']['phone_number_id'] ?? ''),
                        'from' => (string) ($m['from'] ?? ''), 'name' => $names[$m['from'] ?? ''] ?? null,
                        'id' => (string) ($m['id'] ?? ''), 'text' => (string) $text,
                    ];
                }
            }
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>|null  $json
     * @return array<string, mixed>
     */
    private function call(Connector $c, string $method, string $path, ?array $json = null): array
    {
        $version = config('agent.meta_graph_version');
        $response = $this->http->send($method, "https://graph.facebook.com/{$version}/{$path}", [
            'Authorization' => 'Bearer '.$c->secret('token'),
        ], $json, config('agent.connector_hosts.whatsapp'));

        if ($response->failed()) {
            throw new RuntimeException('WhatsApp: '.($response->json('error.message') ?? "HTTP {$response->status()}"));
        }

        return $response->json() ?? [];
    }
}
