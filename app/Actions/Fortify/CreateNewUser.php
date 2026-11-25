<?php

declare(strict_types=1);

namespace App\Actions\Fortify;

use App\Actions\Tenants\CreateTenant;
use App\Models\User;
use App\Rules\AvailableSubdomain;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\CreatesNewUsers;

/** Signs up a restaurant owner together with their first restaurant. */
final readonly class CreateNewUser implements CreatesNewUsers
{
    public function __construct(private CreateTenant $createTenant) {}

    /** @param array<string, mixed> $input */
    public function create(array $input): User
    {
        $input['slug'] = Str::lower(trim((string) ($input['slug'] ?? '')));
        $input['email'] = Str::lower(trim((string) ($input['email'] ?? '')));

        $data = Validator::make($input, [
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'email:rfc', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', Password::defaults(), 'confirmed'],
            'restaurant_name' => ['required', 'string', 'max:120'],
            'slug' => ['required', 'string', new AvailableSubdomain],
            'terms' => ['accepted'],
        ], [], ['slug' => __('web address'), 'restaurant_name' => __('restaurant name')])->validate();

        try {
            return DB::transaction(function () use ($data): User {
                $user = User::query()->create([
                    'name' => $data['name'], 'email' => $data['email'], 'password' => $data['password'], 'locale' => app()->getLocale(),
                ]);

                $this->createTenant->handle($user, $data['restaurant_name'], $data['slug']);

                return $user;
            });
        } catch (UniqueConstraintViolationException) {
            // Two people submitted the same address or email at the same moment.
            throw ValidationException::withMessages(['slug' => __('That web address or email was just taken. Please try another.')]);
        }
    }
}
