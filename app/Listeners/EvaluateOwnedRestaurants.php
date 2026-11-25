<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Actions\Tenants\EvaluateGoLive;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Auth\Events\Verified;

final readonly class EvaluateOwnedRestaurants
{
    public function __construct(private EvaluateGoLive $evaluate) {}

    public function handle(Verified $event): void
    {
        if ($event->user instanceof User) {
            foreach (Tenant::query()->where('owner_id', $event->user->id)->lazyById() as $tenant) {
                $this->evaluate->handle($tenant);
            }
        }
    }
}
