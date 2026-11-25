<?php

declare(strict_types=1);

namespace App\Support\Tenancy;

use App\Exceptions\Tenancy\TenantContextMissing;
use Closure;
use Illuminate\Contracts\Cache\Repository;

/** Cache whose keys always include the active restaurant, and that can be emptied for just one. */
final readonly class TenantCache
{
    public function __construct(private Repository $cache) {}

    /**
     * @template TValue
     *
     * @param  Closure(): TValue  $callback
     * @return TValue
     */
    public function remember(string $key, int $seconds, Closure $callback): mixed
    {
        return $this->cache->remember($this->key($key), $seconds, $callback);
    }

    public function forget(string $key): void
    {
        $this->cache->forget($this->key($key));
    }

    /** Works on every cache driver: old entries become unreachable and expire by themselves. */
    public function flush(): void
    {
        $this->cache->forever($this->versionKey(), bin2hex(random_bytes(8)));
    }

    private function key(string $key): string
    {
        return "tenant:{$this->tenantId()}:{$this->cache->get($this->versionKey(), '0')}:{$key}";
    }

    private function versionKey(): string
    {
        return "tenant:{$this->tenantId()}:version";
    }

    private function tenantId(): int
    {
        return (int) (tenant()?->getTenantKey() ?? throw TenantContextMissing::for(self::class));
    }
}
