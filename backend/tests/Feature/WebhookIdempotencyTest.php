<?php

namespace Tests\Feature;

use App\Enums\AdminRole;
use App\Models\Organization;
use App\Models\Package;
use App\Models\PackagePurchase;
use App\Models\PaymentGatewayConfig;
use App\Models\User;
use App\Services\StripeGatewayService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class WebhookIdempotencyTest extends TestCase
{
    use RefreshDatabase;

    private function seedGatewayAndUser(): array
    {
        $superAdmin = User::create([
            'name' => 'Admin',
            'email' => 'admin@webhook.test',
            'password' => Hash::make('Password123!'),
            'role' => AdminRole::SUPER_ADMIN,
            'is_active' => true,
        ]);

        PaymentGatewayConfig::create([
            'provider' => 'stripe',
            'is_active' => true,
            'is_test_mode' => true,
            'publishable_key_encrypted' => 'pk_test_51ABC1234567890',
            'secret_key_encrypted' => 'sk_test_demo_unit_testing_key',
            'webhook_secret_encrypted' => 'whsec_test_secret_for_phpunit_123456',
            'updated_by' => $superAdmin->id,
        ]);

        $org = Organization::create([
            'name' => 'Acme Voice Co',
            'slug' => 'acme-voice-co',
            'billing_email' => 'billing@acme.test',
            'status' => 'active',
            'wallet_balance_credits' => 1000,
        ]);

        $package = Package::create([
            'name' => 'Growth 10k',
            'slug' => 'growth-10k',
            'price_cents' => 9900,
            'currency' => 'USD',
            'credits_given' => 10000,
            'status' => 'active',
        ]);

        $purchase = PackagePurchase::create([
            'organization_id' => $org->id,
            'package_id' => $package->id,
            'initiated_by_user_id' => $superAdmin->id,
            'stripe_session_id' => 'cs_test_idempotency_001',
            'amount_cents' => 9900,
            'currency' => 'USD',
            'credits_given' => 10000,
            'status' => 'pending',
        ]);

        return [$superAdmin, $org, $purchase];
    }

    public function test_invalid_stripe_signature_is_rejected_without_crediting(): void
    {
        [, $org, $purchase] = $this->seedGatewayAndUser();

        $payload = json_encode([
            'id' => 'evt_bad_sig_001',
            'type' => 'checkout.session.completed',
            'data' => ['object' => ['id' => $purchase->stripe_session_id]],
        ]);

        $this->post('/api/webhooks/stripe', [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_STRIPE_SIGNATURE' => 't=1700000000,v1=deadbeef',
        ]);

        $response = $this->call(
            'POST',
            '/api/webhooks/stripe',
            [],
            [],
            [],
            ['CONTENT_TYPE' => 'application/json', 'HTTP_STRIPE_SIGNATURE' => 't=1700000000,v1=invalidsig'],
            $payload,
        );

        $response->assertStatus(400);
        $this->assertSame(1000, $org->fresh()->wallet_balance_credits);
        $this->assertSame('pending', $purchase->fresh()->status);
    }

    public function test_duplicate_webhook_delivery_does_not_double_credit_wallet(): void
    {
        [, $org, $purchase] = $this->seedGatewayAndUser();

        $stripeService = app(StripeGatewayService::class);
        $signed = $stripeService->buildSignedTestCheckoutEvent($purchase, 'evt_test_same_event_123');

        // First delivery
        $first = $this->call(
            'POST',
            '/api/webhooks/stripe',
            [],
            [],
            [],
            ['CONTENT_TYPE' => 'application/json', 'HTTP_STRIPE_SIGNATURE' => $signed['signature']],
            $signed['payload'],
        );

        $first->assertStatus(200)
            ->assertJson([
                'status' => 'processed',
                'credited' => true,
                'credits_added' => 10000,
            ]);

        $this->assertSame(11000, $org->fresh()->wallet_balance_credits);
        $this->assertSame('completed', $purchase->fresh()->status);

        // Second delivery of exact same event ID
        $second = $this->call(
            'POST',
            '/api/webhooks/stripe',
            [],
            [],
            [],
            ['CONTENT_TYPE' => 'application/json', 'HTTP_STRIPE_SIGNATURE' => $signed['signature']],
            $signed['payload'],
        );

        $second->assertStatus(200)
            ->assertJson([
                'status' => 'duplicate_ignored',
                'credited' => false,
                'credits_added' => 0,
            ]);

        // Third delivery with a brand new event ID pointing to the already-completed purchase
        $anotherEvent = $stripeService->buildSignedTestCheckoutEvent($purchase, 'evt_test_distinct_event_456');
        $third = $this->call(
            'POST',
            '/api/webhooks/stripe',
            [],
            [],
            [],
            ['CONTENT_TYPE' => 'application/json', 'HTTP_STRIPE_SIGNATURE' => $anotherEvent['signature']],
            $anotherEvent['payload'],
        );

        $third->assertStatus(200)
            ->assertJson([
                'status' => 'already_completed',
                'credited' => false,
            ]);

        $this->assertSame(11000, $org->fresh()->wallet_balance_credits);
        $this->assertSame(1, $org->walletLedgerEntries()->where('type', 'package_purchase')->count());
    }

    public function test_gateway_keys_are_encrypted_at_rest_and_never_shown_in_full(): void
    {
        [$superAdmin] = $this->seedGatewayAndUser();

        $this->actingAs($superAdmin, 'sanctum')
            ->putJson('/api/payments/gateway-config', [
                'publishable_key' => 'pk_test_51VisiblePrefix9988',
                'secret_key' => 'sk_test_51SuperSecretValue7766',
                'webhook_secret' => 'whsec_SuperSecretWebhook4455',
            ])
            ->assertStatus(200);

        $rawRow = DB::table('payment_gateway_configs')->where('provider', 'stripe')->first();
        $this->assertNotEquals('sk_test_51SuperSecretValue7766', $rawRow->secret_key_encrypted);
        $this->assertStringNotContainsString('SuperSecretValue', (string) $rawRow->secret_key_encrypted);

        $response = $this->actingAs($superAdmin, 'sanctum')
            ->getJson('/api/payments/gateway-config')
            ->assertStatus(200);

        $json = json_encode($response->json());
        $this->assertStringNotContainsString('sk_test_51SuperSecretValue7766', $json);
        $this->assertStringNotContainsString('whsec_SuperSecretWebhook4455', $json);
        $this->assertStringEndsWith('7766', (string) $response->json('gateway.secret_key_masked'));
    }
}

