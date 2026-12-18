<?php

namespace App\Agent\Net;

// Looks up a host's IPs; swapped out in tests
class HostResolver
{
    /** @return list<string> */
    public function resolve(string $host): array
    {
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return [$host];
        }

        $ips = [];
        foreach ([DNS_A, DNS_AAAA] as $type) {
            $records = @dns_get_record($host, $type) ?: [];
            foreach ($records as $r) {
                $ips[] = $r['ip'] ?? $r['ipv6'] ?? null;
            }
        }

        return array_values(array_unique(array_filter($ips)));
    }
}
