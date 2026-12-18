<?php

namespace App\Agent\Connectors;

use App\Agent\Net\SafeHttp;
use App\Models\Connector;
use RuntimeException;

// Shopify Admin GraphQL with a custom app token from the store admin
class Shopify
{
    public const FIELDS = [
        'shop' => 'Store address (yourstore.myshopify.com)',
        'token' => 'Admin API access token',
        'api_secret' => 'API secret key (for webhooks, optional)',
    ];

    public function __construct(private SafeHttp $http) {}

    public function test(Connector $c): string
    {
        return (string) ($this->query($c, '{ shop { name } }')['shop']['name'] ?? 'Connected');
    }

    /** @return list<array<string, mixed>> */
    public function orders(Connector $c, string $search): array
    {
        $data = $this->query($c, 'query($q: String) { orders(first: 5, query: $q, sortKey: CREATED_AT, reverse: true) { nodes {
            name createdAt displayFinancialStatus displayFulfillmentStatus
            totalPriceSet { shopMoney { amount currencyCode } }
            customer { displayName email }
            fulfillments { trackingInfo { company number url } }
            lineItems(first: 10) { nodes { title quantity } }
        } } }', ['q' => $search]);

        return $data['orders']['nodes'] ?? [];
    }

    /** @return list<array<string, mixed>> */
    public function products(Connector $c, string $search): array
    {
        $data = $this->query($c, 'query($q: String) { products(first: 10, query: $q) { nodes {
            title status totalInventory onlineStoreUrl
            priceRangeV2 { minVariantPrice { amount currencyCode } }
        } } }', ['q' => $search]);

        return $data['products']['nodes'] ?? [];
    }

    /** @return list<array<string, mixed>> */
    public function customers(Connector $c, string $search): array
    {
        $data = $this->query($c, 'query($q: String) { customers(first: 5, query: $q) { nodes {
            id displayName email phone numberOfOrders
        } } }', ['q' => $search]);

        return $data['customers']['nodes'] ?? [];
    }

    /** @return list<array<string, mixed>> */
    public function abandonedCheckouts(Connector $c): array
    {
        $data = $this->query($c, '{ abandonedCheckouts(first: 10, reverse: true) { nodes {
            id createdAt abandonedCheckoutUrl
            customer { displayName email phone }
            totalPriceSet { shopMoney { amount currencyCode } }
            lineItems(first: 5) { nodes { title quantity } }
        } } }');

        return $data['abandonedCheckouts']['nodes'] ?? [];
    }

    /** @param  array<string, string|null>  $fields */
    public function createCustomer(Connector $c, array $fields): string
    {
        $data = $this->query($c, 'mutation($input: CustomerInput!) { customerCreate(input: $input) { customer { id } userErrors { message } } }', [
            'input' => array_filter(['firstName' => $fields['first_name'] ?? null, 'lastName' => $fields['last_name'] ?? null, 'email' => $fields['email'] ?? null, 'phone' => $fields['phone'] ?? null, 'note' => $fields['note'] ?? null]),
        ]);
        $errors = $data['customerCreate']['userErrors'] ?? [];
        if ($errors !== []) {
            throw new RuntimeException('Shopify: '.$errors[0]['message']);
        }

        return (string) ($data['customerCreate']['customer']['id'] ?? '');
    }

    public static function validSignature(string $body, ?string $header, ?string $secret): bool
    {
        return $secret && $header && hash_equals(base64_encode(hash_hmac('sha256', $body, $secret, true)), $header);
    }

    /**
     * @param  array<string, mixed>  $vars
     * @return array<string, mixed>
     */
    private function query(Connector $c, string $query, array $vars = []): array
    {
        $shop = strtolower(trim((string) $c->secret('shop')));
        if (! preg_match('/^[a-z0-9][a-z0-9-]*\.myshopify\.com$/', $shop)) {
            throw new RuntimeException('Shopify: the store address must look like yourstore.myshopify.com.');
        }
        $version = config('agent.shopify_api_version');
        $response = $this->http->send('POST', "https://{$shop}/admin/api/{$version}/graphql.json", [
            'X-Shopify-Access-Token' => (string) $c->secret('token'),
        ], ['query' => $query, 'variables' => (object) $vars], config('agent.connector_hosts.shopify'));

        if ($response->failed()) {
            throw new RuntimeException("Shopify: HTTP {$response->status()}");
        }
        if ($response->json('errors')) {
            throw new RuntimeException('Shopify: '.($response->json('errors.0.message') ?? 'query failed'));
        }

        return $response->json('data') ?? [];
    }
}
