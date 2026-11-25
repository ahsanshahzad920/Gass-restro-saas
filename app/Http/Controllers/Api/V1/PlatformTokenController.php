<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Support\Timebox;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;
use Laravel\Fortify\Fortify;

class PlatformTokenController extends Controller
{
    public function store(Request $request, TwoFactorAuthenticationProvider $twoFactor): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
            'code' => ['nullable', 'string', 'max:12'],
            'device_name' => ['required', 'string', 'max:80'],
        ]);

        $user = (new Timebox)->call(function (Timebox $timebox) use ($data): ?User {
            $user = User::query()->where('email', Str::lower($data['email']))->first();
            $valid = $user !== null && Hash::check($data['password'], $user->password) && $user->deactivated_at === null;

            if ($valid) {
                $timebox->returnEarly();
            }

            return $valid ? $user : null;
        }, 200_000);

        if ($user === null) {
            throw ValidationException::withMessages(['email' => __('auth.failed')]);
        }

        if ($user->hasEnabledTwoFactorAuthentication()) {
            $secret = Fortify::currentEncrypter()->decrypt($user->two_factor_secret);

            if (! $twoFactor->verify($secret, (string) ($data['code'] ?? ''))) {
                throw ValidationException::withMessages(['code' => __('Enter the code from your authenticator app.')]);
            }
        } elseif ($user->requiresTwoFactor()) {
            return response()->json(['message' => __('Set up two-factor authentication in the dashboard first.')], 403);
        }

        $token = $user->createToken($data['device_name'], ['platform'], now()->addDays(60));

        return response()->json(['token' => $token->plainTextToken, 'expires_at' => $token->accessToken->expires_at], 201);
    }

    public function me(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json(['data' => ['id' => $user->ulid, 'name' => $user->name, 'email' => $user->email]]);
    }

    public function destroy(Request $request): Response
    {
        $request->user()->currentAccessToken()->delete();

        return response()->noContent();
    }
}
