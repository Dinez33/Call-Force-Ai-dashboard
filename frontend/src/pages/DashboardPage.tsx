import { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import {
  Bar,
  BarChart,
  CartesianGrid,
  Legend,
  ResponsiveContainer,
  Tooltip,
  XAxis,
  YAxis,
} from 'recharts';
import { Bot, Building2, DollarSign, PhoneCall, TrendingUp, Wallet } from 'lucide-react';
import { api } from '../api/client';
import { formatCents, formatNumber, StatCard, StatusBadge } from '../components/UiPrimitives';
import type { DashboardData } from '../types';

export function DashboardPage() {
  const [data, setData] = useState<DashboardData | null>(null);
  const [loading, setLoading] = useState(true);

  useEffect(() => {
    api
      .get<DashboardData>('/dashboard')
      .then((res) => setData(res.data))
      .finally(() => setLoading(false));
  }, []);

  if (loading) {
    return <div className="text-sm text-slate-400 py-12 text-center">Loading platform telemetry...</div>;
  }

  if (!data) {
    return <div className="text-sm text-rose-400 py-12 text-center">Unable to load dashboard metrics.</div>;
  }

  const callDelta =
    data.calls_prev_month > 0
      ? Math.round(((data.calls_this_month - data.calls_prev_month) / data.calls_prev_month) * 100)
      : 0;

  return (
    <div className="space-y-6">
      <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
        <div>
          <h1 className="text-2xl font-bold text-white">Platform Command Center</h1>
          <p className="text-sm text-slate-400">
            Real-time organizations, AI voice agent fleet, call volume, and unit economics.
          </p>
        </div>
        <div className="text-xs text-slate-400">
          Active Campaigns Running: <strong className="text-sky-300">{data.active_campaigns}</strong>
        </div>
      </div>

      {/* KPI Row */}
      <div className="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-3 gap-4">
        <StatCard
          title="Organizations"
          value={`${formatNumber(data.organizations.active)} Active`}
          subtitle={`${formatNumber(data.organizations.inactive)} inactive · ${formatNumber(data.organizations.total)} total`}
          accent="indigo"
          icon={<Building2 className="h-5 w-5" />}
        />
        <StatCard
          title="AI Voice Agents"
          value={`${formatNumber(data.agents.active)} Active`}
          subtitle={`${formatNumber(data.agents.inactive)} inactive · ${formatNumber(data.agents.total)} total`}
          accent="sky"
          icon={<Bot className="h-5 w-5" />}
        />
        <StatCard
          title="Calls This Month"
          value={formatNumber(data.calls_this_month)}
          subtitle={`${callDelta >= 0 ? '+' : ''}${callDelta}% vs last month (${formatNumber(data.calls_prev_month)})`}
          accent="amber"
          icon={<PhoneCall className="h-5 w-5" />}
        />
        <StatCard
          title="Revenue (This Month)"
          value={formatCents(data.this_month.revenue_cents)}
          subtitle={`All-time: ${formatCents(data.all_time.revenue_cents)}`}
          accent="emerald"
          icon={<DollarSign className="h-5 w-5" />}
        />
        <StatCard
          title="Platform Cost (This Month)"
          value={formatCents(data.this_month.cost_cents)}
          subtitle={`All-time: ${formatCents(data.all_time.cost_cents)}`}
          accent="rose"
          icon={<Wallet className="h-5 w-5" />}
        />
        <StatCard
          title="Net Profit (This Month)"
          value={formatCents(data.this_month.profit_cents)}
          subtitle={`Margin: ${data.this_month.margin_pct}% · All-time: ${formatCents(data.all_time.profit_cents)}`}
          accent="emerald"
          icon={<TrendingUp className="h-5 w-5" />}
        />
      </div>

      {/* Monthly Revenue vs Cost Chart */}
      <div className="rounded-xl border border-slate-800 bg-slate-900/80 p-5">
        <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 mb-4">
          <div>
            <h2 className="text-base font-semibold text-white">Monthly Revenue vs Cost (Last 12 Months)</h2>
            <p className="text-xs text-slate-400">Aggregated directly from per-call ledger transactions (USD)</p>
          </div>
          <div className="text-xs text-slate-400">
            All-time Calls: <strong className="text-slate-200">{formatNumber(data.all_time.total_calls)}</strong>
          </div>
        </div>
        <div className="h-80 w-full">
          <ResponsiveContainer width="100%" height="100%">
            <BarChart data={data.monthly_series} margin={{ top: 10, right: 16, left: 0, bottom: 0 }}>
              <CartesianGrid strokeDasharray="3 3" stroke="#1e293b" />
              <XAxis dataKey="label" stroke="#94a3b8" fontSize={11} />
              <YAxis stroke="#94a3b8" fontSize={11} tickFormatter={(v) => `$${v}`} />
              <Tooltip
                contentStyle={{
                  backgroundColor: '#0f172a',
                  borderColor: '#334155',
                  borderRadius: '0.75rem',
                  fontSize: '12px',
                  color: '#f8fafc',
                }}
                formatter={(value, name) => [`$${Number(value ?? 0).toFixed(2)}`, String(name)]}
              />
              <Legend wrapperStyle={{ fontSize: '12px' }} />
              <Bar dataKey="revenue_usd" name="Revenue ($)" fill="#34d399" radius={[4, 4, 0, 0]} />
              <Bar dataKey="cost_usd" name="Cost ($)" fill="#fb7185" radius={[4, 4, 0, 0]} />
              <Bar dataKey="profit_usd" name="Net Profit ($)" fill="#818cf8" radius={[4, 4, 0, 0]} />
            </BarChart>
          </ResponsiveContainer>
        </div>
      </div>

      {/* Bottom Operational Panels */}
      <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <div className="rounded-xl border border-slate-800 bg-slate-900/80 overflow-hidden">
          <div className="border-b border-slate-800 px-5 py-3.5 flex items-center justify-between">
            <h3 className="text-sm font-semibold text-white">Lowest Wallet Balances (Active Orgs)</h3>
            <Link to="/organizations" className="text-xs text-indigo-400 hover:text-indigo-300">
              View all &rarr;
            </Link>
          </div>
          <div className="divide-y divide-slate-800/70">
            {data.low_balance_organizations.map((org) => (
              <Link
                key={org.id}
                to={`/organizations/${org.id}`}
                className="flex items-center justify-between px-5 py-3 hover:bg-slate-800/40 transition-colors"
              >
                <span className="text-sm text-slate-200 font-medium">{org.name}</span>
                <span className="text-xs font-mono text-amber-300">
                  {formatNumber(org.wallet_balance_credits)} credits ({formatCents(org.wallet_balance_credits)})
                </span>
              </Link>
            ))}
          </div>
        </div>

        <div className="rounded-xl border border-slate-800 bg-slate-900/80 overflow-hidden">
          <div className="border-b border-slate-800 px-5 py-3.5 flex items-center justify-between">
            <h3 className="text-sm font-semibold text-white">Recent Package Purchases</h3>
            <Link to="/packages" className="text-xs text-indigo-400 hover:text-indigo-300">
              Billing &rarr;
            </Link>
          </div>
          <div className="divide-y divide-slate-800/70">
            {data.recent_purchases.map((p) => (
              <div key={p.id} className="flex items-center justify-between px-5 py-3 text-sm">
                <div>
                  <div className="text-slate-200 font-medium">{p.organization?.name}</div>
                  <div className="text-xs text-slate-400">
                    {p.package?.name} · +{formatNumber(p.credits_given)} credits
                  </div>
                </div>
                <div className="text-right">
                  <div className="text-xs font-mono text-slate-200">{formatCents(p.amount_cents)}</div>
                  <div className="mt-0.5">
                    <StatusBadge status={p.status} />
                  </div>
                </div>
              </div>
            ))}
          </div>
        </div>
      </div>
    </div>
  );
}

