<?php

declare(strict_types=1);

namespace App\Actions\Impersonation;

use App\Support\Tenancy\Impersonation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

final readonly class StopImpersonation
{
    public function __construct(private Impersonation $impersonation) {}

    public function handle(Request $request): void
    {
        $admin = $this->impersonation->admin();
        $adminId = $this->impersonation->adminId();
        $tenantId = $this->impersonation->tenantId();

        activity('impersonation')->causedBy($admin)->event('impersonation.ended')
            ->withProperties(['ip' => $request->ip(), 'expired' => $this->impersonation->expired()])
            ->tap(function ($activity) use ($tenantId, $adminId): void {
                $activity->tenant_id = $tenantId;
                $activity->impersonator_id = $adminId;
            })->log('Admin stopped viewing as restaurant');

        // logoutCurrentDevice() leaves the owner's own sessions and remember token alone.
        Auth::guard('web')->logoutCurrentDevice();

        if ($admin === null || ! $admin->canPlatform('tenants.impersonate')) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return;
        }

        // State first, so the admin's return is never recorded as part of the impersonation.
        $this->impersonation->clear($request->session());
        Auth::guard('web')->login($admin);
        $request->session()->forget(['password_hash_web', 'auth.password_confirmed_at']);
    }
}
