<?php

namespace App\Jobs;

use App\Mail\MonthlyFinanceReportMail;
use App\Models\CallTransaction;
use App\Services\AuditLogger;
use Carbon\Carbon;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

class SendMonthlyFinanceReportJob implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly ?string $recipientEmail = null,
        public readonly ?string $yearMonth = null,
    ) {
    }

    public function handle(): void
    {
        $targetMonth = $this->yearMonth
            ? Carbon::createFromFormat('Y-m', $this->yearMonth)->startOfMonth()
            : now()->subMonthNoOverflow()->startOfMonth();

        $start = $targetMonth->copy()->startOfMonth();
        $end = $targetMonth->copy()->endOfMonth();

        $summary = CallTransaction::query()
            ->whereBetween('occurred_at', [$start, $end])
            ->selectRaw('
                COUNT(*) as total_calls,
                COALESCE(SUM(duration_seconds), 0) as total_duration_seconds,
                COALESCE(SUM(cost_cents), 0) as total_cost_cents,
                COALESCE(SUM(revenue_cents), 0) as total_revenue_cents,
                COALESCE(SUM(profit_cents), 0) as total_profit_cents
            ')
            ->first();

        $topOrgs = CallTransaction::query()
            ->join('organizations', 'organizations.id', '=', 'call_transactions.organization_id')
            ->whereBetween('call_transactions.occurred_at', [$start, $end])
            ->groupBy('organizations.id', 'organizations.name')
            ->select([
                'organizations.id',
                'organizations.name',
                DB::raw('COUNT(*) as calls_count'),
                DB::raw('SUM(call_transactions.revenue_cents) as revenue_cents'),
                DB::raw('SUM(call_transactions.cost_cents) as cost_cents'),
                DB::raw('SUM(call_transactions.profit_cents) as profit_cents'),
            ])
            ->orderByDesc('revenue_cents')
            ->limit(10)
            ->get()
            ->map(fn ($row) => [
                'name' => $row->name,
                'calls_count' => (int) $row->calls_count,
                'revenue_usd' => round(((int) $row->revenue_cents) / 100, 2),
                'cost_usd' => round(((int) $row->cost_cents) / 100, 2),
                'profit_usd' => round(((int) $row->profit_cents) / 100, 2),
            ])
            ->all();

        $revenueCents = (int) ($summary->total_revenue_cents ?? 0);
        $costCents = (int) ($summary->total_cost_cents ?? 0);
        $profitCents = (int) ($summary->total_profit_cents ?? 0);

        $report = [
            'month_label' => $targetMonth->format('F Y'),
            'total_calls' => (int) ($summary->total_calls ?? 0),
            'total_minutes' => round(((int) ($summary->total_duration_seconds ?? 0)) / 60, 1),
            'revenue_usd' => round($revenueCents / 100, 2),
            'cost_usd' => round($costCents / 100, 2),
            'profit_usd' => round($profitCents / 100, 2),
            'margin_pct' => $revenueCents > 0 ? round(($profitCents / $revenueCents) * 100, 2) : 0.0,
            'top_organizations' => $topOrgs,
        ];

        $recipient = $this->recipientEmail ?: (string) config('callforce.finance_report_email');

        Mail::to($recipient)->send(new MonthlyFinanceReportMail($report));

        AuditLogger::log(
            action: 'finance.monthly_report_sent',
            summary: "Queued monthly finance report ({$report['month_label']}) sent to {$recipient}",
            newValues: [
                'recipient' => $recipient,
                'month' => $targetMonth->format('Y-m'),
                'total_calls' => $report['total_calls'],
                'profit_usd' => $report['profit_usd'],
            ],
        );
    }
}

