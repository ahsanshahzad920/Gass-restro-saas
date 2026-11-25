<?php

declare(strict_types=1);

namespace App\Listeners;

use Laravel\Fortify\Events\TwoFactorAuthenticationConfirmed;

final class ClearTwoFactorEnrolment
{
    public function handle(TwoFactorAuthenticationConfirmed $event): void
    {
        if ($event->user->must_enrol_two_factor) {
            $event->user->forceFill(['must_enrol_two_factor' => false])->save();
        }
    }
}
