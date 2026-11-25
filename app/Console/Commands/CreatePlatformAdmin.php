<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

#[Signature('platform:admin {--name=} {--email=}')]
#[Description('Create a super admin')]
class CreatePlatformAdmin extends Command
{
    public function handle(): int
    {
        $input = [
            'name' => $this->option('name') ?: $this->ask('Name'),
            'email' => Str::lower((string) ($this->option('email') ?: $this->ask('Email'))),
            'password' => $this->secret('Password (12 characters or more)'),
        ];

        $validator = Validator::make($input, [
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'unique:users,email'],
            'password' => ['required', Password::defaults()],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->components->error($error);
            }

            return self::FAILURE;
        }

        $user = (new User)->forceFill($input + ['email_verified_at' => now()]);
        $user->save();
        $user->makeSuperAdmin();

        $this->components->info('Super admin created. Two-factor authentication is set up at first sign in.');

        return self::SUCCESS;
    }
}
