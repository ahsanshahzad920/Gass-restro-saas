<?php

declare(strict_types=1);

namespace App\Actions\Impersonation;

use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\Impersonation;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

final readonly class StartImpersonation
{
    public function __construct(private Impersonation $impersonation) {}

    public function handle(Request $request, User $admin, Tenant $tenant, string $reason): void
    {
        $owner = $tenant->owner;

        if (! $admin->canPlatform('tenants.impersonate') || $this->impersonation->active() || $owner === null || $owner->isSuperAdmin() || $owner->deactivated_at !== null) {
            throw new AuthorizationException(__('This restaurant cannot be viewed.'));
        }

        activity('impersonation')->causedBy($admin)->performedOn($tenant)->event('impersonation.started')
            ->withProperties(['reason' => $reason, 'ip' => $request->ip(), 'owner_id' => $owner->id])
            ->tap(function ($activity) use ($tenant, $admin): void {
                $activity->tenant_id = $tenant->id;
                $activity->impersonator_id = $admin->id;
            })->log('Admin started viewing as restaurant');

        // State first, so the login below is never recorded as one by the owner.
        $this->impersonation->begin($request->session(), $admin->id, $tenant->id);
        Auth::guard('web')->login($owner);
        $request->session()->forget(['password_hash_web', 'auth.password_confirmed_at']);
    }
}
