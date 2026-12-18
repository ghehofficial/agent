<?php

use App\Agent\Net\BlockedRequest;
use App\Agent\Net\HostResolver;
use App\Agent\Net\SafeHttp;
use Tests\Support\FakeResolver;

function guard(array $dns = []): SafeHttp
{
    app()->instance(HostResolver::class, new FakeResolver($dns));

    return app(SafeHttp::class);
}

it('allows a public https address', function () {
    expect(guard()->check('https://api.example.com/v1/items'))->toBe(['api.example.com', '93.184.216.34']);
});

it('refuses unsafe addresses', function (string $url, array $dns = []) {
    expect(fn () => guard($dns)->check($url))->toThrow(BlockedRequest::class);
})->with([
    'plain http' => ['http://api.example.com'],
    'other port' => ['https://api.example.com:8443/x'],
    'userinfo' => ['https://user:pass@api.example.com'],
    'own host' => ['https://ghelys.com/api'],
    'own subdomain' => ['https://sainhali.ghelys.com/api'],
    'other own host' => ['https://www.doclys.net'],
    'localhost' => ['https://localhost/x'],
    'private ip' => ['https://intranet.example.com', ['intranet.example.com' => ['10.0.0.5']]],
    'loopback' => ['https://evil.example.com', ['evil.example.com' => ['127.0.0.1']]],
    'metadata' => ['https://meta.example.com', ['meta.example.com' => ['169.254.169.254']]],
    'cgnat' => ['https://cg.example.com', ['cg.example.com' => ['100.64.1.1']]],
    'ipv6 local' => ['https://v6.example.com', ['v6.example.com' => ['fd00::1']]],
    'one bad record' => ['https://mixed.example.com', ['mixed.example.com' => ['93.184.216.34', '192.168.1.1']]],
    'no dns' => ['https://none.example.com', ['none.example.com' => []]],
]);

it('keeps connectors to their own hosts', function () {
    $http = guard();

    expect($http->check('https://graph.facebook.com/v23.0/me', ['graph.facebook.com']))->toBeArray()
        ->and(fn () => $http->check('https://attacker.example.com', ['graph.facebook.com']))->toThrow(BlockedRequest::class)
        ->and($http->check('https://shop1.myshopify.com/admin', ['*.myshopify.com']))->toBeArray();
});

it('adds env hosts to the built-in block list', function () {
    expect(config('agent.blocked_hosts'))->toContain('ghelys.com', 'doclys.net', 'magnio.net', 'localhost');
});
