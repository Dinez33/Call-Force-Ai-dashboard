<?php

namespace Tests\Feature;

use App\Enums\AdminRole;
use App\Models\Agent;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class RolePermissionsTest extends TestCase
{
    use RefreshDatabase;

    private function createStaff(AdminRole $role): User
    {
        return User::create([
            'name' => $role->label() . ' User',
            'email' => $role->value . '@test.local',
            'password' => Hash::make('Password123!'),
            'role' => $role,
            'is_active' => true,
        ]);
    }

    public function test_unauthenticated_requests_are_rejected(): void
    {
        $this->getJson('/api/dashboard')->assertStatus(401);
        $this->getJson('/api/finance/ledger')->assertStatus(401);
        $this->getJson('/api/organizations')->assertStatus(401);
    }

    public function test_support_role_permissions_are_enforced_on_api(): void
    {
        $support = $this->createStaff(AdminRole::SUPPORT);
        $org = Organization::create([
            'name' => 'Test Support Org',
            'slug' => 'test-support-org',
            'billing_email' => 'billing@support.test',
            'status' => 'active',
        ]);

        // Support CAN create/edit orgs and manage agents
        $this->actingAs($support, 'sanctum')
            ->postJson('/api/organizations', [
                'name' => 'Created By Support',
                'billing_email' => 'new@support.test',
            ])
            ->assertStatus(201);

        $this->actingAs($support, 'sanctum')
            ->postJson('/api/agents', [
                'organization_id' => $org->id,
                'name' => 'Support Bot',
                'phone_number' => '+14155550111',
                'voice' => 'nova',
                'languages' => ['en-US'],
                'direction' => 'inbound',
                'call_type' => 'sip',
            ])
            ->assertStatus(201);

        // Support CANNOT access finance ledger, org totals, org delete, bulk actions, or gateway keys
        $this->actingAs($support, 'sanctum')->getJson('/api/finance/ledger')->assertStatus(403);
        $this->actingAs($support, 'sanctum')->getJson('/api/finance/organizations')->assertStatus(403);
        $this->actingAs($support, 'sanctum')->deleteJson("/api/organizations/{$org->id}")->assertStatus(403);
        $this->actingAs($support, 'sanctum')->postJson('/api/organizations/bulk', ['action' => 'deactivate', 'ids' => [$org->id]])->assertStatus(403);
        $this->actingAs($support, 'sanctum')->putJson('/api/payments/gateway-config', ['secret_key' => 'sk_test_123456789'])->assertStatus(403);
        $this->actingAs($support, 'sanctum')->getJson('/api/audit-logs')->assertStatus(403);
    }

    public function test_finance_role_permissions_are_enforced_on_api(): void
    {
        $finance = $this->createStaff(AdminRole::FINANCE);
        $org = Organization::create([
            'name' => 'Finance View Org',
            'slug' => 'finance-view-org',
            'billing_email' => 'billing@fin.test',
            'status' => 'active',
        ]);
        $agent = Agent::create([
            'organization_id' => $org->id,
            'name' => 'Fin Agent',
            'phone_number' => '+14155550122',
            'voice' => 'alloy',
            'languages' => ['en-US'],
            'direction' => 'outbound',
            'call_type' => 'web',
            'status' => 'active',
        ]);

        // Finance CAN access finance ledger, org totals, and packages
        $this->actingAs($finance, 'sanctum')->getJson('/api/finance/ledger')->assertStatus(200);
        $this->actingAs($finance, 'sanctum')->getJson('/api/finance/organizations')->assertStatus(200);
        $this->actingAs($finance, 'sanctum')->postJson('/api/packages', [
            'name' => 'Finance Bundle',
            'price_cents' => 5000,
            'credits_given' => 5000,
        ])->assertStatus(201);

        // Finance CANNOT mutate orgs, agents, gateway keys, or create campaigns
        $this->actingAs($finance, 'sanctum')->postJson('/api/organizations', ['name' => 'Blocked', 'billing_email' => 'x@y.com'])->assertStatus(403);
        $this->actingAs($finance, 'sanctum')->deleteJson("/api/organizations/{$org->id}")->assertStatus(403);
        $this->actingAs($finance, 'sanctum')->putJson('/api/payments/gateway-config', ['secret_key' => 'sk_test_999'])->assertStatus(403);
        $this->actingAs($finance, 'sanctum')->postJson('/api/campaigns', [
            'organization_id' => $org->id,
            'agent_id' => $agent->id,
            'name' => 'Blocked Campaign',
            'outbound_number' => '+14155550122',
            'contacts' => [['phone' => '+14155550199']],
        ])->assertStatus(403);
    }

    public function test_super_admin_has_full_access(): void
    {
        $superAdmin = $this->createStaff(AdminRole::SUPER_ADMIN);
        $org = Organization::create([
            'name' => 'Super Admin Org',
            'slug' => 'super-admin-org',
            'billing_email' => 'admin@org.test',
            'status' => 'active',
        ]);

        $this->actingAs($superAdmin, 'sanctum')->getJson('/api/dashboard')->assertStatus(200);
        $this->actingAs($superAdmin, 'sanctum')->getJson('/api/finance/ledger')->assertStatus(200);
        $this->actingAs($superAdmin, 'sanctum')->getJson('/api/audit-logs')->assertStatus(200);
        $this->actingAs($superAdmin, 'sanctum')->deleteJson("/api/organizations/{$org->id}")->assertStatus(200);
        $this->assertSoftDeleted('organizations', ['id' => $org->id]);
    }
}

