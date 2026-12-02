<?php

namespace App\Http\Controllers\Api;

use App\Enums\CampaignStatus;
use App\Http\Controllers\Controller;
use App\Models\Agent;
use App\Models\CallTransaction;
use App\Models\Campaign;
use App\Models\Organization;
use App\Models\PackagePurchase;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function index(): JsonResponse
    {
        $now = Carbon::now();
        $monthStart = $now->copy()->startOfMonth();
        $monthEnd = $now->copy()->endOfMonth();
        $prevMonthStart = $now->copy()->subMonthNoOverflow()->startOfMonth();
        $prevMonthEnd = $now->copy()->subMonthNoOverflow()->endOfMonth();

        $orgCounts = Organization::query()
            ->selectRaw("
                COUNT(*) as total,
                SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) as active_count,
                SUM(CASE WHEN status = 'inactive' THEN 1 ELSE 0 END) as inactive_count
            ")
            ->first();

        $agentCounts = Agent::query()
            ->selectRaw("
                COUNT(*) as total,
                SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) as active_count,
                SUM(CASE WHEN status = 'inactive' THEN 1 ELSE 0 END) as inactive_count
            ")
            ->first();

        $thisMonthStats = CallTransaction::query()
            ->whereBetween('occurred_at', [$monthStart, $monthEnd])
            ->selectRaw('
                COUNT(*) as total_calls,
                COALESCE(SUM(cost_cents), 0) as cost_cents,
                COALESCE(SUM(revenue_cents), 0) as revenue_cents,
                COALESCE(SUM(profit_cents), 0) as profit_cents
            ')
            ->first();

        $prevMonthCalls = CallTransaction::query()
            ->whereBetween('occurred_at', [$prevMonthStart, $prevMonthEnd])
            ->count();

        $allTimeStats = CallTransaction::query()
            ->selectRaw('
                COUNT(*) as total_calls,
                COALESCE(SUM(cost_cents), 0) as cost_cents,
                COALESCE(SUM(revenue_cents), 0) as revenue_cents,
                COALESCE(SUM(profit_cents), 0) as profit_cents
            ')
            ->first();

        // Single aggregated SQL query for 12-month Revenue vs Cost chart
        $seriesStart = $now->copy()->subMonthsNoOverflow(11)->startOfMonth();
        $driver = DB::connection()->getDriverName();
        $monthExpr = $driver === 'sqlite'
            ? "strftime('%Y-%m', occurred_at)"
            : "DATE_FORMAT(occurred_at, '%Y-%m')";

        $monthlyRows = CallTransaction::query()
            ->where('occurred_at', '>=', $seriesStart)
            ->selectRaw("
                {$monthExpr} as ym,
                COUNT(*) as calls_count,
                COALESCE(SUM(revenue_cents), 0) as revenue_cents,
                COALESCE(SUM(cost_cents), 0) as cost_cents,
                COALESCE(SUM(profit_cents), 0) as profit_cents
            ")
            ->groupBy('ym')
            ->orderBy('ym')
            ->get()
            ->keyBy('ym');

        $monthlySeries = [];
        for ($i = 11; $i >= 0; $i--) {
            $cursor = $now->copy()->subMonthsNoOverflow($i);
            $ym = $cursor->format('Y-m');
            $row = $monthlyRows->get($ym);
            $revCents = (int) ($row->revenue_cents ?? 0);
            $costCents = (int) ($row->cost_cents ?? 0);
            $profitCents = (int) ($row->profit_cents ?? 0);

            $monthlySeries[] = [
                'month' => $ym,
                'label' => $cursor->format('M Y'),
                'calls_count' => (int) ($row->calls_count ?? 0),
                'revenue_usd' => round($revCents / 100, 2),
                'cost_usd' => round($costCents / 100, 2),
                'profit_usd' => round($profitCents / 100, 2),
            ];
        }

        $activeCampaignsCount = Campaign::query()
            ->whereIn('status', CampaignStatus::activeValues())
            ->count();

        $lowBalanceOrgs = Organization::query()
            ->where('status', 'active')
            ->orderBy('wallet_balance_credits')
            ->limit(5)
            ->get(['id', 'name', 'wallet_balance_credits', 'status']);

        $recentPurchases = PackagePurchase::query()
            ->with(['organization:id,name', 'package:id,name'])
            ->latest()
            ->limit(5)
            ->get();

        $monthRev = (int) ($thisMonthStats->revenue_cents ?? 0);
        $monthProfit = (int) ($thisMonthStats->profit_cents ?? 0);
        $allRev = (int) ($allTimeStats->revenue_cents ?? 0);
        $allProfit = (int) ($allTimeStats->profit_cents ?? 0);

        return response()->json([
            'organizations' => [
                'total' => (int) ($orgCounts->total ?? 0),
                'active' => (int) ($orgCounts->active_count ?? 0),
                'inactive' => (int) ($orgCounts->inactive_count ?? 0),
            ],
            'agents' => [
                'total' => (int) ($agentCounts->total ?? 0),
                'active' => (int) ($agentCounts->active_count ?? 0),
                'inactive' => (int) ($agentCounts->inactive_count ?? 0),
            ],
            'calls_this_month' => (int) ($thisMonthStats->total_calls ?? 0),
            'calls_prev_month' => $prevMonthCalls,
            'active_campaigns' => $activeCampaignsCount,
            'this_month' => [
                'revenue_cents' => $monthRev,
                'cost_cents' => (int) ($thisMonthStats->cost_cents ?? 0),
                'profit_cents' => $monthProfit,
                'margin_pct' => $monthRev > 0 ? round(($monthProfit / $monthRev) * 100, 2) : 0.0,
            ],
            'all_time' => [
                'total_calls' => (int) ($allTimeStats->total_calls ?? 0),
                'revenue_cents' => $allRev,
                'cost_cents' => (int) ($allTimeStats->cost_cents ?? 0),
                'profit_cents' => $allProfit,
                'margin_pct' => $allRev > 0 ? round(($allProfit / $allRev) * 100, 2) : 0.0,
            ],
            'monthly_series' => $monthlySeries,
            'low_balance_organizations' => $lowBalanceOrgs,
            'recent_purchases' => $recentPurchases,
        ]);
    }
}

