<?php

namespace App\Services;

use App\Models\Organization;
use App\Models\Package;
use App\Models\PackagePurchase;
use App\Models\PaymentGatewayConfig;
use App\Models\User;
use App\Models\WalletLedgerEntry;
use App\Models\WebhookEvent;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Stripe\Exception\SignatureVerificationException;
use Stripe\StripeClient;
use Stripe\Webhook;
use UnexpectedValueException;

class StripeGatewayService
{
    /**
     * @return array{publishable_key: string, secret_key: string, webhook_secret: string, is_test_mode: bool}
     */
    public function getCredentials(): array
    {
        $config = PaymentGatewayConfig::where('provider', 'stripe')->first();

        $publishable = $config?->publishable_key_encrypted ?: (string) config('callforce.stripe.key', '');
        $secret = $config?->secret_key_encrypted ?: (string) config('callforce.stripe.secret', '');
        $webhookSecret = $config?->webhook_secret_encrypted ?: (string) config('callforce.stripe.webhook_secret', '');

        return [
            'publishable_key' => $publishable,
            'secret_key' => $secret,
            'webhook_secret' => $webhookSecret,
            'is_test_mode' => $config ? $config->is_test_mode : true,
        ];
    }

    public function hasRealStripeKey(string $secretKey): bool
    {
        return $secretKey !== ''
            && str_starts_with($secretKey, 'sk_')
            && ! str_starts_with($secretKey, 'sk_test_demo');
    }

    /**
     * Create a Stripe Checkout session (test mode) for purchasing a credit package.
     */
    public function createCheckoutSession(
        Organization $organization,
        Package $package,
        ?User $actor = null,
        ?string $successUrl = null,
        ?string $cancelUrl = null,
    ): PackagePurchase {
        $creds = $this->getCredentials();
        $frontendUrl = rtrim((string) config('callforce.frontend_url', 'http://localhost:5173'), '/');
        $resolvedSuccess = $successUrl ?: "{$frontendUrl}/packages?checkout=success&session_id={CHECKOUT_SESSION_ID}";
        $resolvedCancel = $cancelUrl ?: "{$frontendUrl}/packages?checkout=cancelled";

        $purchase = PackagePurchase::create([
            'organization_id' => $organization->id,
            'package_id' => $package->id,
            'initiated_by_user_id' => $actor?->id,
            'amount_cents' => $package->price_cents,
            'currency' => $package->currency,
            'credits_given' => $package->credits_given,
            'status' => 'pending',
            'metadata' => [
                'organization_name' => $organization->name,
                'package_name' => $package->name,
            ],
        ]);

        if ($this->hasRealStripeKey($creds['secret_key'])) {
            $stripe = new StripeClient($creds['secret_key']);
            $session = $stripe->checkout->sessions->create([
                'mode' => 'payment',
                'customer_email' => $organization->billing_email,
                'success_url' => $resolvedSuccess,
                'cancel_url' => $resolvedCancel,
                'line_items' => [[
                    'quantity' => 1,
                    'price_data' => [
                        'currency' => strtolower($package->currency),
                        'unit_amount' => $package->price_cents,
                        'product_data' => [
                            'name' => "{$package->name} ({$package->credits_given} Credits)",
                            'description' => $package->description ?: "Credit top-up for {$organization->name}",
                        ],
                    ],
                ]],
                'metadata' => [
                    'purchase_id' => (string) $purchase->id,
                    'organization_id' => (string) $organization->id,
                    'package_id' => (string) $package->id,
                    'credits_given' => (string) $package->credits_given,
                ],
            ]);

            $purchase->update([
                'stripe_session_id' => $session->id,
                'checkout_url' => $session->url,
            ]);
        } else {
            // Local test-mode simulation when real Stripe test keys aren't configured yet
            $sessionId = 'cs_test_sim_' . Str::lower(Str::random(24));
            $purchase->update([
                'stripe_session_id' => $sessionId,
                'checkout_url' => "{$frontendUrl}/packages?checkout=simulated&session_id={$sessionId}&purchase_id={$purchase->id}",
                'metadata' => array_merge($purchase->metadata ?? [], [
                    'mode' => 'local_test_simulation',
                ]),
            ]);
        }

        AuditLogger::log(
            action: 'payment.checkout_created',
            summary: "Initiated Stripe checkout for {$organization->name} ({$package->name})",
            entityType: 'PackagePurchase',
            entityId: $purchase->id,
            newValues: [
                'organization_id' => $organization->id,
                'package_id' => $package->id,
                'amount_cents' => $package->price_cents,
                'credits_given' => $package->credits_given,
                'stripe_session_id' => $purchase->stripe_session_id,
            ],
            actor: $actor,
        );

        return $purchase->fresh(['organization', 'package']);
    }

    /**
     * Verify Stripe webhook signature and apply wallet credit idempotently.
     *
     * @return array{status: string, credited: bool, event_id: string, purchase_id: int|null, credits_added: int}
     *
     * @throws SignatureVerificationException|UnexpectedValueException
     */
    public function handleWebhook(string $rawPayload, ?string $signatureHeader): array
    {
        $creds = $this->getCredentials();
        $webhookSecret = $creds['webhook_secret'];

        if ($webhookSecret === '') {
            throw new RuntimeException('Stripe webhook secret is not configured.');
        }

        $event = Webhook::constructEvent($rawPayload, (string) $signatureHeader, $webhookSecret);
        $eventId = (string) $event->id;
        $eventType = (string) $event->type;

        return DB::transaction(function () use ($event, $eventId, $eventType) {
            try {
                $webhookRecord = WebhookEvent::create([
                    'provider' => 'stripe',
                    'external_event_id' => $eventId,
                    'event_type' => $eventType,
                    'payload' => $event->toArray(),
                    'status' => 'processing',
                ]);
            } catch (QueryException $e) {
                // Unique constraint violation on (provider, external_event_id) => already delivered
                return [
                    'status' => 'duplicate_ignored',
                    'credited' => false,
                    'event_id' => $eventId,
                    'purchase_id' => null,
                    'credits_added' => 0,
                ];
            }

            if ($eventType !== 'checkout.session.completed') {
                $webhookRecord->update([
                    'status' => 'ignored',
                    'processed_at' => now(),
                ]);

                return [
                    'status' => 'ignored_event_type',
                    'credited' => false,
                    'event_id' => $eventId,
                    'purchase_id' => null,
                    'credits_added' => 0,
                ];
            }

            $session = $event->data->object;
            $sessionId = $session->id ?? null;
            $metadataPurchaseId = $session->metadata->purchase_id ?? null;

            $purchaseQuery = PackagePurchase::query()->lockForUpdate();
            $purchase = $sessionId
                ? $purchaseQuery->where('stripe_session_id', $sessionId)->first()
                : null;

            if (! $purchase && $metadataPurchaseId) {
                $purchase = PackagePurchase::query()->lockForUpdate()->find((int) $metadataPurchaseId);
            }

            if (! $purchase) {
                $webhookRecord->update([
                    'status' => 'ignored',
                    'processed_at' => now(),
                ]);

                return [
                    'status' => 'purchase_not_found',
                    'credited' => false,
                    'event_id' => $eventId,
                    'purchase_id' => null,
                    'credits_added' => 0,
                ];
            }

            $webhookRecord->package_purchase_id = $purchase->id;

            // Defense-in-depth: never credit twice even across distinct event IDs for the same purchase
            if ($purchase->status === 'completed') {
                $webhookRecord->status = 'ignored';
                $webhookRecord->processed_at = now();
                $webhookRecord->save();

                return [
                    'status' => 'already_completed',
                    'credited' => false,
                    'event_id' => $eventId,
                    'purchase_id' => $purchase->id,
                    'credits_added' => 0,
                ];
            }

            $organization = Organization::query()->lockForUpdate()->findOrFail($purchase->organization_id);
            $organization->wallet_balance_credits += $purchase->credits_given;
            $organization->save();

            $purchase->update([
                'status' => 'completed',
                'stripe_payment_intent_id' => $session->payment_intent ?? ('pi_test_' . Str::random(16)),
                'completed_at' => now(),
            ]);

            WalletLedgerEntry::create([
                'organization_id' => $organization->id,
                'type' => 'package_purchase',
                'credits_delta' => $purchase->credits_given,
                'balance_after' => $organization->wallet_balance_credits,
                'reference_type' => 'PackagePurchase',
                'reference_id' => $purchase->id,
                'description' => "Stripe checkout completed ({$purchase->stripe_session_id})",
                'created_by' => $purchase->initiated_by_user_id,
            ]);

            $webhookRecord->status = 'processed';
            $webhookRecord->processed_at = now();
            $webhookRecord->save();

            AuditLogger::log(
                action: 'payment.webhook_credited',
                summary: "Credited {$purchase->credits_given} credits to {$organization->name} via Stripe webhook {$eventId}",
                entityType: 'PackagePurchase',
                entityId: $purchase->id,
                newValues: [
                    'event_id' => $eventId,
                    'credits_added' => $purchase->credits_given,
                    'new_balance' => $organization->wallet_balance_credits,
                ],
            );

            return [
                'status' => 'processed',
                'credited' => true,
                'event_id' => $eventId,
                'purchase_id' => $purchase->id,
                'credits_added' => $purchase->credits_given,
            ];
        });
    }

    /**
     * Build a genuinely HMAC-SHA256 signed Stripe webhook payload & header for test-mode demos.
     *
     * @return array{payload: string, signature: string, event_id: string}
     */
    public function buildSignedTestCheckoutEvent(PackagePurchase $purchase, ?string $eventId = null): array
    {
        $creds = $this->getCredentials();
        $webhookSecret = $creds['webhook_secret'];
        if ($webhookSecret === '') {
            throw new RuntimeException('Stripe webhook secret is not configured.');
        }

        $evtId = $eventId ?: 'evt_test_' . Str::lower(Str::random(24));
        $timestamp = time();

        $payload = json_encode([
            'id' => $evtId,
            'object' => 'event',
            'api_version' => '2024-06-20',
            'created' => $timestamp,
            'type' => 'checkout.session.completed',
            'livemode' => false,
            'data' => [
                'object' => [
                    'id' => $purchase->stripe_session_id,
                    'object' => 'checkout.session',
                    'payment_status' => 'paid',
                    'payment_intent' => 'pi_test_' . Str::lower(Str::random(20)),
                    'amount_total' => $purchase->amount_cents,
                    'currency' => strtolower($purchase->currency),
                    'metadata' => [
                        'purchase_id' => (string) $purchase->id,
                        'organization_id' => (string) $purchase->organization_id,
                        'package_id' => (string) $purchase->package_id,
                    ],
                ],
            ],
        ], JSON_THROW_ON_ERROR);

        $signedPayload = "{$timestamp}.{$payload}";
        $signature = hash_hmac('sha256', $signedPayload, $webhookSecret);

        return [
            'payload' => $payload,
            'signature' => "t={$timestamp},v1={$signature}",
            'event_id' => $evtId,
        ];
    }
}

