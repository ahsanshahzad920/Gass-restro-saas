<?php

declare(strict_types=1);

namespace App\Billing\Contracts;

use App\Billing\WebhookPayload;
use App\Enums\PaymentGateway as GatewayKey;
use App\Models\Plan;
use App\Models\PlanPrice;
use App\Models\Subscription;
use App\Models\SubscriptionPayment;
use App\Models\User;
use App\Models\WebhookEvent;
use Illuminate\Http\Request;

/**
 * A subscription payment provider. Every call that changes money goes through here; the local
 * subscription row is updated by SubscriptionService, mostly from the provider's webhooks.
 */
interface PaymentGateway
{
    public function key(): GatewayKey;

    /** Credentials are present. */
    public function configured(): bool;

    /** Calls the provider with the saved credentials and returns a short description of the account. */
    public function testConnection(): string;

    /** Creates or updates the provider's product and recurring prices for the plan. */
    public function syncPlan(Plan $plan): void;

    /** Starts a hosted checkout for an incomplete subscription; returns the URL to send the owner to. */
    public function checkout(Subscription $subscription, User $owner, string $successUrl, string $cancelUrl): string;

    /** The payer is back from the hosted page: pull the subscription now instead of waiting for the webhook. */
    public function confirmReturn(Subscription $subscription, Request $request): void;

    public function cancel(Subscription $subscription, bool $atPeriodEnd): void;

    public function resume(Subscription $subscription): void;

    /** Moves to another price now. Returns a URL when the payer has to approve the change. */
    public function swap(Subscription $subscription, PlanPrice $price, string $returnUrl, bool $prorate = true): ?string;

    /** Pulls the provider's current state of the subscription into the local row. */
    public function refresh(Subscription $subscription): void;

    public function refund(SubscriptionPayment $payment, int $amountMinor): void;

    /** Where the owner updates their card or PayPal account, if the provider has such a page. */
    public function manageUrl(Subscription $subscription, string $returnUrl): ?string;

    /** Verifies the signature and returns the event. Throws InvalidWebhook when it is not genuine. */
    public function parseWebhook(Request $request): WebhookPayload;

    /** Applies a stored event. Returns false when the event type is not one we act on. */
    public function handleWebhook(WebhookEvent $event): bool;
}
