<?php

namespace Tests\Feature;

use App\Enums\AdminRole;
use App\Jobs\SendMonthlyFinanceReportJob;
use App\Models\Agent;
use App\Models\CallTransaction;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class FinanceTotalsTest extends TestCase
{
    use RefreshDatabase;

    public function test_finance_totals_margin_and_profit_loss_filters(): void
    {
        $finance = User::create([
            'name' => 'Finance Lead',
            'email' => 'fin@ledger.test',
            'password' => Hash::make('Password123!'),
            'role' => AdminRole::FINANCE,
            'is_active' => true,
        ]);

        $profitOrg = Organization::create([
            'name' => 'Profitable Corp',
            'slug' => 'profitable-corp',
            'billing_email' => 'a@profit.test',
            'status' => 'active',
        ]);
        $lossOrg = Organization::create([
            'name' => 'Loss Maker Corp',
            'slug' => 'loss-maker-corp',
            'billing_email' => 'b@loss.test',
            'status' => 'active',
        ]);

        $profitAgent = Agent::create([
            'organization_id' => $profitOrg->id,
            'name' => 'Profit Bot',
            'phone_number' => '+14155550101',
            'voice' => 'nova',
            'languages' => ['en-US'],
            'direction' => 'inbound',
            'call_type' => 'sip',
            'status' => 'active',
        ]);
        $lossAgent = Agent::create([
            'organization_id' => $lossOrg->id,
            'name' => 'Loss Bot',
            'phone_number' => '+14155550102',
            'voice' => 'alloy',
            'languages' => ['en-US'],
            'direction' => 'outbound',
            'call_type' => 'web',
            'status' => 'active',
        ]);

        // Profitable org: revenue 1000 cents, cost 400 cents -> profit 600 cents (60% margin)
        CallTransaction::create([
            'organization_id' => $profitOrg->id,
            'agent_id' => $profitAgent->id,
            'call_sid' => 'CA_FIN_01',
            'direction' => 'inbound',
            'call_type' => 'sip',
            'from_number' => '+14155550999',
            'to_number' => '+14155550101',
            'duration_seconds' => 120,
            'cost_cents' => 400,
            'revenue_cents' => 1000,
            'profit_cents' => 600,
            'credits_deducted' => 1000,
            'status' => 'completed',
            'occurred_at' => now()->subDay(),
        ]);

        // Loss org: revenue 300 cents, cost 500 cents -> profit -200 cents (-66.67% margin)
        CallTransaction::create([
            'organization_id' => $lossOrg->id,
            'agent_id' => $lossAgent->id,
            'call_sid' => 'CA_FIN_02',
            'direction' => 'outbound',
            'call_type' => 'web',
            'from_number' => '+14155550102',
            'to_number' => '+14155550888',
            'duration_seconds' => 90,
            'cost_cents' => 500,
            'revenue_cents' => 300,
            'profit_cents' => -200,
            'credits_deducted' => 300,
            'status' => 'completed',
            'occurred_at' => now()->subDay(),
        ]);

        // All ledger totals
        $this->actingAs($finance, 'sanctum')
            ->getJson('/api/finance/ledger')
            ->assertStatus(200)
            ->assertJsonPath('summary.total_calls', 2)
            ->assertJsonPath('summary.total_cost_cents', 900)
            ->assertJsonPath('summary.total_revenue_cents', 1300)
            ->assertJsonPath('summary.total_profit_cents', 400);

        // Profit-only org totals
        $profitOnly = $this->actingAs($finance, 'sanctum')
            ->getJson('/api/finance/organizations?profit_filter=profit')
            ->assertStatus(200);
        $this->assertCount(1, $profitOnly->json('data'));
        $this->assertSame('Profitable Corp', $profitOnly->json('data.0.name'));
        $this->assertEquals(60.0, (float) $profitOnly->json('data.0.margin_pct'));

        // Loss-only org totals
        $lossOnly = $this->actingAs($finance, 'sanctum')
            ->getJson('/api/finance/organizations?profit_filter=loss')
            ->assertStatus(200);
        $this->assertCount(1, $lossOnly->json('data'));
        $this->assertSame('Loss Maker Corp', $lossOnly->json('data.0.name'));
        $this->assertSame(-200, (int) $lossOnly->json('data.0.total_profit_cents'));

        // CSV Export works cleanly
        $csvRes = $this->actingAs($finance, 'sanctum')
            ->get('/api/finance/ledger/export?profit_filter=profit');
        $csvRes->assertStatus(200);
        $content = $csvRes->streamedContent();
        $this->assertStringContainsString('CA_FIN_01', $content);
        $this->assertStringNotContainsString('CA_FIN_02', $content);
    }

    public function test_monthly_finance_report_job_is_queued(): void
    {
        Queue::fake();

        $finance = User::create([
            'name' => 'Finance Lead',
            'email' => 'fin2@ledger.test',
            'password' => Hash::make('Password123!'),
            'role' => AdminRole::FINANCE,
            'is_active' => true,
        ]);

        $this->actingAs($finance, 'sanctum')
            ->postJson('/api/finance/monthly-report', [
                'email' => 'cfo@callforce.test',
                'year_month' => now()->format('Y-m'),
            ])
            ->assertStatus(202);

        Queue::assertPushed(SendMonthlyFinanceReportJob::class);
    }
}

