<?php

declare(strict_types=1);

namespace App\Support\Dns;

interface DnsResolver
{
    /** @return list<string> */
    public function txt(string $host): array;

    /** @return list<string> */
    public function cname(string $host): array;

    /** @return list<string> IPv4 and IPv6 addresses */
    public function addresses(string $host): array;
}
