<?php

namespace A17\TwillSecurityHeaders\Services\Sri;

use Illuminate\Support\Facades\Config;

class UrlGuard
{
    public function __construct(protected DnsResolver $dns)
    {
    }

    /**
     * Static checks only, no network. Returns the lower-case host.
     */
    public static function check(string $url): string
    {
        $parts = parse_url($url);

        if ($parts === false || !isset($parts['scheme'], $parts['host'])) {
            throw new AssetFetchException('Upstream URL is not valid.');
        }

        if (strtolower($parts['scheme']) !== 'https') {
            throw new AssetFetchException('Upstream URL must use https.');
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            throw new AssetFetchException('Upstream URL must not contain credentials.');
        }

        if (isset($parts['port']) && $parts['port'] !== 443) {
            throw new AssetFetchException('Upstream URL must use port 443.');
        }

        $host = strtolower($parts['host']);

        if (filter_var(trim($host, '[]'), FILTER_VALIDATE_IP) !== false) {
            throw new AssetFetchException('Upstream host must be a name, not an IP address.');
        }

        $allowed = array_map(
            fn($h) => is_string($h) ? strtolower($h) : '',
            Config::array('twill-security-headers.sri.allowed_hosts', []),
        );

        if (!in_array($host, $allowed, true)) {
            throw new AssetFetchException("Upstream host {$host} is not in sri.allowed_hosts.");
        }

        return $host;
    }

    /**
     * check() plus DNS: refuses unless every address is public.
     *
     * @return array{0: string, 1: string} host and the address to pin
     */
    public function resolve(string $url): array
    {
        $host = static::check($url);

        $addresses = $this->dns->resolve($host);

        if ($addresses === []) {
            throw new AssetFetchException("Host {$host} did not resolve.");
        }

        foreach ($addresses as $ip) {
            if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE) === false) {
                throw new AssetFetchException("Host {$host} resolves to a non-public address.");
            }

            $packed = inet_pton($ip);
            if ($packed === false) {
                throw new AssetFetchException("Host {$host} resolves to an invalid address.");
            }
            $first = ord($packed[0]);
            $isV6 = str_contains($ip, ':');
            if (($isV6 && ($first & 0xe0) !== 0x20) || (!$isV6 && $first >= 224)) {
                throw new AssetFetchException("Host {$host} resolves to a non-public address.");
            }
        }

        return [$host, $addresses[0]];
    }
}
