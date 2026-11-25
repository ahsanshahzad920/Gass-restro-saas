<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Security\ResetTwoFactor;
use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

#[Signature('user:reset-2fa {email} {--reason= : Why it is needed. Kept in the activity log} {--force : Do not ask for confirmation}')]
#[Description('Reset two-factor authentication when nobody can do it in the admin panel')]
class ResetUserTwoFactor extends Command
{
    public function handle(ResetTwoFactor $reset): int
    {
        $reason = trim((string) $this->option('reason'));
        $user = User::query()->where('email', Str::lower((string) $this->argument('email')))->first();

        if (mb_strlen($reason) < 5 || mb_strlen($reason) > 255) {
            return $this->refuse('Give a reason of 5 to 255 characters with --reason.');
        }

        if ($user === null) {
            return $this->refuse('No platform user has that email.');
        }

        if (! $user->hasEnabledTwoFactorAuthentication()) {
            return $this->refuse('Two-factor authentication is not set up on this account.');
        }

        if (! $this->option('force') && ! $this->confirm("Reset two-factor authentication for {$user->name} and sign them out everywhere?")) {
            $this->components->warn('Nothing was changed.');

            return self::FAILURE;
        }

        $reset->handle($user, $reason, via: 'console');

        $this->components->info('Reset and logged. An email to the user is queued. They set it up again at the next sign in.');

        return self::SUCCESS;
    }

    private function refuse(string $message): int
    {
        $this->components->error($message);

        return self::FAILURE;
    }
}
