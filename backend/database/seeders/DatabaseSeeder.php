<?php

namespace Database\Seeders;

use App\Enums\AdminRole;
use App\Enums\CampaignContactStatus;
use App\Enums\CampaignStatus;
use App\Models\Agent;
use App\Models\AuditLog;
use App\Models\CallTransaction;
use App\Models\Campaign;
use App\Models\CampaignContact;
use App\Models\Organization;
use App\Models\Package;
use App\Models\PackagePurchase;
use App\Models\PaymentGatewayConfig;
use App\Models\User;
use App\Models\WalletLedgerEntry;
use App\Models\WebhookEvent;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $now = Carbon::now();

        // 1. Admin Staff Accounts (3 roles)
        $passwordHash = Hash::make('Password123!');
        $superAdmin = User::updateOrCreate(
            ['email' => 'superadmin@callforce.demo'],
            [
                'name' => 'Avery Vance',
                'password' => $passwordHash,
                'role' => AdminRole::SUPER_ADMIN,
                'is_active' => true,
            ],
        );
        $financeUser = User::updateOrCreate(
            ['email' => 'finance@callforce.demo'],
            [
                'name' => 'Morgan Patel',
                'password' => $passwordHash,
                'role' => AdminRole::FINANCE,
                'is_active' => true,
            ],
        );
        $supportUser = User::updateOrCreate(
            ['email' => 'support@callforce.demo'],
            [
                'name' => 'Jordan Lin',
                'password' => $passwordHash,
                'role' => AdminRole::SUPPORT,
                'is_active' => true,
            ],
        );

        // 2. Encrypted Gateway Config (Test Mode Placeholder)
        PaymentGatewayConfig::updateOrCreate(
            ['provider' => 'stripe'],
            [
                'is_active' => true,
                'is_test_mode' => true,
                'publishable_key_encrypted' => config('callforce.stripe.key') ?: 'pk_test_demo_placeholder_key',
                'secret_key_encrypted' => config('callforce.stripe.secret') ?: 'sk_test_demo_placeholder_key',
                'webhook_secret_encrypted' => config('callforce.stripe.webhook_secret') ?: 'whsec_demo_local_test_secret_123456',
                'updated_by' => $superAdmin->id,
            ],
        );

        // 3. Credit Packages
        $packageDefs = [
            ['name' => 'Starter Pack', 'slug' => 'starter-pack', 'price_cents' => 2900, 'credits_given' => 2500, 'sort_order' => 1, 'status' => 'active', 'description' => 'Entry voice credits for small teams and pilot agents.'],
            ['name' => 'Growth Pack', 'slug' => 'growth-pack', 'price_cents' => 9900, 'credits_given' => 10000, 'sort_order' => 2, 'status' => 'active', 'description' => 'Mid-tier bundle with 10,000 credits for daily outbound and inbound traffic.'],
            ['name' => 'Scale Pack', 'slug' => 'scale-pack', 'price_cents' => 29900, 'credits_given' => 35000, 'sort_order' => 3, 'status' => 'active', 'description' => 'High-volume credit pack with discounted per-minute unit economics.'],
            ['name' => 'Enterprise Pack', 'slug' => 'enterprise-pack', 'price_cents' => 79900, 'credits_given' => 100000, 'sort_order' => 4, 'status' => 'active', 'description' => 'Enterprise commitment bundle for multi-agent regional operations.'],
            ['name' => 'Legacy Trial Pack', 'slug' => 'legacy-trial-pack', 'price_cents' => 1000, 'credits_given' => 800, 'sort_order' => 5, 'status' => 'inactive', 'description' => 'Retired promotional package kept for historical reconciliation.'],
        ];

        $packages = [];
        foreach ($packageDefs as $pkg) {
            $packages[] = Package::updateOrCreate(['slug' => $pkg['slug']], $pkg);
        }

        // Skip heavy bulk re-seeding if already populated
        if (Organization::count() >= 50 && CallTransaction::count() >= 20000) {
            return;
        }

        // 4. Seed 55 Fake Organizations
        $prefixes = ['Northstar', 'Harbor', 'Vertex', 'Summit', 'Crestline', 'Meridian', 'Beacon', 'Cobalt', 'Redwood', 'Solstice', 'Horizon'];
        $suffixes = ['Logistics', 'Health', 'Motors', 'Dental', 'Realty', 'Solar', 'Insurance', 'Dispatch', 'Commerce', 'Financial', 'Travel'];

        $orgsData = [];
        $lossMakerIndices = [4, 11, 19, 28, 37, 46]; // Deliberate loss-making orgs to exercise Finance loss-only filter

        for ($i = 1; $i <= 55; $i++) {
            $name = $prefixes[($i - 1) % count($prefixes)] . ' ' . $suffixes[(int) floor(($i - 1) / count($prefixes)) % count($suffixes)] . " #{$i}";
            $slug = Str::slug($name);
            $createdAt = $now->copy()->subDays(random_int(15, 360));
            $isActive = $i <= 47; // 47 active, 8 inactive

            $orgsData[] = [
                'name' => $name,
                'slug' => $slug,
                'billing_email' => "billing+{$slug}@example-demo.test",
                'phone' => sprintf('+1415555%04d', 1000 + $i),
                'status' => $isActive ? 'active' : 'inactive',
                'has_sms' => ($i % 2 === 0),
                'has_call_transfer' => ($i % 3 !== 0),
                'has_caller_memory' => ($i % 4 === 0 || $i <= 15),
                'wallet_balance_credits' => $isActive ? random_int(800, 45000) : random_int(0, 1200),
                'max_concurrent_calls' => random_int(3, 12),
                'notes' => in_array($i, $lossMakerIndices, true)
                    ? 'High carrier termination cost corridor — monitor gross margin.'
                    : 'Standard SLA account.',
                'created_at' => $createdAt,
                'updated_at' => $createdAt,
            ];
        }

        DB::table('organizations')->insert($orgsData);
        $orgRows = Organization::query()->orderBy('id')->get();

        // 5. Seed 220 AI Voice Agents (4 per organization)
        $voices = ['nova', 'alloy', 'echo', 'shimmer', 'onyx', 'fable'];
        $languageSets = [
            ['en-US'],
            ['en-US', 'es-ES'],
            ['en-GB', 'fr-FR'],
            ['en-US', 'hi-IN'],
            ['en-US', 'de-DE'],
        ];
        $directions = ['inbound', 'outbound', 'both'];
        $callTypes = ['sip', 'web'];
        $agentRoles = ['Receptionist', 'Appointment Setter', 'Renewal Specialist', 'Support Concierge'];

        $agentsData = [];
        $agentSeq = 1;
        foreach ($orgRows as $orgIdx => $org) {
            for ($a = 0; $a < 4; $a++) {
                $callType = $callTypes[($agentSeq + $a) % 2];
                $transferEnabled = $org->has_call_transfer && ($a % 2 === 0);
                $agentsData[] = [
                    'organization_id' => $org->id,
                    'name' => "{$agentRoles[$a]} — {$org->name}",
                    'phone_number' => sprintf('+1800555%04d', $agentSeq),
                    'voice' => $voices[$agentSeq % count($voices)],
                    'languages' => json_encode($languageSets[$agentSeq % count($languageSets)]),
                    'direction' => $directions[$agentSeq % count($directions)],
                    'call_type' => $callType,
                    'status' => ($org->status === 'active' && $a < 3) || $a === 0 ? 'active' : 'inactive',
                    'sip_uri' => $callType === 'sip' ? "sip:agent{$agentSeq}@trunk.callforce-demo.local" : null,
                    'system_prompt' => "You are a helpful AI voice assistant representing {$org->name}.",
                    'transfer_enabled' => $transferEnabled,
                    'transfer_number' => $transferEnabled ? sprintf('+1415888%04d', $agentSeq) : null,
                    'transfer_condition' => $transferEnabled ? 'Caller requests live specialist or billing escalation' : null,
                    'transfer_timeout_seconds' => 25,
                    'warm_transfer' => ($a % 2 === 0),
                    'created_at' => $org->created_at,
                    'updated_at' => $org->created_at,
                ];
                $agentSeq++;
            }
        }

        DB::table('agents')->insert($agentsData);
        $agentsByOrg = Agent::query()->get()->groupBy('organization_id');

        // 6. Seed 21,000 Call Transactions across last 12 months (chunked insert for speed)
        $statuses = ['completed', 'completed', 'completed', 'completed', 'no_answer', 'declined', 'failed'];
        $txBuffer = [];
        $totalTxTarget = 21000;

        for ($t = 1; $t <= $totalTxTarget; $t++) {
            $orgIndex = ($t - 1) % $orgRows->count();
            $org = $orgRows[$orgIndex];
            $orgAgents = $agentsByOrg->get($org->id);
            $agent = $orgAgents[$t % $orgAgents->count()];

            // Bias recent months slightly higher while populating all 12 months
            $daysAgo = ($t <= 4200) ? random_int(0, 28) : random_int(1, 355);
            $occurredAt = $now->copy()->subDays($daysAgo)->subMinutes(random_int(0, 1439));
            $status = $statuses[array_rand($statuses)];

            $duration = $status === 'completed' ? random_int(25, 320) : 0;
            $minutes = $status === 'completed' ? max(1, (int) ceil($duration / 60)) : 0;

            $isLossMakerOrg = in_array($orgIndex + 1, $lossMakerIndices, true);

            if ($status === 'completed') {
                if ($isLossMakerOrg) {
                    $costCents = $minutes * random_int(14, 22);
                    $revenueCents = $minutes * random_int(8, 12);
                } else {
                    $costCents = $minutes * random_int(4, 7);
                    $revenueCents = $minutes * random_int(11, 18);
                }
            } elseif ($status === 'failed') {
                $costCents = 2;
                $revenueCents = 0;
            } else {
                $costCents = 1;
                $revenueCents = $isLossMakerOrg ? 0 : 2;
            }

            $txBuffer[] = [
                'organization_id' => $org->id,
                'agent_id' => $agent->id,
                'campaign_id' => null,
                'campaign_contact_id' => null,
                'call_sid' => sprintf('CA_DEMO_%08d_%s', $t, Str::lower(Str::random(6))),
                'direction' => $agent->direction === 'both' ? ($t % 2 === 0 ? 'inbound' : 'outbound') : $agent->direction,
                'call_type' => $agent->call_type,
                'from_number' => $agent->phone_number,
                'to_number' => sprintf('+1650555%04d', ($t * 7) % 9999),
                'duration_seconds' => $duration,
                'cost_cents' => $costCents,
                'revenue_cents' => $revenueCents,
                'profit_cents' => $revenueCents - $costCents,
                'credits_deducted' => $revenueCents,
                'status' => $status,
                'occurred_at' => $occurredAt,
                'created_at' => $occurredAt,
                'updated_at' => $occurredAt,
            ];

            if (count($txBuffer) >= 1000) {
                DB::table('call_transactions')->insert($txBuffer);
                $txBuffer = [];
            }
        }
        if (! empty($txBuffer)) {
            DB::table('call_transactions')->insert($txBuffer);
        }

        // 7. Seed Package Purchases + Webhook Events + Wallet Ledger Entries
        $purchaseRows = [];
        for ($p = 1; $p <= 65; $p++) {
            $org = $orgRows[($p - 1) % 45];
            $pkg = $packages[($p - 1) % 4];
            $createdAt = $now->copy()->subDays(random_int(1, 180));
            $isCompleted = $p <= 58;

            $purchase = PackagePurchase::create([
                'organization_id' => $org->id,
                'package_id' => $pkg->id,
                'initiated_by_user_id' => ($p % 2 === 0) ? $superAdmin->id : $financeUser->id,
                'stripe_session_id' => 'cs_test_seed_' . Str::lower(Str::random(18)),
                'stripe_payment_intent_id' => $isCompleted ? ('pi_test_seed_' . Str::lower(Str::random(18))) : null,
                'amount_cents' => $pkg->price_cents,
                'currency' => 'USD',
                'credits_given' => $pkg->credits_given,
                'status' => $isCompleted ? 'completed' : 'pending',
                'completed_at' => $isCompleted ? $createdAt->copy()->addMinutes(2) : null,
                'created_at' => $createdAt,
                'updated_at' => $createdAt,
            ]);

            if ($isCompleted) {
                WebhookEvent::create([
                    'provider' => 'stripe',
                    'external_event_id' => 'evt_test_seed_' . Str::lower(Str::random(20)),
                    'event_type' => 'checkout.session.completed',
                    'package_purchase_id' => $purchase->id,
                    'payload' => ['seeded' => true, 'session_id' => $purchase->stripe_session_id],
                    'status' => 'processed',
                    'processed_at' => $createdAt->copy()->addMinutes(2),
                ]);

                WalletLedgerEntry::create([
                    'organization_id' => $org->id,
                    'type' => 'package_purchase',
                    'credits_delta' => $pkg->credits_given,
                    'balance_after' => $org->wallet_balance_credits,
                    'reference_type' => 'PackagePurchase',
                    'reference_id' => $purchase->id,
                    'description' => "Purchased {$pkg->name}",
                    'created_by' => $purchase->initiated_by_user_id,
                    'created_at' => $createdAt,
                    'updated_at' => $createdAt,
                ]);
            }
        }

        // 8. Seed 6 Outbound Campaigns across statuses & all 8 contact statuses
        $campaignSpecs = [
            ['org_idx' => 0, 'name' => 'Q4 Renewal Outreach', 'status' => CampaignStatus::RUNNING, 'count' => 60],
            ['org_idx' => 1, 'name' => 'Appointment Confirmation Wave', 'status' => CampaignStatus::PAUSED, 'count' => 45],
            ['org_idx' => 2, 'name' => 'Winter VIP Reactivation', 'status' => CampaignStatus::COMPLETED, 'count' => 50],
            ['org_idx' => 3, 'name' => 'Policy Expiry Reminder', 'status' => CampaignStatus::STOPPED, 'count' => 40],
            ['org_idx' => 4, 'name' => 'Annual Survey Follow-Up', 'status' => CampaignStatus::COMPLETED, 'count' => 55],
            ['org_idx' => 5, 'name' => 'Demo No-Show Reschedule', 'status' => CampaignStatus::QUEUED, 'count' => 35],
        ];

        $contactStatusesAll = [
            CampaignContactStatus::PENDING->value,
            CampaignContactStatus::DIALING->value,
            CampaignContactStatus::IN_PROGRESS->value,
            CampaignContactStatus::ENDED->value,
            CampaignContactStatus::ENDED->value,
            CampaignContactStatus::DECLINED->value,
            CampaignContactStatus::UNANSWERED->value,
            CampaignContactStatus::FAILED->value,
            CampaignContactStatus::CANCELLED->value,
        ];

        foreach ($campaignSpecs as $cIdx => $spec) {
            $org = $orgRows[$spec['org_idx']];
            $agent = $agentsByOrg->get($org->id)->first();
            $startedAt = $now->copy()->subDays(5 - min(5, $cIdx));

            $campaign = Campaign::create([
                'organization_id' => $org->id,
                'agent_id' => $agent->id,
                'created_by' => $cIdx % 2 === 0 ? $superAdmin->id : $supportUser->id,
                'name' => $spec['name'],
                'outbound_number' => $agent->phone_number,
                'status' => $spec['status'],
                'total_contacts' => $spec['count'],
                'source_filename' => Str::slug($spec['name']) . '.csv',
                'custom_columns' => ['company', 'account_tier', 'preferred_window'],
                'started_at' => $spec['status'] === CampaignStatus::QUEUED ? null : $startedAt,
                'paused_at' => $spec['status'] === CampaignStatus::PAUSED ? $startedAt->copy()->addHours(2) : null,
                'completed_at' => $spec['status'] === CampaignStatus::COMPLETED ? $startedAt->copy()->addHours(4) : null,
                'stopped_at' => $spec['status'] === CampaignStatus::STOPPED ? $startedAt->copy()->addHours(1) : null,
            ]);

            $contacts = [];
            for ($k = 1; $k <= $spec['count']; $k++) {
                $cStatus = match ($spec['status']) {
                    CampaignStatus::QUEUED => CampaignContactStatus::PENDING->value,
                    CampaignStatus::COMPLETED => [
                        CampaignContactStatus::ENDED->value,
                        CampaignContactStatus::ENDED->value,
                        CampaignContactStatus::DECLINED->value,
                        CampaignContactStatus::UNANSWERED->value,
                        CampaignContactStatus::FAILED->value,
                    ][$k % 5],
                    CampaignStatus::STOPPED => $k <= 15
                        ? CampaignContactStatus::ENDED->value
                        : CampaignContactStatus::CANCELLED->value,
                    CampaignStatus::PAUSED => $k <= 20
                        ? [CampaignContactStatus::ENDED->value, CampaignContactStatus::UNANSWERED->value, CampaignContactStatus::DECLINED->value][$k % 3]
                        : CampaignContactStatus::PENDING->value,
                    CampaignStatus::RUNNING => $contactStatusesAll[$k % count($contactStatusesAll)],
                };

                $duration = $cStatus === CampaignContactStatus::ENDED->value ? random_int(25, 195) : 0;
                $attempts = $cStatus === CampaignContactStatus::PENDING->value ? 0 : 1;

                $contacts[] = [
                    'campaign_id' => $campaign->id,
                    'organization_id' => $org->id,
                    'phone_number' => sprintf('+1415%03d%04d', 200 + $cIdx, 1000 + $k),
                    'name' => "Lead {$k} ({$org->name})",
                    'context' => 'Follow up on trial onboarding and schedule live walkthrough.',
                    'custom_fields' => json_encode([
                        'company' => "Prospect Co {$k}",
                        'account_tier' => $k % 3 === 0 ? 'Enterprise' : 'Growth',
                        'preferred_window' => $k % 2 === 0 ? 'Morning EST' : 'Afternoon PST',
                    ]),
                    'status' => $cStatus,
                    'attempts' => $attempts,
                    'duration_seconds' => $duration,
                    'outcome_reason' => match ($cStatus) {
                        CampaignContactStatus::ENDED->value => 'Call completed by AI voice agent',
                        CampaignContactStatus::DECLINED->value => 'Callee rejected call',
                        CampaignContactStatus::UNANSWERED->value => 'No answer after ring timeout',
                        CampaignContactStatus::FAILED->value => 'SIP carrier trunk congestion',
                        CampaignContactStatus::CANCELLED->value => 'Cancelled when campaign stopped',
                        default => null,
                    },
                    'last_dialed_at' => $attempts > 0 ? $startedAt->copy()->addMinutes($k * 2) : null,
                    'ended_at' => in_array($cStatus, CampaignContactStatus::terminalValues(), true) ? $startedAt->copy()->addMinutes($k * 2 + 2) : null,
                    'created_at' => $startedAt,
                    'updated_at' => $startedAt,
                ];
            }

            DB::table('campaign_contacts')->insert($contacts);
        }

        // 9. Sample Audit Logs
        AuditLog::insert([
            [
                'user_id' => $superAdmin->id,
                'user_name' => $superAdmin->name,
                'user_role' => $superAdmin->role->value,
                'action' => 'gateway_keys.updated',
                'entity_type' => 'PaymentGatewayConfig',
                'entity_id' => 1,
                'summary' => 'Configured Stripe test mode credentials (encrypted at rest)',
                'ip_address' => '127.0.0.1',
                'created_at' => $now->copy()->subDays(3),
            ],
            [
                'user_id' => $supportUser->id,
                'user_name' => $supportUser->name,
                'user_role' => $supportUser->role->value,
                'action' => 'campaign.paused',
                'entity_type' => 'Campaign',
                'entity_id' => 2,
                'summary' => "Paused campaign 'Appointment Confirmation Wave'",
                'ip_address' => '127.0.0.1',
                'created_at' => $now->copy()->subDays(1),
            ],
            [
                'user_id' => $financeUser->id,
                'user_name' => $financeUser->name,
                'user_role' => $financeUser->role->value,
                'action' => 'finance.monthly_report_sent',
                'entity_type' => null,
                'entity_id' => null,
                'summary' => 'Queued monthly finance P&L email report',
                'ip_address' => '127.0.0.1',
                'created_at' => $now->copy()->subHours(6),
            ],
        ]);
    }
}
