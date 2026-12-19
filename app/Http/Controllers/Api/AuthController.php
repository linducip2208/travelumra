<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Pilgrim;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

class AuthController extends Controller
{
    public function login(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'registration_number' => 'required|string',
            'passport_or_phone' => 'required|string',
        ]);

        $throttleKey = 'api-pilgrim-login:' . sha1(
            strtolower($validated['registration_number']) . '|' . $request->ip()
        );

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);
            return response()->json([
                'success' => false,
                'message' => "Terlalu banyak percobaan login. Coba lagi dalam {$seconds} detik.",
            ], 429);
        }

        $pilgrim = Pilgrim::where('registration_number', $validated['registration_number'])
            ->where('is_active', true)
            ->where(function ($q) use ($validated) {
                $q->where('passport_number', $validated['passport_or_phone'])
                    ->orWhere('phone', $validated['passport_or_phone']);
            })
            ->first();

        if (! $pilgrim) {
            RateLimiter::hit($throttleKey, 15 * 60);
            return response()->json(['success' => false, 'message' => 'Kredensial tidak valid.'], 401);
        }

        RateLimiter::clear($throttleKey);

        $pilgrim->tokens()->where('name', 'pilgrim-app')->delete();
        $token = $pilgrim->createToken('pilgrim-app', ['pilgrim'])->plainTextToken;

        return response()->json([
            'success' => true,
            'data' => ['token' => $token, 'pilgrim' => $pilgrim->fresh()],
        ]);
    }

    public function muthawifLogin(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => 'required|email',
            'password' => 'required|string',
        ]);

        $throttleKey = 'api-muthawif-login:' . sha1(strtolower($validated['email']) . '|' . $request->ip());
        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);
            return response()->json([
                'success' => false,
                'message' => "Terlalu banyak percobaan login. Coba lagi dalam {$seconds} detik.",
            ], 429);
        }

        $user = \App\Models\User::where('email', $validated['email'])
            ->where('is_muthawif', true)
            ->where('is_active', true)
            ->first();

        if (! $user || ! \Illuminate\Support\Facades\Hash::check($validated['password'], $user->password)) {
            RateLimiter::hit($throttleKey, 15 * 60);
            return response()->json(['success' => false, 'message' => 'Kredensial tidak valid.'], 401);
        }

        RateLimiter::clear($throttleKey);

        $user->tokens()->where('name', 'muthawif-app')->delete();
        $token = $user->createToken('muthawif-app', ['muthawif'])->plainTextToken;

        return response()->json([
            'success' => true,
            'data' => ['token' => $token, 'user' => $user->fresh()],
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()?->currentAccessToken()?->delete();

        return response()->json(['success' => true, 'message' => 'Logged out.']);
    }
}
