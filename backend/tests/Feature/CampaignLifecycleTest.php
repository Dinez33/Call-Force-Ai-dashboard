<?php

namespace Tests\Feature;

use App\Enums\AdminRole;
use App\Enums\CampaignContactStatus;
use App\Enums\CampaignStatus;
use App\Jobs\DialCampaignContactJob;
use App\Jobs\ProcessCampaignJob;
use App\Models\Agent;
use App\Models\Campaign;
use App\Models\CampaignContact;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class CampaignLifecycleTest extends TestCase
{
    use RefreshDatabase;

    private function seedOrgAndAgents(): array
    {
        $support = User::create([
            'name' => 'Support Lead',
            'email' => 'support@camp.test',
            'password' => Hash::make('Password123!'),
            'role' => AdminRole::SUPPORT,
            'is_active' => true,
        ]);

        $org = Organization::create([
            'name' => 'Outbound Motors',
            'slug' => 'outbound-motors',
            'billing_email' => 'ops@motors.test',
            'status' => 'active',
            'wallet_balance_credits' => 50000,
            'max_concurrent_calls' => 2,
        ]);

        $agent1 = Agent::create([
            'organization_id' => $org->id,
            'name' => 'Dialer One',
            'phone_number' => '+14155550101',
            'voice' => 'nova',
            'languages' => ['en-US'],
            'direction' => 'outbound',
            'call_type' => 'sip',
            'status' => 'active',
        ]);

        $agent2 = Agent::create([
            'organization_id' => $org->id,
            'name' => 'Dialer Two',
            'phone_number' => '+14155550102',
            'voice' => 'echo',
            'languages' => ['en-US'],
            'direction' => 'outbound',
            'call_type' => 'sip',
            'status' => 'active',
        ]);

        return [$support, $org, $agent1, $agent2];
    }

    public function test_csv_upload_deduplicates_validates_e164_and_blocks_active_org_numbers(): void
    {
        Queue::fake();
        [$support, $org, $agent1, $agent2] = $this->seedOrgAndAgents();

        $csv1 = implode("\n", [
            'phone,name,context,company',
            '+14155551001,Alice,VIP renewal,Acme',
            '+14155551001,Alice Duplicate,Should dedupe,Acme',
            '4155551002,Invalid E164,Missing plus,Beta',
            '+14155551003,Bob,Trial follow up,Gamma',
        ]);
        $file1 = UploadedFile::fake()->createWithContent('wave1.csv', $csv1);

        $res1 = $this->actingAs($support, 'sanctum')->post('/api/campaigns', [
            'organization_id' => $org->id,
            'agent_id' => $agent1->id,
            'name' => 'Wave One',
            'outbound_number' => '+14155550101',
            'file' => $file1,
        ]);

        $res1->assertStatus(201)
            ->assertJsonPath('import_summary.inserted_count', 2)
            ->assertJsonPath('import_summary.duplicates_removed', 1)
            ->assertJsonPath('import_summary.invalid_count', 1);

        $campaign1Id = $res1->json('campaign.id');

        // Only 1 active campaign per agent
        $fileRetrySameAgent = UploadedFile::fake()->createWithContent('wave_same_agent.csv', "phone,name\n+14155551099,Charlie\n");
        $this->actingAs($support, 'sanctum')->post('/api/campaigns', [
            'organization_id' => $org->id,
            'agent_id' => $agent1->id,
            'name' => 'Second On Same Agent',
            'outbound_number' => '+14155550101',
            'file' => $fileRetrySameAgent,
        ])->assertStatus(422);

        // Using agent2 in SAME org: +14155551001 is blocked because it's active in Wave One, +14155551004 is allowed
        $csv2 = implode("\n", [
            'phone,name,context,company',
            '+14155551001,Alice Blocked,Already active in Wave One,Acme',
            '+14155551004,Dana Allowed,Fresh lead,Delta',
        ]);
        $file2 = UploadedFile::fake()->createWithContent('wave2.csv', $csv2);

        $res2 = $this->actingAs($support, 'sanctum')->post('/api/campaigns', [
            'organization_id' => $org->id,
            'agent_id' => $agent2->id,
            'name' => 'Wave Two',
            'outbound_number' => '+14155550102',
            'file' => $file2,
        ]);

        $res2->assertStatus(201)
            ->assertJsonPath('import_summary.inserted_count', 1)
            ->assertJsonPath('import_summary.blocked_count', 1);

        $campaign2Id = $res2->json('campaign.id');
        $this->assertFalse(CampaignContact::where('campaign_id', $campaign2Id)->where('phone_number', '+14155551001')->exists());
        $this->assertTrue(CampaignContact::where('campaign_id', $campaign2Id)->where('phone_number', '+14155551004')->exists());
        $this->assertNotEquals($campaign1Id, $campaign2Id);
    }

    public function test_campaign_pause_resume_and_stop_behaviour(): void
    {
        Queue::fake();
        [$support, $org, $agent1] = $this->seedOrgAndAgents();

        $res = $this->actingAs($support, 'sanctum')->postJson('/api/campaigns', [
            'organization_id' => $org->id,
            'agent_id' => $agent1->id,
            'name' => 'Pause Stop Test',
            'outbound_number' => '+14155550101',
            'contacts' => [
                ['phone' => '+14155552001', 'name' => 'One'],
                ['phone' => '+14155552002', 'name' => 'Two'],
                ['phone' => '+14155552003', 'name' => 'Three'],
            ],
        ]);
        $res->assertStatus(201);
        $campaignId = $res->json('campaign.id');

        // Mark first contact ended to simulate mid-campaign progress
        CampaignContact::where('campaign_id', $campaignId)
            ->where('phone_number', '+14155552001')
            ->update(['status' => CampaignContactStatus::ENDED->value, 'attempts' => 1, 'duration_seconds' => 45]);

        // Pause campaign -> remaining stay pending
        $this->actingAs($support, 'sanctum')
            ->postJson("/api/campaigns/{$campaignId}/pause")
            ->assertStatus(200)
            ->assertJsonPath('campaign.status', CampaignStatus::PAUSED->value)
            ->assertJsonPath('progress.pending', 2)
            ->assertJsonPath('progress.ended', 1);

        // Resume campaign -> dispatches ProcessCampaignJob
        $this->actingAs($support, 'sanctum')
            ->postJson("/api/campaigns/{$campaignId}/resume")
            ->assertStatus(200)
            ->assertJsonPath('campaign.status', CampaignStatus::RUNNING->value);

        Queue::assertPushed(ProcessCampaignJob::class);

        // Stop campaign -> remaining pending contacts become cancelled, ended contact remains ended
        $this->actingAs($support, 'sanctum')
            ->postJson("/api/campaigns/{$campaignId}/stop")
            ->assertStatus(200)
            ->assertJsonPath('campaign.status', CampaignStatus::STOPPED->value)
            ->assertJsonPath('cancelled_contacts', 2)
            ->assertJsonPath('progress.cancelled', 2)
            ->assertJsonPath('progress.pending', 0)
            ->assertJsonPath('progress.ended', 1);

        // Export CSV & XLSX reports work cleanly
        $this->actingAs($support, 'sanctum')->get("/api/campaigns/{$campaignId}/export?format=csv")->assertStatus(200);
        $this->actingAs($support, 'sanctum')->get("/api/campaigns/{$campaignId}/export?format=xlsx")->assertStatus(200);
    }

    public function test_per_organization_concurrency_limit_is_respected(): void
    {
        Queue::fake();
        [$support, $org, $agent1] = $this->seedOrgAndAgents();

        // Org has max_concurrent_calls = 2
        $res = $this->actingAs($support, 'sanctum')->postJson('/api/campaigns', [
            'organization_id' => $org->id,
            'agent_id' => $agent1->id,
            'name' => 'Concurrency Test',
            'outbound_number' => '+14155550101',
            'contacts' => [
                ['phone' => '+14155553001', 'name' => 'C1'],
                ['phone' => '+14155553002', 'name' => 'C2'],
                ['phone' => '+14155553003', 'name' => 'C3'],
                ['phone' => '+14155553004', 'name' => 'C4'],
            ],
        ])->assertStatus(201);

        $campaignId = $res->json('campaign.id');

        // Run ProcessCampaignJob synchronously while DialCampaignContactJob stays faked in Queue
        (new ProcessCampaignJob($campaignId))->handle();

        // Only 2 contacts should be claimed into dialing (respecting org max_concurrent_calls = 2)
        $dialingCount = CampaignContact::where('campaign_id', $campaignId)
            ->where('status', CampaignContactStatus::DIALING->value)
            ->count();
        $pendingCount = CampaignContact::where('campaign_id', $campaignId)
            ->where('status', CampaignContactStatus::PENDING->value)
            ->count();

        $this->assertSame(2, $dialingCount);
        $this->assertSame(2, $pendingCount);
        Queue::assertPushed(DialCampaignContactJob::class, 2);
    }
}

