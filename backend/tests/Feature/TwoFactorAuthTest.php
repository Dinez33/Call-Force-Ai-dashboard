<?php

namespace Tests\Feature;

use App\Enums\AdminRole;
use App\Models\User;
use App\Services\TotpService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class TwoFactorAuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_enable_and_login_with_totp_2fa(): void
    {
        $admin = User::create([
            'name' => '2FA Admin',
            'email' => '2fa@callforce.test',
            'password' => Hash::make('Password123!'),
            'role' => AdminRole::SUPER_ADMIN,
            'is_active' => true,
        ]);

        $setup = $this->actingAs($admin, 'sanctum')
            ->postJson('/api/auth/2fa/setup')
            ->assertStatus(200);

        $secret = $setup->json('secret');
        $totp = app(TotpService::class);
        $code = $totp->currentCode($secret);

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/auth/2fa/confirm', ['code' => $code])
            ->assertStatus(200)
            ->assertJsonPath('user.two_factor_enabled', true);

        // Login without code returns 2FA challenge
        $login = $this->postJson('/api/auth/login', [
            'email' => '2fa@callforce.test',
            'password' => 'Password123!',
        ])->assertStatus(200)
            ->assertJson(['requires_two_factor' => true]);

        $challengeToken = $login->json('challenge_token');

        // Verify challenge with valid TOTP code issues Sanctum token
        $this->postJson('/api/auth/verify-2fa', [
            'challenge_token' => $challengeToken,
            'code' => $totp->currentCode($secret),
        ])->assertStatus(200)
            ->assertJsonStructure(['token', 'user' => ['id', 'role', 'permissions']]);
    }
}

