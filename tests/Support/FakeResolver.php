<?php

namespace Tests\Support;

use App\Agent\Net\HostResolver;

// DNS answers chosen by the test
class FakeResolver extends HostResolver
{
    /** @param  array<string, list<string>>  $map */
    public function __construct(public array $map = []) {}

    public function resolve(string $host): array
    {
        return $this->map[$host] ?? ['93.184.216.34'];
    }
}
