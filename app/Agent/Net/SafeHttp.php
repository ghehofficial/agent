<?php

namespace App\Agent\Net;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Every outbound call from tools goes through here. HTTPS on 443 only, no
 * redirects, no private or local addresses, never the server's own hosts,
 * and the checked IP is pinned so DNS cannot change between check and call.
 */
class SafeHttp
{
    public function __construct(private HostResolver $resolver) {}

    /**
     * @param  list<string>|null  $allowHosts  exact hosts, or "*.example.com"
     * @param  array<string, string>  $headers
     */
    public function send(string $method, string $url, array $headers = [], mixed $json = null, ?array $allowHosts = null, ?string $body = null): Response
    {
        [$host, $ip] = $this->check($url, $allowHosts);

        $request = $this->client($host, $ip)->withHeaders($headers);
        $options = $json !== null ? ['json' => $json] : ($body !== null ? ['body' => $body] : []);

        $response = $request->send(strtoupper($method), $url, $options);

        if ($response->redirect()) {
            throw new BlockedRequest('The server answered with a redirect, which is not followed.');
        }

        return $response;
    }

    /**
     * @param  list<string>|null  $allowHosts
     * @return array{0: string, 1: string}
     */
    public function check(string $url, ?array $allowHosts = null): array
    {
        $parts = parse_url($url);
        $scheme = strtolower($parts['scheme'] ?? '');
        $host = strtolower(rtrim($parts['host'] ?? '', '.'));

        if ($scheme !== 'https' || $host === '') {
            throw new BlockedRequest('Only https:// addresses can be called.');
        }
        if (isset($parts['user']) || isset($parts['pass'])) {
            throw new BlockedRequest('Addresses with a username or password are not allowed.');
        }
        if (isset($parts['port']) && (int) $parts['port'] !== 443) {
            throw new BlockedRequest('Only port 443 can be called.');
        }
        if ($allowHosts !== null && ! self::hostMatches($host, $allowHosts)) {
            throw new BlockedRequest("Calls to {$host} are not allowed for this connector.");
        }
        if (self::hostMatches($host, config('agent.blocked_hosts', []), true)) {
            throw new BlockedRequest("{$host} can't be reached from the hosted demo.");
        }

        $ips = $this->resolver->resolve($host);
        if ($ips === []) {
            throw new BlockedRequest("{$host} could not be found.");
        }
        foreach ($ips as $ip) {
            if (! self::publicIp($ip)) {
                throw new BlockedRequest('This address is private and can\'t be reached from the hosted demo.');
            }
        }

        return [$host, $ips[0]];
    }

    public static function publicIp(string $ip): bool
    {
        if (in_array($ip, config('agent.blocked_ips', []), true)) {
            return false;
        }

        return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false
            && ! str_starts_with($ip, '100.64.') // carrier-grade NAT
            && ! str_starts_with(strtolower($ip), 'fd');
    }

    /** @param  list<string>  $patterns */
    public static function hostMatches(string $host, array $patterns, bool $withSubdomains = false): bool
    {
        foreach ($patterns as $p) {
            $p = strtolower(trim($p));
            if ($p === '') {
                continue;
            }
            if (str_starts_with($p, '*.')) {
                if (str_ends_with($host, substr($p, 1))) {
                    return true;
                }
            } elseif ($host === $p || ($withSubdomains && str_ends_with($host, '.'.$p))) {
                return true;
            }
        }

        return false;
    }

    private function client(string $host, string $ip): PendingRequest
    {
        $pin = str_contains($ip, ':') ? "[{$ip}]" : $ip;

        return Http::withOptions([
            'allow_redirects' => false,
            'curl' => [
                CURLOPT_RESOLVE => ["{$host}:443:{$pin}"],
                CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            ],
        ])->connectTimeout(5)->timeout(20)->acceptJson();
    }
}
