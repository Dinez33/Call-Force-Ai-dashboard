<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Models\Package;
use App\Models\PackagePurchase;
use App\Models\PaymentGatewayConfig;
use App\Services\AuditLogger;
use App\Services\StripeGatewayService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Stripe\Exception\SignatureVerificationException;
use Throwable;
use UnexpectedValueException;

class PaymentController extends Controller
{
    public function __construct(private readonly StripeGatewayService $stripeService)
    {
    }

    public function purchases(Request $request): JsonResponse
    {
        $perPage = min(100, max(5, (int) $request->integer('per_page', 15)));

        $purchases = PackagePurchase::query()
            ->with(['organization:id,name', 'package:id,name,credits_given', 'initiatedBy:id,name'])
            ->when($request->filled('organization_id'), fn ($q) => $q->where('organization_id', $request->integer('organization_id')))
            ->when($request->filled('status') && in_array($request->input('status'), ['pending', 'completed', 'failed', 'refunded'], true), fn ($q) => $q->where('status', $request->input('status')))
            ->when($request->filled('search'), function ($q) use ($request) {
                $term = '%' . $request->string('search') . '%';
                $q->where(function ($sub) use ($term) {
                    $sub->where('stripe_session_id', 'like', $term)
                        ->orWhere('stripe_payment_intent_id', 'like', $term)
                        ->orWhereHas('organization', fn ($org) => $org->where('name', 'like', $term))
                        ->orWhereHas('package', fn ($pkg) => $pkg->where('name', 'like', $term));
                });
            })
            ->orderByDesc('created_at')
            ->paginate($perPage);

        return response()->json($purchases);
    }

    public function checkout(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'organization_id' => ['required', 'integer', 'exists:organizations,id'],
            'package_id' => ['required', 'integer', 'exists:packages,id'],
            'success_url' => ['nullable', 'url'],
            'cancel_url' => ['nullable', 'url'],
        ]);

        $organization = Organization::findOrFail($validated['organization_id']);
        $package = Package::findOrFail($validated['package_id']);

        if ($organization->status !== 'active') {
            return response()->json(['message' => 'Cannot create checkout for an inactive organization.'], 422);
        }

        if ($package->status !== 'active') {
            return response()->json(['message' => 'Selected package is inactive.'], 422);
        }

        try {
            $purchase = $this->stripeService->createCheckoutSession(
                organization: $organization,
                package: $package,
                actor: $request->user(),
                successUrl: $validated['success_url'] ?? null,
                cancelUrl: $validated['cancel_url'] ?? null,
            );
        } catch (Throwable $e) {
            return response()->json([
                'message' => 'Failed to create Stripe Checkout session: ' . $e->getMessage(),
            ], 502);
        }

        return response()->json([
            'purchase' => $purchase,
            'checkout_url' => $purchase->checkout_url,
            'session_id' => $purchase->stripe_session_id,
        ], 201);
    }

    /**
     * Test-mode helper that delivers a genuinely HMAC-signed Stripe webhook event
     * (optionally twice) to verify idempotency and wallet crediting without needing Stripe CLI.
     */
    public function simulateWebhook(int $purchaseId, Request $request): JsonResponse
    {
        $purchase = PackagePurchase::findOrFail($purchaseId);
        $deliverTwice = $request->boolean('deliver_twice', false);

        $signed = $this->stripeService->buildSignedTestCheckoutEvent($purchase);
        $first = $this->stripeService->handleWebhook($signed['payload'], $signed['signature']);
        $second = null;

        if ($deliverTwice) {
            $second = $this->stripeService->handleWebhook($signed['payload'], $signed['signature']);
        }

        return response()->json([
            'event_id' => $signed['event_id'],
            'first_delivery' => $first,
            'second_delivery' => $second,
            'organization_wallet_balance' => Organization::find($purchase->organization_id)?->wallet_balance_credits,
        ]);
    }

    public function gatewayConfig(): JsonResponse
    {
        $config = PaymentGatewayConfig::where('provider', 'stripe')->first();

        if ($config) {
            return response()->json(['gateway' => $config->toMaskedArray()]);
        }

        $creds = $this->stripeService->getCredentials();

        return response()->json([
            'gateway' => [
                'id' => null,
                'provider' => 'stripe',
                'is_active' => true,
                'is_test_mode' => true,
                'publishable_key_masked' => PaymentGatewayConfig::maskSecret($creds['publishable_key']),
                'secret_key_masked' => PaymentGatewayConfig::maskSecret($creds['secret_key']),
                'webhook_secret_masked' => PaymentGatewayConfig::maskSecret($creds['webhook_secret']),
                'has_publishable_key' => $creds['publishable_key'] !== '',
                'has_secret_key' => $creds['secret_key'] !== '',
                'has_webhook_secret' => $creds['webhook_secret'] !== '',
                'updated_at' => null,
            ],
        ]);
    }

    public function updateGatewayConfig(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'is_active' => ['sometimes', 'boolean'],
            'is_test_mode' => ['sometimes', 'boolean'],
            'publishable_key' => ['nullable', 'string', 'max:255'],
            'secret_key' => ['nullable', 'string', 'max:255'],
            'webhook_secret' => ['nullable', 'string', 'max:255'],
        ]);

        $config = PaymentGatewayConfig::firstOrNew(['provider' => 'stripe']);
        $config->is_active = $validated['is_active'] ?? ($config->exists ? $config->is_active : true);
        $config->is_test_mode = $validated['is_test_mode'] ?? ($config->exists ? $config->is_test_mode : true);

        $updatedFields = [];
        if (! empty($validated['publishable_key'])) {
            $config->publishable_key_encrypted = trim($validated['publishable_key']);
            $updatedFields[] = 'publishable_key';
        }
        if (! empty($validated['secret_key'])) {
            $config->secret_key_encrypted = trim($validated['secret_key']);
            $updatedFields[] = 'secret_key';
        }
        if (! empty($validated['webhook_secret'])) {
            $config->webhook_secret_encrypted = trim($validated['webhook_secret']);
            $updatedFields[] = 'webhook_secret';
        }

        $config->updated_by = $request->user()?->id;
        $config->save();

        AuditLogger::log(
            action: 'gateway_keys.updated',
            summary: 'Updated encrypted Stripe gateway configuration',
            entityType: 'PaymentGatewayConfig',
            entityId: $config->id,
            newValues: [
                'is_active' => $config->is_active,
                'is_test_mode' => $config->is_test_mode,
                'rotated_fields' => $updatedFields,
            ],
            request: $request,
        );

        return response()->json([
            'message' => 'Gateway keys encrypted and saved.',
            'gateway' => $config->fresh()->toMaskedArray(),
        ]);
    }

    public function stripeWebhook(Request $request): JsonResponse
    {
        try {
            $result = $this->stripeService->handleWebhook(
                $request->getContent(),
                $request->header('Stripe-Signature'),
            );

            return response()->json($result, 200);
        } catch (SignatureVerificationException|UnexpectedValueException $e) {
            return response()->json([
                'message' => 'Invalid Stripe webhook payload or signature.',
            ], 400);
        } catch (Throwable $e) {
            return response()->json([
                'message' => 'Webhook processing error: ' . $e->getMessage(),
            ], 500);
        }
    }
}

