<?php

declare(strict_types=1);

namespace App\Http\Controllers\Billing;

use App\Billing\Gateways;
use App\Billing\SubscriptionService;
use App\Http\Controllers\Controller;
use App\Models\Signup;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Throwable;

/**
 * Stripe Checkout and PayPal approval send the payer back here (signed link). The subscription is
 * pulled from the provider at once so the Billing page is right; webhooks remain the source of truth.
 */
final class CheckoutReturnController extends Controller
{
    public function __invoke(Request $request, string $subscription, SubscriptionService $service, Gateways $gateways): RedirectResponse
    {
        $local = $service->find($subscription) ?? abort(404);
        $tenant = $local->tenant;
        $user = $request->user();
        abort_unless($user !== null && ($tenant->owner_id === $user->id || $user->isSuperAdmin()), 403);

        if ($request->query('result') !== 'cancel') {
            try {
                $gateways->get($local->gateway)->confirmReturn($local, $request);
            } catch (Throwable $e) {
                report($e);
            }
        }

        Signup::query()->where('tenant_id', $tenant->id)->where('status', 'checkout')
            ->update(['status' => $local->refresh()->isLive() ? 'completed' : 'checkout']);

        $to = route('filament.restaurant.pages.billing', $tenant->slug);

        return redirect($to)->with('billing', $request->query('result') === 'cancel' ? 'canceled' : ($local->isLive() ? 'paid' : 'pending'));
    }
}
