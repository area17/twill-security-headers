<?php

namespace A17\TwillSecurityHeaders\Services\Sri;

class DnsResolver
{
    /**
     * @return list<string> every A and AAAA address for the host; empty when none.
     */
    public function resolve(string $host): array
    {
        $records = @dns_get_record($host, DNS_A | DNS_AAAA);

        if (!is_array($records)) {
            return [];
        }

        $addresses = [];

        foreach ($records as $record) {
            $ip = $record['ip'] ?? ($record['ipv6'] ?? null);

            if (is_string($ip) && $ip !== '') {
                $addresses[] = $ip;
            }
        }

        return $addresses;
    }
}
