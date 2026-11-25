<?php

declare(strict_types=1);

namespace App\Rules;

use App\Models\Tenant;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

final class AvailableSubdomain implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || preg_match('/^[a-z0-9](?:[a-z0-9-]{1,48}[a-z0-9])$/', $value) !== 1 || str_contains($value, '--')) {
            $fail(__('Use 3 to 50 lowercase letters, numbers and single hyphens, starting and ending with a letter or number.'));

            return;
        }

        $brand = preg_replace('/[^a-z0-9]/', '', strtolower((string) config('app.name')));
        $reserved = in_array($value, (array) config('dinein.reserved_subdomains'), true)
            || ($brand !== '' && str_replace('-', '', $value) === $brand);

        // Closed and deleted restaurants keep their address, so nobody inherits their visitors.
        if ($reserved || Tenant::withTrashed()->where('slug', $value)->exists()) {
            $fail(__('That web address is not available.'));
        }
    }
}
