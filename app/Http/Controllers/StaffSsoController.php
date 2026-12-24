<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\MembershipStatus;
use App\Models\Membership;
use App\Models\Tenant;
use App\Models\User;
use App\Providers\Filament\RestaurantPanelProvider;
use Filament\Facades\Filament;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Spatie\Permission\PermissionRegistrar;

/**
 * Consumes the signed hand-off from a restaurant's own domain (see Site\StaffLoginController) and signs the
 * staff member into the back office on the central domain. The signature is verified by the 'signed'
 * middleware; here we re-confirm the person is still an active member of that restaurant before logging in.
 */
class StaffSsoController extends Controller
{
    public function login(Request $request): RedirectResponse
    {
        $user = User::query()->findOrFail((int) $request->query('user'));
        $tenant = Tenant::query()->where('slug', (string) $request->query('tenant'))->firstOrFail();

        $isMember = Membership::query()
            ->withoutGlobalScopes()
            ->where('user_id', $user->getKey())
            ->where('tenant_id', $tenant->getKey())
            ->where('status', MembershipStatus::Active)
            ->exists();

        abort_unless($isMember, 403);

        Auth::guard('web')->login($user);
        $request->session()->regenerate();

        // Land the person on their role's home (cashier/waiter → POS, kitchen → KDS, others → Hub), the same
        // as the panel's own login. The tenant-home redirect (/manage/{slug}) would use the first nav item
        // instead, so resolve it here with the full panel, tenant, module and role (team) context in place.
        if (! tenancy()->initialized) {
            tenancy()->initialize($tenant);
        }
        app(PermissionRegistrar::class)->setPermissionsTeamId($tenant->getKey());
        Filament::setCurrentPanel(Filament::getPanel('restaurant'));
        Filament::setTenant($tenant, isQuiet: true);

        return redirect()->to(RestaurantPanelProvider::home() ?? url('/manage/'.$tenant->slug));
    }
}
