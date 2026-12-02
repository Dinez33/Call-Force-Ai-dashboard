import { useCallback, useEffect, useState } from 'react';
import { Link, useParams } from 'react-router-dom';
import { ArrowLeft, Bot, CreditCard, DollarSign, Wallet } from 'lucide-react';
import { api } from '../api/client';
import {
  formatCents,
  formatDuration,
  formatNumber,
  Pagination,
  StatCard,
  StatusBadge,
} from '../components/UiPrimitives';
import type {
  Agent,
  CallTransaction,
  Organization,
  PackagePurchase,
  PaginatedResponse,
} from '../types';

interface OrgDetailResponse {
  organization: Organization;
  agents: Agent[];
  transactions: PaginatedResponse<CallTransaction>;
  purchases: PackagePurchase[];
  wallet_ledger: Array<{
    id: number;
    type: string;
    credits_delta: number;
    balance_after: number;
    description: string;
    created_at: string;
  }>;
  financial_summary: {
    total_calls: number;
    total_duration_seconds: number;
    total_cost_cents: number;
    total_revenue_cents: number;
    total_profit_cents: number;
    margin_pct: number;
  };
}

export function OrganizationDetailPage() {
  const { id } = useParams<{ id: string }>();
  const [detail, setDetail] = useState<OrgDetailResponse | null>(null);
  const [txPage, setTxPage] = useState(1);
  const [tab, setTab] = useState<'agents' | 'transactions' | 'wallet'>('agents');
  const [loading, setLoading] = useState(true);

  const loadDetail = useCallback(async () => {
    setLoading(true);
    try {
      const res = await api.get<OrgDetailResponse>(`/organizations/${id}`, {
        params: { tx_page: txPage, tx_per_page: 15 },
      });
      setDetail(res.data);
    } finally {
      setLoading(false);
    }
  }, [id, txPage]);

  useEffect(() => {
    loadDetail();
  }, [loadDetail]);

  if (loading && !detail) {
    return <div className="text-sm text-slate-400 py-12 text-center">Loading organization profile...</div>;
  }

  if (!detail) {
    return <div className="text-sm text-rose-400 py-12 text-center">Organization not found.</div>;
  }

  const { organization: org, agents, transactions, purchases, wallet_ledger, financial_summary } = detail;

  return (
    <div className="space-y-6">
      <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div>
          <Link to="/organizations" className="inline-flex items-center gap-1.5 text-xs text-indigo-400 hover:text-indigo-300 mb-2">
            <ArrowLeft className="h-3.5 w-3.5" /> Back to Organizations
          </Link>
          <div className="flex items-center gap-3">
            <h1 className="text-2xl font-bold text-white">{org.name}</h1>
            <StatusBadge status={org.status} />
          </div>
          <p className="text-xs text-slate-400 mt-1">
            {org.billing_email} · {org.phone ?? 'No phone'} · Max Concurrency: {org.max_concurrent_calls} calls
          </p>
        </div>
        <div className="flex flex-wrap gap-1.5">
          {org.has_sms && <span className="rounded-full bg-cyan-500/15 border border-cyan-500/30 px-2.5 py-1 text-xs text-cyan-300">SMS</span>}
          {org.has_call_transfer && <span className="rounded-full bg-indigo-500/15 border border-indigo-500/30 px-2.5 py-1 text-xs text-indigo-300">Call Transfer</span>}
          {org.has_caller_memory && <span className="rounded-full bg-purple-500/15 border border-purple-500/30 px-2.5 py-1 text-xs text-purple-300">Caller Memory</span>}
        </div>
      </div>

      <div className="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
        <StatCard
          title="Wallet Balance"
          value={`${formatNumber(org.wallet_balance_credits)} cr`}
          subtitle={`Approx. ${formatCents(org.wallet_balance_credits)} credit value`}
          accent="emerald"
          icon={<Wallet className="h-5 w-5" />}
        />
        <StatCard
          title="AI Voice Agents"
          value={formatNumber(agents.length)}
          subtitle={`${agents.filter((a) => a.status === 'active').length} active`}
          accent="sky"
          icon={<Bot className="h-5 w-5" />}
        />
        <StatCard
          title="Lifetime Revenue"
          value={formatCents(financial_summary.total_revenue_cents)}
          subtitle={`${formatNumber(financial_summary.total_calls)} calls · Cost ${formatCents(financial_summary.total_cost_cents)}`}
          accent="indigo"
          icon={<DollarSign className="h-5 w-5" />}
        />
        <StatCard
          title="Lifetime Profit"
          value={formatCents(financial_summary.total_profit_cents)}
          subtitle={`Gross Margin: ${financial_summary.margin_pct}%`}
          accent={financial_summary.total_profit_cents >= 0 ? 'emerald' : 'rose'}
          icon={<CreditCard className="h-5 w-5" />}
        />
      </div>

      {/* Tabs */}
      <div className="flex gap-2 border-b border-slate-800">
        {[
          { key: 'agents', label: `Agents (${agents.length})` },
          { key: 'transactions', label: `Call Transactions (${formatNumber(transactions.total)})` },
          { key: 'wallet', label: `Wallet & Purchases (${purchases.length})` },
        ].map((t) => (
          <button
            key={t.key}
            type="button"
            onClick={() => setTab(t.key as 'agents' | 'transactions' | 'wallet')}
            className={`px-4 py-2.5 text-xs font-semibold border-b-2 transition-colors ${
              tab === t.key
                ? 'border-indigo-500 text-indigo-300'
                : 'border-transparent text-slate-400 hover:text-slate-200'
            }`}
          >
            {t.label}
          </button>
        ))}
      </div>

      {tab === 'agents' && (
        <div className="rounded-xl border border-slate-800 bg-slate-900/80 overflow-x-auto">
          <table className="w-full text-left text-xs">
            <thead className="bg-slate-950/70 text-slate-400 uppercase border-b border-slate-800">
              <tr>
                <th className="px-4 py-3">Agent Name</th>
                <th className="px-4 py-3">Phone</th>
                <th className="px-4 py-3">Direction / Type</th>
                <th className="px-4 py-3">Voice &amp; Languages</th>
                <th className="px-4 py-3">Transfer</th>
                <th className="px-4 py-3">Status</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-800/70">
              {agents.map((a) => (
                <tr key={a.id} className="hover:bg-slate-800/30">
                  <td className="px-4 py-3 font-medium text-white">{a.name}</td>
                  <td className="px-4 py-3 font-mono text-slate-300">{a.phone_number}</td>
                  <td className="px-4 py-3 capitalize text-slate-300">
                    {a.direction} · <span className="uppercase text-indigo-300">{a.call_type}</span>
                  </td>
                  <td className="px-4 py-3 text-slate-300">
                    {a.voice} ({a.languages.join(', ')})
                  </td>
                  <td className="px-4 py-3 text-slate-300">
                    {a.transfer_enabled ? `${a.transfer_number}` : 'Disabled'}
                  </td>
                  <td className="px-4 py-3">
                    <StatusBadge status={a.status} />
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}

      {tab === 'transactions' && (
        <div className="rounded-xl border border-slate-800 bg-slate-900/80 overflow-hidden">
          <div className="overflow-x-auto">
            <table className="w-full text-left text-xs">
              <thead className="bg-slate-950/70 text-slate-400 uppercase border-b border-slate-800">
                <tr>
                  <th className="px-4 py-3">Call SID</th>
                  <th className="px-4 py-3">Agent</th>
                  <th className="px-4 py-3">Duration</th>
                  <th className="px-4 py-3 text-right">Cost</th>
                  <th className="px-4 py-3 text-right">Revenue</th>
                  <th className="px-4 py-3 text-right">Profit</th>
                  <th className="px-4 py-3">Status</th>
                  <th className="px-4 py-3">Occurred At</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-800/70">
                {transactions.data.map((tx) => (
                  <tr key={tx.id} className="hover:bg-slate-800/30">
                    <td className="px-4 py-2.5 font-mono text-slate-300">{tx.call_sid}</td>
                    <td className="px-4 py-2.5 text-slate-200">{tx.agent?.name}</td>
                    <td className="px-4 py-2.5 text-slate-300">{formatDuration(tx.duration_seconds)}</td>
                    <td className="px-4 py-2.5 text-right font-mono text-rose-300">{formatCents(tx.cost_cents)}</td>
                    <td className="px-4 py-2.5 text-right font-mono text-emerald-300">{formatCents(tx.revenue_cents)}</td>
                    <td className={`px-4 py-2.5 text-right font-mono ${tx.profit_cents >= 0 ? 'text-emerald-300' : 'text-rose-400'}`}>
                      {formatCents(tx.profit_cents)}
                    </td>
                    <td className="px-4 py-2.5">
                      <StatusBadge status={tx.status} />
                    </td>
                    <td className="px-4 py-2.5 text-slate-400">{new Date(tx.occurred_at).toLocaleString()}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
          <Pagination
            currentPage={transactions.current_page}
            lastPage={transactions.last_page}
            total={transactions.total}
            from={transactions.from}
            to={transactions.to}
            onPageChange={setTxPage}
          />
        </div>
      )}

      {tab === 'wallet' && (
        <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
          <div className="rounded-xl border border-slate-800 bg-slate-900/80 overflow-hidden">
            <div className="border-b border-slate-800 px-4 py-3 text-sm font-semibold text-white">
              Package Purchases
            </div>
            <div className="divide-y divide-slate-800/70">
              {purchases.length === 0 ? (
                <div className="p-6 text-xs text-slate-400">No package purchases yet.</div>
              ) : (
                purchases.map((p) => (
                  <div key={p.id} className="px-4 py-3 flex items-center justify-between text-xs">
                    <div>
                      <div className="font-medium text-white">{p.package?.name}</div>
                      <div className="text-slate-400 font-mono text-[11px]">{p.stripe_session_id}</div>
                    </div>
                    <div className="text-right">
                      <div className="text-emerald-300 font-mono">+{formatNumber(p.credits_given)} cr ({formatCents(p.amount_cents)})</div>
                      <div className="mt-1"><StatusBadge status={p.status} /></div>
                    </div>
                  </div>
                ))
              )}
            </div>
          </div>

          <div className="rounded-xl border border-slate-800 bg-slate-900/80 overflow-hidden">
            <div className="border-b border-slate-800 px-4 py-3 text-sm font-semibold text-white">
              Wallet Ledger Entries
            </div>
            <div className="divide-y divide-slate-800/70">
              {wallet_ledger.length === 0 ? (
                <div className="p-6 text-xs text-slate-400">No wallet ledger entries yet.</div>
              ) : (
                wallet_ledger.map((entry) => (
                  <div key={entry.id} className="px-4 py-3 flex items-center justify-between text-xs">
                    <div>
                      <div className="text-slate-200">{entry.description}</div>
                      <div className="text-[11px] text-slate-500">{new Date(entry.created_at).toLocaleString()}</div>
                    </div>
                    <div className="text-right font-mono">
                      <div className={entry.credits_delta >= 0 ? 'text-emerald-300' : 'text-rose-300'}>
                        {entry.credits_delta >= 0 ? '+' : ''}{formatNumber(entry.credits_delta)} cr
                      </div>
                      <div className="text-[11px] text-slate-400">Bal: {formatNumber(entry.balance_after)}</div>
                    </div>
                  </div>
                ))
              )}
            </div>
          </div>
        </div>
      )}
    </div>
  );
}

