<?php

declare(strict_types=1);

namespace App\Actions\Domains;

use App\Models\Domain;
use App\Models\Tenant;
use App\Rules\CustomHostname;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class AddCustomDomain
{
    public function handle(Tenant $tenant, string $hostname): Domain
    {
        $hostname = CustomHostname::normalise($hostname);

        return DB::transaction(function () use ($tenant, $hostname): Domain {
            Tenant::query()->lockForUpdate()->findOrFail($tenant->id);

            return $tenant->run(function () use ($hostname): Domain {
                if (Domain::query()->where('domain', $hostname)->exists()) {
                    throw ValidationException::withMessages(['domain' => __('You already added this domain.')]);
                }

                if (Domain::query()->count() >= (int) config('dinein.dns.max_per_tenant')) {
                    throw ValidationException::withMessages(['domain' => __('You have reached the number of domains allowed. Remove one first.')]);
                }

                $domain = Domain::query()->create(['domain' => $hostname]);
                activity('domains')->performedOn($domain)->event('domain.added')->withProperties(['domain' => $hostname])->log('Custom domain added');

                return $domain;
            });
        });
    }
}
