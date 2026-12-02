<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\TotpService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class AuthController extends Controller
{
    public function __construct(private readonly TotpService $totp)
    {
    }

    public function login(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
            'totp_code' => ['nullable', 'string'],
        ]);

        $user = User::where('email', $validated['email'])->first();

        if (! $user || ! Hash::check($validated['password'], $user->password)) {
            return response()->json(['message' => 'Invalid email or password.'], 401);
        }

        if (! $user->is_active) {
            return response()->json(['message' => 'Your staff account is deactivated.'], 403);
        }

        if ($user->hasTwoFactorEnabled()) {
            $code = $validated['totp_code'] ?? null;
            if (! $code) {
                $challengeToken = Str::random(48);
                Cache::put("2fa_challenge:{$challengeToken}", $user->id, now()->addMinutes(5));

                return response()->json([
                    'requires_two_factor' => true,
                    'challenge_token' => $challengeToken,
                    'message' => 'Two-factor authentication code required.',
                ], 200);
            }

            if (! $this->verifyUserTwoFactor($user, $code)) {
                return response()->json(['message' => 'Invalid two-factor authentication code.'], 422);
            }
        }

        return $this->issueTokenResponse($user, $request);
    }

    public function verifyTwoFactor(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'challenge_token' => ['required', 'string'],
            'code' => ['required', 'string'],
        ]);

        $userId = Cache::get("2fa_challenge:{$validated['challenge_token']}");
        if (! $userId) {
            return response()->json(['message' => 'Two-factor challenge expired or invalid.'], 422);
        }

        $user = User::find($userId);
        if (! $user || ! $user->is_active) {
            return response()->json(['message' => 'Staff account unavailable.'], 403);
        }

        if (! $this->verifyUserTwoFactor($user, $validated['code'])) {
            return response()->json(['message' => 'Invalid authenticator or recovery code.'], 422);
        }

        Cache::forget("2fa_challenge:{$validated['challenge_token']}");

        return $this->issueTokenResponse($user, $request);
    }

    public function logout(Request $request): JsonResponse
    {
        $user = $request->user();
        AuditLogger::log(
            action: 'auth.logout',
            summary: "{$user->name} signed out",
            entityType: 'User',
            entityId: $user->id,
            actor: $user,
            request: $request,
        );

        $user->currentAccessToken()?->delete();

        return response()->json(['message' => 'Signed out successfully.']);
    }

    public function me(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json([
            'user' => $this->formatUser($user),
        ]);
    }

    public function setupTwoFactor(Request $request): JsonResponse
    {
        $user = $request->user();
        $secret = $this->totp->generateSecret();
        $recoveryCodes = $this->totp->generateRecoveryCodes();

        $user->forceFill([
            'two_factor_secret' => $secret,
            'two_factor_confirmed_at' => null,
            'two_factor_recovery_codes' => $recoveryCodes,
        ])->save();

        return response()->json([
            'secret' => $secret,
            'otpauth_uri' => $this->totp->getOtpAuthUri('Call Force AI', $user->email, $secret),
            'recovery_codes' => $recoveryCodes,
        ]);
    }

    public function confirmTwoFactor(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string'],
        ]);

        $user = $request->user();
        if (! $user->two_factor_secret) {
            return response()->json(['message' => 'Two-factor setup has not been initiated.'], 422);
        }

        if (! $this->totp->verifyCode($user->two_factor_secret, $validated['code'])) {
            return response()->json(['message' => 'Invalid 6-digit authenticator code.'], 422);
        }

        $user->forceFill(['two_factor_confirmed_at' => now()])->save();

        AuditLogger::log(
            action: 'auth.2fa_enabled',
            summary: "{$user->name} enabled 2FA",
            entityType: 'User',
            entityId: $user->id,
            actor: $user,
            request: $request,
        );

        return response()->json([
            'message' => 'Two-factor authentication enabled.',
            'user' => $this->formatUser($user->fresh()),
        ]);
    }

    public function disableTwoFactor(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'password' => ['required', 'string'],
        ]);

        $user = $request->user();
        if (! Hash::check($validated['password'], $user->password)) {
            return response()->json(['message' => 'Incorrect password.'], 422);
        }

        $user->forceFill([
            'two_factor_secret' => null,
            'two_factor_confirmed_at' => null,
            'two_factor_recovery_codes' => null,
        ])->save();

        AuditLogger::log(
            action: 'auth.2fa_disabled',
            summary: "{$user->name} disabled 2FA",
            entityType: 'User',
            entityId: $user->id,
            actor: $user,
            request: $request,
        );

        return response()->json([
            'message' => 'Two-factor authentication disabled.',
            'user' => $this->formatUser($user->fresh()),
        ]);
    }

    private function issueTokenResponse(User $user, Request $request): JsonResponse
    {
        $user->forceFill(['last_login_at' => now()])->save();
        $token = $user->createToken('admin-panel')->plainTextToken;

        AuditLogger::log(
            action: 'auth.login',
            summary: "{$user->name} ({$user->role?->label()}) signed in",
            entityType: 'User',
            entityId: $user->id,
            actor: $user,
            request: $request,
        );

        return response()->json([
            'token' => $token,
            'user' => $this->formatUser($user),
        ]);
    }

    private function verifyUserTwoFactor(User $user, string $code): bool
    {
        if ($user->two_factor_secret && $this->totp->verifyCode($user->two_factor_secret, $code)) {
            return true;
        }

        $recoveryCodes = $user->two_factor_recovery_codes ?? [];
        $normalized = strtoupper(trim($code));
        $idx = array_search($normalized, $recoveryCodes, true);
        if ($idx !== false) {
            unset($recoveryCodes[$idx]);
            $user->forceFill(['two_factor_recovery_codes' => array_values($recoveryCodes)])->save();

            return true;
        }

        return false;
    }

    /**
     * @return array<string, mixed>
     */
    private function formatUser(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role?->value,
            'role_label' => $user->role?->label(),
            'permissions' => $user->permissions(),
            'two_factor_enabled' => $user->hasTwoFactorEnabled(),
            'last_login_at' => $user->last_login_at?->toIso8601String(),
        ];
    }
}

