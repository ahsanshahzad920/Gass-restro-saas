<?php

declare(strict_types=1);

namespace App\Support\Tenancy;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Session\Session;
use Illuminate\Http\Request;

/** Reads and writes the "login as restaurant" state of the current session. */
final class Impersonation
{
    private const string KEY = 'impersonation';

    public function active(): bool
    {
        return $this->state() !== null;
    }

    public function adminId(): ?int
    {
        return $this->state()['admin_id'] ?? null;
    }

    public function tenantId(): ?int
    {
        return $this->state()['tenant_id'] ?? null;
    }

    public function admin(): ?User
    {
        $id = $this->adminId();

        return $id === null ? null : User::query()->find($id);
    }

    public function expired(): bool
    {
        $state = $this->state();

        return $state !== null && CarbonImmutable::createFromTimestamp($state['expires_at'])->isPast();
    }

    public function begin(Session $session, int $adminId, int $tenantId): void
    {
        $session->put(self::KEY, [
            'admin_id' => $adminId,
            'tenant_id' => $tenantId,
            'expires_at' => now()->addMinutes((int) config('dinein.impersonation_minutes'))->getTimestamp(),
        ]);
    }

    public function clear(Session $session): void
    {
        $session->forget(self::KEY);
    }

    /** @return array{admin_id: int, tenant_id: int, expires_at: int}|null */
    private function state(): ?array
    {
        $request = app()->bound('request') ? app('request') : null;

        if (! $request instanceof Request || ! $request->hasSession()) {
            return null;
        }

        return $request->session()->get(self::KEY);
    }
}
