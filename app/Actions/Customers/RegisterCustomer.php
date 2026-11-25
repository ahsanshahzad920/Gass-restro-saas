<?php

declare(strict_types=1);

namespace App\Actions\Customers;

use App\Models\Customer;
use App\Notifications\CustomerVerifyEmail;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;

/** Needs the restaurant to be active. Always a new record: guest orders are claimed after verification. */
final class RegisterCustomer
{
    /** @param array{name: string, email: string, phone?: string|null, password: string, accepts_marketing?: bool} $data */
    public function handle(array $data): Customer
    {
        try {
            $customer = Customer::query()->create($data + ['locale' => app()->getLocale()]);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['email' => __('An account with this email already exists here.')]);
        }

        $customer->notify(new CustomerVerifyEmail(tenant()->name, $customer->verificationUrl()));

        return $customer;
    }
}
