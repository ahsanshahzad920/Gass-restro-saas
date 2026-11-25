<?php

declare(strict_types=1);

namespace App\Actions\Customers;

use App\Models\Customer;
use App\Models\CustomerPasswordResetToken;
use App\Notifications\CustomerResetPassword;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Password resets for the active restaurant. A link works only where it was requested. */
final class CustomerPasswords
{
    private const int EXPIRES_MINUTES = 60;

    /** Says nothing about whether the account exists. */
    public function sendLink(string $email): void
    {
        $customer = $this->account($email);

        if ($customer === null) {
            return;
        }

        $token = Str::random(64);

        DB::transaction(function () use ($customer, $token): void {
            CustomerPasswordResetToken::query()->where('email', $customer->email)->delete();
            CustomerPasswordResetToken::query()->create(['email' => $customer->email, 'token' => hash('sha256', $token)]);
        });

        $url = tenant()->url('reset-password/'.$token, request()->getHost()).'?email='.urlencode((string) $customer->email);
        $customer->notify(new CustomerResetPassword(tenant()->name, $url, self::EXPIRES_MINUTES));
    }

    public function reset(string $email, string $token, string $password): bool
    {
        return DB::transaction(function () use ($email, $token, $password): bool {
            $record = CustomerPasswordResetToken::query()->where('email', Str::lower($email))->lockForUpdate()->first();
            $customer = $this->account($email);

            if ($record === null || $customer === null || $record->created_at?->addMinutes(self::EXPIRES_MINUTES)->isPast()
                || ! hash_equals($record->token, hash('sha256', $token))) {
                return false;
            }

            $customer->forceFill([
                'password' => $password,
                'remember_token' => Str::random(60),
                'email_verified_at' => $customer->email_verified_at ?? now(),
            ])->save();
            $customer->tokens()->delete();
            CustomerPasswordResetToken::query()->where('email', $record->email)->delete();

            return true;
        });
    }

    private function account(string $email): ?Customer
    {
        return Customer::query()
            ->where('email', Str::lower(trim($email)))
            ->whereNotNull('password')
            ->where('is_blocked', false)
            ->first();
    }
}
