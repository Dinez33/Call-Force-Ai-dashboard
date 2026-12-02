<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Jobs\SendMonthlyFinanceReportJob;
use App\Models\CallTransaction;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

class FinanceController extends Controller
{
    public function ledger(Request $request): JsonResponse
    {
        $perPage = min(100, max(10, (int) $request->integer('per_page', 25)));
        $baseQuery = $this->buildLedgerQuery($request);

        $summaryRow = (clone $baseQuery)
            ->selectRaw('
                COUNT(*) as total_calls,
                COALESCE(SUM(duration_seconds), 0) as total_duration_seconds,
                COALESCE(SUM(cost_cents), 0) as total_cost_cents,
                COALESCE(SUM(revenue_cents), 0) as total_revenue_cents,
                COALESCE(SUM(profit_cents), 0) as total_profit_cents
            ')
            ->first();

        $paginated = (clone $baseQuery)
            ->with([
                'organization:id,name',
                'agent:id,name,phone_number,call_type',
            ])
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->paginate($perPage);

        $rev = (int) ($summaryRow->total_revenue_cents ?? 0);
        $profit = (int) ($summaryRow->total_profit_cents ?? 0);

        return response()->json([
            'summary' => [
                'total_calls' => (int) ($summaryRow->total_calls ?? 0),
                'total_duration_seconds' => (int) ($summaryRow->total_duration_seconds ?? 0),
                'total_cost_cents' => (int) ($summaryRow->total_cost_cents ?? 0),
                'total_revenue_cents' => $rev,
                'total_profit_cents' => $profit,
                'margin_pct' => $rev > 0 ? round(($profit / $rev) * 100, 2) : 0.0,
            ],
            'ledger' => $paginated,
        ]);
    }

    public function exportLedger(Request $request): StreamedResponse
    {
        $query = $this->buildLedgerQuery($request)
            ->with(['organization:id,name', 'agent:id,name'])
            ->orderByDesc('occurred_at')
            ->orderByDesc('id');

        $filename = 'finance_ledger_' . now()->format('Ymd_His') . '.csv';

        return response()->streamDownload(function () use ($query) {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, [
                'Call SID', 'Organization', 'Agent', 'Direction', 'Call Type',
                'From', 'To', 'Duration (s)', 'Cost (USD)', 'Revenue (USD)',
                'Profit/Loss (USD)', 'Status', 'Occurred At',
            ]);

            $query->chunk(500, function ($rows) use ($handle) {
                foreach ($rows as $tx) {
                    fputcsv($handle, [
                        $tx->call_sid,
                        $tx->organization?->name ?? 'N/A',
                        $tx->agent?->name ?? 'N/A',
                        $tx->direction,
                        $tx->call_type,
                        $tx->from_number,
                        $tx->to_number,
                        $tx->duration_seconds,
                        number_format($tx->cost_cents / 100, 2, '.', ''),
                        number_format($tx->revenue_cents / 100, 2, '.', ''),
                        number_format($tx->profit_cents / 100, 2, '.', ''),
                        $tx->status,
                        $tx->occurred_at?->toIso8601String(),
                    ]);
                }
            });

            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function organizationTotals(Request $request): JsonResponse
    {
        $perPage = min(100, max(5, (int) $request->integer('per_page', 20)));
        $profitFilter = $request->input('profit_filter', 'all'); // all, profit, loss
        $sortBy = in_array($request->input('sort_by'), ['total_revenue_cents', 'total_cost_cents', 'total_profit_cents', 'total_calls', 'margin_pct', 'name'], true)
            ? $request->input('sort_by')
            : 'total_profit_cents';
        $sortDir = $request->input('sort_dir') === 'asc' ? 'asc' : 'desc';

        $dateFrom = $request->input('date_from');
        $dateTo = $request->input('date_to');

        $txAgg = CallTransaction::query()
            ->select([
                'organization_id',
                DB::raw('COUNT(*) as total_calls'),
                DB::raw('COALESCE(SUM(duration_seconds), 0) as total_duration_seconds'),
                DB::raw('COALESCE(SUM(cost_cents), 0) as total_cost_cents'),
                DB::raw('COALESCE(SUM(revenue_cents), 0) as total_revenue_cents'),
                DB::raw('COALESCE(SUM(profit_cents), 0) as total_profit_cents'),
            ])
            ->when($dateFrom, fn ($q) => $q->whereDate('occurred_at', '>=', $dateFrom))
            ->when($dateTo, fn ($q) => $q->whereDate('occurred_at', '<=', $dateTo))
            ->groupBy('organization_id');

        $query = Organization::query()
            ->joinSub($txAgg, 'agg', 'agg.organization_id', '=', 'organizations.id')
            ->select([
                'organizations.id',
                'organizations.name',
                'organizations.status',
                'organizations.wallet_balance_credits',
                'agg.total_calls',
                'agg.total_duration_seconds',
                'agg.total_cost_cents',
                'agg.total_revenue_cents',
                'agg.total_profit_cents',
                DB::raw('CASE WHEN agg.total_revenue_cents > 0 THEN ROUND((agg.total_profit_cents * 100.0) / agg.total_revenue_cents, 2) ELSE 0 END as margin_pct'),
            ])
            ->when($request->filled('search'), function ($q) use ($request) {
                $term = '%' . $request->string('search') . '%';
                $q->where('organizations.name', 'like', $term);
            })
            ->when($profitFilter === 'profit', fn ($q) => $q->where('agg.total_profit_cents', '>', 0))
            ->when($profitFilter === 'loss', fn ($q) => $q->where('agg.total_profit_cents', '<', 0))
            ->orderBy($sortBy, $sortDir);

        return response()->json($query->paginate($perPage));
    }

    public function sendMonthlyReport(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['nullable', 'email'],
            'year_month' => ['nullable', 'date_format:Y-m'],
        ]);

        SendMonthlyFinanceReportJob::dispatch(
            $validated['email'] ?? null,
            $validated['year_month'] ?? null,
        );

        return response()->json([
            'message' => 'Monthly finance report email has been queued.',
        ], 202);
    }

    private function buildLedgerQuery(Request $request): Builder
    {
        $profitFilter = $request->input('profit_filter', 'all');

        return CallTransaction::query()
            ->when($request->filled('organization_id'), fn ($q) => $q->where('organization_id', $request->integer('organization_id')))
            ->when($request->filled('agent_id'), fn ($q) => $q->where('agent_id', $request->integer('agent_id')))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->input('status')))
            ->when($request->filled('direction') && in_array($request->input('direction'), ['inbound', 'outbound'], true), fn ($q) => $q->where('direction', $request->input('direction')))
            ->when($request->filled('call_type') && in_array($request->input('call_type'), ['sip', 'web'], true), fn ($q) => $q->where('call_type', $request->input('call_type')))
            ->when($profitFilter === 'profit', fn ($q) => $q->where('profit_cents', '>', 0))
            ->when($profitFilter === 'loss', fn ($q) => $q->where('profit_cents', '<', 0))
            ->when($request->filled('date_from'), fn ($q) => $q->whereDate('occurred_at', '>=', $request->input('date_from')))
            ->when($request->filled('date_to'), fn ($q) => $q->whereDate('occurred_at', '<=', $request->input('date_to')))
            ->when($request->filled('search'), function ($q) use ($request) {
                $term = '%' . $request->string('search') . '%';
                $q->where(function ($sub) use ($term) {
                    $sub->where('call_sid', 'like', $term)
                        ->orWhere('from_number', 'like', $term)
                        ->orWhere('to_number', 'like', $term)
                        ->orWhereHas('organization', fn ($org) => $org->where('name', 'like', $term))
                        ->orWhereHas('agent', fn ($agent) => $agent->where('name', 'like', $term));
                });
            });
    }
}
