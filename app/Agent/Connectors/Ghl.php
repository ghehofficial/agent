<?php

namespace App\Agent\Connectors;

use App\Agent\Net\SafeHttp;
use App\Models\Connector;
use RuntimeException;

// GoHighLevel with a private integration token from the business's sub-account
class Ghl
{
    public const FIELDS = [
        'token' => 'Private integration token',
        'location_id' => 'Location (sub-account) ID',
    ];

    private const BASE = 'https://services.leadconnectorhq.com';

    public function __construct(private SafeHttp $http) {}

    public function test(Connector $c): string
    {
        $data = $this->call($c, 'GET', '/locations/'.rawurlencode((string) $c->secret('location_id')));

        return (string) ($data['location']['name'] ?? 'Connected');
    }

    /** @return list<array<string, mixed>> */
    public function findContacts(Connector $c, string $query): array
    {
        $data = $this->call($c, 'GET', '/contacts/?'.http_build_query(['locationId' => $c->secret('location_id'), 'query' => $query, 'limit' => 10]));

        return array_map(fn ($x) => array_intersect_key($x, array_flip(['id', 'contactName', 'firstName', 'lastName', 'phone', 'email', 'tags'])), $data['contacts'] ?? []);
    }

    /** @param  array<string, string|null>  $fields */
    public function upsertContact(Connector $c, array $fields): string
    {
        $data = $this->call($c, 'POST', '/contacts/upsert', array_filter([
            'locationId' => $c->secret('location_id'),
            'name' => $fields['name'] ?? null, 'phone' => $fields['phone'] ?? null,
            'email' => $fields['email'] ?? null, 'source' => $fields['source'] ?? config('agent.name'),
        ]));

        return (string) ($data['contact']['id'] ?? '');
    }

    public function addNote(Connector $c, string $contactId, string $body): void
    {
        $this->call($c, 'POST', '/contacts/'.rawurlencode($contactId).'/notes', ['body' => mb_substr($body, 0, 5000)]);
    }

    // Opens a deal when a pipeline is chosen in settings
    public function openOpportunity(Connector $c, string $contactId, string $name): void
    {
        $pipeline = $c->settings['pipeline_id'] ?? null;
        $stage = $c->settings['stage_id'] ?? null;
        if (! $pipeline || ! $stage) {
            return;
        }
        $this->call($c, 'POST', '/opportunities/', [
            'locationId' => $c->secret('location_id'), 'pipelineId' => $pipeline,
            'pipelineStageId' => $stage, 'contactId' => $contactId, 'name' => $name, 'status' => 'open',
        ]);
    }

    /**
     * @param  array<string, mixed>|null  $json
     * @return array<string, mixed>
     */
    private function call(Connector $c, string $method, string $path, ?array $json = null): array
    {
        $response = $this->http->send($method, self::BASE.$path, [
            'Authorization' => 'Bearer '.$c->secret('token'),
            'Version' => '2021-07-28',
        ], $json, config('agent.connector_hosts.ghl'));

        if ($response->failed()) {
            throw new RuntimeException('GoHighLevel: '.($response->json('message') ?? "HTTP {$response->status()}"));
        }

        return $response->json() ?? [];
    }
}
