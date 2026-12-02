<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CallTransaction;
use App\Models\Organization;
use App\Services\AuditLogger;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class OrganizationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $perPage = min(100, max(5, (int) $request->integer('per_page', 15)));
        $sortBy = in_array($request->input('sort_by'), ['name', 'wallet_balance_credits', 'created_at', 'agents_count', 'status'], true)
            ? $request->input('sort_by')
            : 'created_at';
        $sortDir = $request->input('sort_dir') === 'asc' ? 'asc' : 'desc';

        $query = $this->buildFilteredQuery($request)
            ->withCount(['agents', 'campaigns'])
            ->withSum('callTransactions as total_revenue_cents', 'revenue_cents')
            ->withSum('callTransactions as total_profit_cents', 'profit_cents')
            ->orderBy($sortBy, $sortDir);

        return response()->json($query->paginate($perPage));
    }

    public function export(Request $request): StreamedResponse
    {
        $query = $this->buildFilteredQuery($request)
            ->withCount(['agents', 'campaigns'])
            ->withSum('callTransactions as total_revenue_cents', 'revenue_cents')
            ->withSum('callTransactions as total_cost_cents', 'cost_cents')
            ->withSum('callTransactions as total_profit_cents', 'profit_cents')
            ->orderBy('id');

        $filename = 'organizations_' . now()->format('Ymd_His') . '.csv';

        return response()->streamDownload(function () use ($query) {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, [
                'ID', 'Name', 'Slug', 'Billing Email', 'Phone', 'Status',
                'SMS Enabled', 'Call Transfer', 'Caller Memory',
                'Wallet Balance (Credits)', 'Max Concurrent Calls',
                'Agents Count', 'Campaigns Count', 'Revenue (USD)', 'Cost (USD)', 'Profit (USD)', 'Created At',
            ]);

            $query->chunk(500, function ($rows) use ($handle) {
                foreach ($rows as $org) {
                    fputcsv($handle, [
                        $org->id,
                        $org->name,
                        $org->slug,
                        $org->billing_email,
                        $org->phone ?? '',
                        $org->status,
                        $org->has_sms ? 'Yes' : 'No',
                        $org->has_call_transfer ? 'Yes' : 'No',
                        $org->has_caller_memory ? 'Yes' : 'No',
                        $org->wallet_balance_credits,
                        $org->max_concurrent_calls,
                        $org->agents_count,
                        $org->campaigns_count,
                        number_format(((int) ($org->total_revenue_cents ?? 0)) / 100, 2, '.', ''),
                        number_format(((int) ($org->total_cost_cents ?? 0)) / 100, 2, '.', ''),
                        number_format(((int) ($org->total_profit_cents ?? 0)) / 100, 2, '.', ''),
                        $org->created_at?->toIso8601String(),
                    ]);
                }
            });

            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'slug' => ['nullable', 'string', 'max:180', 'unique:organizations,slug'],
            'billing_email' => ['required', 'email', 'max:191'],
            'phone' => ['nullable', 'string', 'max:32'],
            'status' => ['nullable', 'in:active,inactive'],
            'has_sms' => ['boolean'],
            'has_call_transfer' => ['boolean'],
            'has_caller_memory' => ['boolean'],
            'wallet_balance_credits' => ['nullable', 'integer', 'min:0'],
            'max_concurrent_calls' => ['nullable', 'integer', 'min:1', 'max:100'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $slug = $validated['slug'] ?? $this->uniqueSlug($validated['name']);

        $org = Organization::create([
            'name' => $validated['name'],
            'slug' => $slug,
            'billing_email' => $validated['billing_email'],
            'phone' => $validated['phone'] ?? null,
            'status' => $validated['status'] ?? 'active',
            'has_sms' => (bool) ($validated['has_sms'] ?? false),
            'has_call_transfer' => (bool) ($validated['has_call_transfer'] ?? false),
            'has_caller_memory' => (bool) ($validated['has_caller_memory'] ?? false),
            'wallet_balance_credits' => (int) ($validated['wallet_balance_credits'] ?? 0),
            'max_concurrent_calls' => (int) ($validated['max_concurrent_calls'] ?? config('callforce.default_org_concurrency', 5)),
            'notes' => $validated['notes'] ?? null,
        ]);

        AuditLogger::log(
            action: 'organization.created',
            summary: "Created organization {$org->name}",
            entityType: 'Organization',
            entityId: $org->id,
            newValues: $org->toArray(),
            request: $request,
        );

        return response()->json(['organization' => $org], 201);
    }

    public function show(int $id, Request $request): JsonResponse
    {
        $org = Organization::withTrashed()
            ->withCount(['agents', 'campaigns'])
            ->findOrFail($id);

        $agents = $org->agents()
            ->orderByDesc('created_at')
            ->get();

        $txPerPage = min(50, max(5, (int) $request->integer('tx_per_page', 15)));
        $transactions = CallTransaction::query()
            ->with(['agent:id,name,phone_number,call_type'])
            ->where('organization_id', $org->id)
            ->orderByDesc('occurred_at')
            ->paginate($txPerPage, ['*'], 'tx_page');

        $purchases = $org->packagePurchases()
            ->with('package:id,name,price_cents,credits_given')
            ->orderByDesc('created_at')
            ->limit(20)
            ->get();

        $walletLedger = $org->walletLedgerEntries()
            ->orderByDesc('created_at')
            ->limit(25)
            ->get();

        $financials = CallTransaction::query()
            ->where('organization_id', $org->id)
            ->selectRaw('
                COUNT(*) as total_calls,
                COALESCE(SUM(duration_seconds), 0) as total_duration_seconds,
                COALESCE(SUM(cost_cents), 0) as total_cost_cents,
                COALESCE(SUM(revenue_cents), 0) as total_revenue_cents,
                COALESCE(SUM(profit_cents), 0) as total_profit_cents
            ')
            ->first();

        $rev = (int) ($financials->total_revenue_cents ?? 0);
        $profit = (int) ($financials->total_profit_cents ?? 0);

        return response()->json([
            'organization' => $org,
            'agents' => $agents,
            'transactions' => $transactions,
            'purchases' => $purchases,
            'wallet_ledger' => $walletLedger,
            'financial_summary' => [
                'total_calls' => (int) ($financials->total_calls ?? 0),
                'total_duration_seconds' => (int) ($financials->total_duration_seconds ?? 0),
                'total_cost_cents' => (int) ($financials->total_cost_cents ?? 0),
                'total_revenue_cents' => $rev,
                'total_profit_cents' => $profit,
                'margin_pct' => $rev > 0 ? round(($profit / $rev) * 100, 2) : 0.0,
            ],
        ]);
    }

    public function update(int $id, Request $request): JsonResponse
    {
        $org = Organization::withTrashed()->findOrFail($id);
        $oldValues = $org->only([
            'name', 'billing_email', 'phone', 'status',
            'has_sms', 'has_call_transfer', 'has_caller_memory', 'max_concurrent_calls',
        ]);

        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:160'],
            'billing_email' => ['sometimes', 'required', 'email', 'max:191'],
            'phone' => ['nullable', 'string', 'max:32'],
            'status' => ['sometimes', 'in:active,inactive'],
            'has_sms' => ['sometimes', 'boolean'],
            'has_call_transfer' => ['sometimes', 'boolean'],
            'has_caller_memory' => ['sometimes', 'boolean'],
            'max_concurrent_calls' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $org->update($validated);

        AuditLogger::log(
            action: 'organization.updated',
            summary: "Updated organization {$org->name}",
            entityType: 'Organization',
            entityId: $org->id,
            oldValues: $oldValues,
            newValues: $validated,
            request: $request,
        );

        return response()->json(['organization' => $org->fresh()]);
    }

    public function toggleStatus(int $id, Request $request): JsonResponse
    {
        $org = Organization::findOrFail($id);
        $oldStatus = $org->status;
        $newStatus = $org->status === 'active' ? 'inactive' : 'active';
        $org->update(['status' => $newStatus]);

        AuditLogger::log(
            action: 'organization.status_toggled',
            summary: "Changed {$org->name} status from {$oldStatus} to {$newStatus}",
            entityType: 'Organization',
            entityId: $org->id,
            oldValues: ['status' => $oldStatus],
            newValues: ['status' => $newStatus],
            request: $request,
        );

        return response()->json(['organization' => $org]);
    }

    public function destroy(int $id, Request $request): JsonResponse
    {
        $org = Organization::findOrFail($id);
        $org->delete();

        AuditLogger::log(
            action: 'organization.soft_deleted',
            summary: "Soft-deleted organization {$org->name}",
            entityType: 'Organization',
            entityId: $org->id,
            request: $request,
        );

        return response()->json(['message' => 'Organization soft-deleted.']);
    }

    public function restore(int $id, Request $request): JsonResponse
    {
        $org = Organization::onlyTrashed()->findOrFail($id);
        $org->restore();

        AuditLogger::log(
            action: 'organization.restored',
            summary: "Restored organization {$org->name}",
            entityType: 'Organization',
            entityId: $org->id,
            request: $request,
        );

        return response()->json(['organization' => $org]);
    }

    public function bulk(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'action' => ['required', 'in:activate,deactivate,delete,restore'],
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer'],
        ]);

        $ids = $validated['ids'];
        $action = $validated['action'];

        $affected = DB::transaction(function () use ($action, $ids) {
            return match ($action) {
                'activate' => Organization::whereIn('id', $ids)->update(['status' => 'active']),
                'deactivate' => Organization::whereIn('id', $ids)->update(['status' => 'inactive']),
                'delete' => Organization::whereIn('id', $ids)->delete(),
                'restore' => Organization::onlyTrashed()->whereIn('id', $ids)->restore(),
            };
        });

        AuditLogger::log(
            action: "organization.bulk_{$action}",
            summary: "Bulk action '{$action}' on {$affected} organizations",
            newValues: ['action' => $action, 'ids' => $ids, 'affected' => $affected],
            request: $request,
        );

        return response()->json([
            'message' => "Bulk action '{$action}' completed.",
            'affected' => $affected,
        ]);
    }

    private function buildFilteredQuery(Request $request): Builder
    {
        $status = $request->input('status');
        $dateFrom = $request->input('date_from') ?: $request->input('created_from');
        $dateTo = $request->input('date_to') ?: $request->input('created_to');

        $query = Organization::query();

        if ($status === 'trashed') {
            $query->onlyTrashed();
        } elseif ($status === 'with_trashed') {
            $query->withTrashed();
        } elseif (in_array($status, ['active', 'inactive'], true)) {
            $query->where('status', $status);
        }

        if ($request->filled('search')) {
            $term = '%' . $request->string('search') . '%';
            $query->where(function ($sub) use ($term) {
                $sub->where('name', 'like', $term)
                    ->orWhere('slug', 'like', $term)
                    ->orWhere('billing_email', 'like', $term)
                    ->orWhere('phone', 'like', $term);
            });
        }

        if ($dateFrom) {
            $query->whereDate('created_at', '>=', $dateFrom);
        }
        if ($dateTo) {
            $query->whereDate('created_at', '<=', $dateTo);
        }

        foreach (['has_sms', 'has_call_transfer', 'has_caller_memory'] as $flag) {
            if ($request->has($flag) && $request->input($flag) !== '' && $request->input($flag) !== null) {
                $bool = filter_var($request->input($flag), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
                if ($bool !== null) {
                    $query->where($flag, $bool);
                }
            }
        }

        return $query;
    }

    private function uniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'org';
        $slug = $base;
        $counter = 1;

        while (Organization::withTrashed()->where('slug', $slug)->exists()) {
            $slug = "{$base}-{$counter}";
            $counter++;
        }

        return $slug;
    }
}
