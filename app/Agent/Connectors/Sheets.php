<?php

namespace App\Agent\Connectors;

use App\Agent\Net\SafeHttp;
use App\Models\Connector;
use Illuminate\Support\Facades\Cache;
use RuntimeException;

// Google Sheets with the business's own service account key
class Sheets
{
    public const FIELDS = [
        'service_account' => 'Service account key (JSON file contents)',
    ];

    public function __construct(private SafeHttp $http) {}

    public function test(Connector $c): string
    {
        $data = $this->call($c, 'GET', $this->sheetUrl($c).'?fields=properties.title');

        return (string) ($data['properties']['title'] ?? 'Connected');
    }

    /** @param  list<string|int|float|null>  $values */
    public function append(Connector $c, array $values): void
    {
        $range = rawurlencode(($c->settings['sheet_name'] ?? 'Sheet1').'!A1');
        $this->call($c, 'POST', $this->sheetUrl($c)."/values/{$range}:append?valueInputOption=USER_ENTERED&insertDataOption=INSERT_ROWS", [
            'values' => [array_map(fn ($v) => is_string($v) ? mb_substr($v, 0, 1000) : $v, $values)],
        ]);
    }

    /** @return list<list<string>> */
    public function read(Connector $c, int $rows = 20): array
    {
        $range = rawurlencode(($c->settings['sheet_name'] ?? 'Sheet1')."!A1:J{$rows}");
        $data = $this->call($c, 'GET', $this->sheetUrl($c)."/values/{$range}");

        return $data['values'] ?? [];
    }

    public static function serviceEmail(Connector $c): ?string
    {
        $key = json_decode((string) $c->secret('service_account'), true);

        return is_array($key) ? ($key['client_email'] ?? null) : null;
    }

    private function sheetUrl(Connector $c): string
    {
        $id = (string) ($c->settings['spreadsheet_id'] ?? '');
        if (! preg_match('/^[A-Za-z0-9_-]{10,}$/', $id)) {
            throw new RuntimeException('Google Sheets: set the spreadsheet ID first.');
        }

        return "https://sheets.googleapis.com/v4/spreadsheets/{$id}";
    }

    // Signs a JWT with the service account key and swaps it for an access token
    private function token(Connector $c): string
    {
        return Cache::remember("sheets.token.{$c->id}", 3000, function () use ($c) {
            $key = json_decode((string) $c->secret('service_account'), true);
            if (! is_array($key) || empty($key['client_email']) || empty($key['private_key'])) {
                throw new RuntimeException('Google Sheets: the service account key is not valid JSON.');
            }
            $now = time();
            $b64 = fn (string $s) => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
            $unsigned = $b64((string) json_encode(['alg' => 'RS256', 'typ' => 'JWT'])).'.'.$b64((string) json_encode([
                'iss' => $key['client_email'], 'scope' => 'https://www.googleapis.com/auth/spreadsheets',
                'aud' => 'https://oauth2.googleapis.com/token', 'iat' => $now, 'exp' => $now + 3600,
            ]));
            if (! openssl_sign($unsigned, $signature, $key['private_key'], OPENSSL_ALGO_SHA256)) {
                throw new RuntimeException('Google Sheets: could not sign with the service account key.');
            }
            $response = $this->http->send('POST', 'https://oauth2.googleapis.com/token', [
                'Content-Type' => 'application/x-www-form-urlencoded',
            ], null, config('agent.connector_hosts.sheets'), http_build_query([
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => $unsigned.'.'.$b64($signature),
            ]));
            if ($response->failed() || ! $response->json('access_token')) {
                throw new RuntimeException('Google Sheets: sign-in failed ('.($response->json('error_description') ?? $response->status()).').');
            }

            return (string) $response->json('access_token');
        });
    }

    /**
     * @param  array<string, mixed>|null  $json
     * @return array<string, mixed>
     */
    private function call(Connector $c, string $method, string $url, ?array $json = null): array
    {
        $response = $this->http->send($method, $url, ['Authorization' => 'Bearer '.$this->token($c)], $json, config('agent.connector_hosts.sheets'));
        if ($response->failed()) {
            throw new RuntimeException('Google Sheets: '.($response->json('error.message') ?? "HTTP {$response->status()}"));
        }

        return $response->json() ?? [];
    }
}
