<?php

declare(strict_types=1);

namespace App\Support\Dns;

final class NativeDnsResolver implements DnsResolver
{
    public function txt(string $host): array
    {
        return $this->values($host, DNS_TXT, 'txt');
    }

    public function cname(string $host): array
    {
        return array_map(
            fn (string $target): string => strtolower(rtrim($target, '.')),
            $this->values($host, DNS_CNAME, 'target'),
        );
    }

    public function addresses(string $host): array
    {
        return [...$this->values($host, DNS_A, 'ip'), ...$this->values($host, DNS_AAAA, 'ipv6')];
    }

    /** @return list<string> */
    private function values(string $host, int $type, string $field): array
    {
        // A missing record raises a warning rather than returning an empty list.
        $records = @dns_get_record($host.'.', $type);

        return $records === false ? [] : array_map(strval(...), array_column($records, $field));
    }
}
