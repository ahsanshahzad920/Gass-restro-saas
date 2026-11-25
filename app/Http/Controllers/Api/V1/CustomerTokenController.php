<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Support\Timebox;
use Illuminate\Validation\ValidationException;

class CustomerTokenController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
            'device_name' => ['required', 'string', 'max:80'],
        ]);

        $customer = (new Timebox)->call(function (Timebox $timebox) use ($data): ?Customer {
            $customer = Customer::query()->where('email', Str::lower($data['email']))->whereNotNull('password')->where('is_blocked', false)->first();
            $valid = $customer !== null && Hash::check($data['password'], (string) $customer->password);

            if ($valid) {
                $timebox->returnEarly();
            }

            return $valid ? $customer : null;
        }, 200_000);

        if ($customer === null) {
            throw ValidationException::withMessages(['email' => __('auth.failed')]);
        }

        $token = $customer->createToken($data['device_name'], ['customer'], now()->addDays(60));

        return response()->json(['token' => $token->plainTextToken, 'expires_at' => $token->accessToken->expires_at], 201);
    }

    public function me(Request $request): JsonResponse
    {
        $customer = $request->user();
        abort_if($customer->is_blocked, 403);

        return response()->json(['data' => ['id' => $customer->ulid, 'name' => $customer->name, 'email' => $customer->email]]);
    }

    public function destroy(Request $request): Response
    {
        $request->user()->currentAccessToken()->delete();

        return response()->noContent();
    }
}
