<?php

declare(strict_types=1);

namespace App\Http\Responses;

use App\Providers\Filament\RestaurantPanelProvider;
use Filament\Auth\Http\Responses\LoginResponse;
use Filament\Facades\Filament;
use Illuminate\Http\RedirectResponse;
use Livewire\Features\SupportRedirects\Redirector;

/**
 * Land each staff member on their role's home (cashier/waiter → POS, kitchen → KDS, manager/owner → Hub)
 * instead of the panel root, which resolved to the first accessible page (My HR) for everyone. Only the
 * restaurant panel is affected; the platform panel keeps the default behaviour.
 */
final class RestaurantLoginResponse extends LoginResponse
{
    public function toResponse($request): RedirectResponse | Redirector
    {
        if (Filament::getCurrentPanel()?->getId() === 'restaurant' && ($url = RestaurantPanelProvider::home()) !== null) {
            return redirect()->to($url);
        }

        return parent::toResponse($request);
    }
}
