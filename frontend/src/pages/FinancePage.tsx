import React, { useCallback, useEffect, useState } from 'react';
import { Download, Mail, Search } from 'lucide-react';
import { api, downloadAuthenticatedFile } from '../api/client';
import { useAuth } from '../context/AuthContext';
import {
  extractApiError,
  formatCents,
  formatDuration,
  formatNumber,
  Modal,
  Pagination,
  StatCard,
  StatusBadge,
} from '../components/UiPrimitives';
import type {
  CallTransaction,
  Organization,
  OrganizationFinanceRow,
  PaginatedResponse,
} from '../types';

export function FinancePage() {
  const { hasPermission } = useAuth();
  const [tab, setTab] = useState<'ledger' | 'organizations'>('ledger');
  const [orgs, setOrgs] = useState<Organization[]>([]);
  const [error, setError] = useState<string | null>(null);
  const [banner, setBanner] = useState<string | null>(null);

  // Shared filters
  const [profitFilter, setProfitFilter] = useState<'all' | 'profit' | 'loss'>('all');
  const [organizationId, setOrganizationId] = useState('');
  const [direction, setDirection] = useState('');
  const [callType, setCallType] = useState('');
  const [dateFrom, setDateFrom] = useState('');
  const [dateTo, setDateTo] = useState('');
  const [search, setSearch] = useState('');

  // Ledger state
  const [ledgerPage, setLedgerPage] = useState(1);
  const [ledgerData, setLedgerData] = useState<PaginatedResponse<CallTransaction> | null>(null);
  const [summary, setSummary] = useState({
    total_calls: 0,
    total_duration_seconds: 0,
    total_cost_cents: 0,
    total_revenue_cents: 0,
    total_profit_cents: 0,
    margin_pct: 0,
  });

  // Org totals state
  const [orgPage, setOrgPage] = useState(1);
  const [orgSortBy, setOrgSortBy] = useState('total_profit_cents');
  const [orgSortDir, setOrgSortDir] = useState<'asc' | 'desc'>('desc');
  const [orgTotals, setOrgTotals] = useState<PaginatedResponse<OrganizationFinanceRow> | null>(null);

  // Monthly email modal
  const [reportModalOpen, setReportModalOpen] = useState(false);
  const [reportEmail, setReportEmail] = useState('finance-ops@callforce-demo.local');
  const [reportMonth, setReportMonth] = useState(() => new Date().toISOString().slice(0, 7));

  useEffect(() => {
    api.get<PaginatedResponse<Organization>>('/organizations', { params: { per_page: 100 } }).then((res) => {
      setOrgs(res.data.data);
    });
  }, []);

  const fetchLedger = useCallback(async () => {
    setError(null);
    try {
      const params: Record<string, string | number> = {
        page: ledgerPage,
        per_page: 25,
        profit_filter: profitFilter,
      };
      if (organizationId) params.organization_id = organizationId;
      if (direction) params.direction = direction;
      if (callType) params.call_type = callType;
      if (dateFrom) params.date_from = dateFrom;
      if (dateTo) params.date_to = dateTo;
      if (search.trim()) params.search = search.trim();

      const res = await api.get<{ summary: typeof summary; ledger: PaginatedResponse<CallTransaction> }>(
        '/finance/ledger',
        { params },
      );
      setSummary(res.data.summary);
      setLedgerData(res.data.ledger);
    } catch (err) {
      setError(extractApiError(err, 'Failed to load finance ledger.'));
    }
  }, [ledgerPage, profitFilter, organizationId, direction, callType, dateFrom, dateTo, search]);

  const fetchOrgTotals = useCallback(async () => {
    setError(null);
    try {
      const params: Record<string, string | number> = {
        page: orgPage,
        per_page: 20,
        profit_filter: profitFilter,
        sort_by: orgSortBy,
        sort_dir: orgSortDir,
      };
      if (dateFrom) params.date_from = dateFrom;
      if (dateTo) params.date_to = dateTo;
      if (search.trim()) params.search = search.trim();

      const res = await api.get<PaginatedResponse<OrganizationFinanceRow>>('/finance/organizations', { params });
      setOrgTotals(res.data);
    } catch (err) {
      setError(extractApiError(err, 'Failed to load organization totals.'));
    }
  }, [orgPage, profitFilter, orgSortBy, orgSortDir, dateFrom, dateTo, search]);

  useEffect(() => {
    if (tab === 'ledger') fetchLedger();
    else fetchOrgTotals();
  }, [tab, fetchLedger, fetchOrgTotals]);

  const handleExport = async () => {
    const params = new URLSearchParams({ profit_filter: profitFilter });
    if (organizationId) params.set('organization_id', organizationId);
    if (direction) params.set('direction', direction);
    if (callType) params.set('call_type', callType);
    if (dateFrom) params.set('date_from', dateFrom);
    if (dateTo) params.set('date_to', dateTo);
    if (search.trim()) params.set('search', search.trim());
    await downloadAuthenticatedFile(`/finance/ledger/export?${params.toString()}`, 'finance_ledger.csv');
  };

  const handleQueueMonthlyEmail = async (e: React.FormEvent) => {
    e.preventDefault();
    try {
      const res = await api.post('/finance/monthly-report', {
        email: reportEmail,
        year_month: reportMonth,
      });
      setBanner(res.data.message);
      setReportModalOpen(false);
    } catch (err) {
      setError(extractApiError(err));
    }
  };

  return (
    <div className="space-y-6">
      <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div>
          <h1 className="text-2xl font-bold text-white">Finance &amp; Unit Economics</h1>
          <p className="text-sm text-slate-400">
            Per-call cost vs billed revenue ledger and organization-level gross margin breakdown.
          </p>
        </div>
        <div className="flex flex-wrap items-center gap-2">
          {hasPermission('finance.send_report') && (
            <button
              type="button"
              onClick={() => setReportModalOpen(true)}
              className="inline-flex items-center gap-2 rounded-lg border border-indigo-500/40 bg-indigo-500/10 hover:bg-indigo-500/20 px-3.5 py-2 text-xs font-medium text-indigo-200"
            >
              <Mail className="h-3.5 w-3.5" /> Queue Monthly Report Email
            </button>
          )}
          {hasPermission('finance.export') && (
            <button
              type="button"
              onClick={handleExport}
              className="inline-flex items-center gap-2 rounded-lg border border-slate-700 bg-slate-800 hover:bg-slate-700 px-3.5 py-2 text-xs font-medium text-slate-200"
            >
              <Download className="h-3.5 w-3.5" /> Export Ledger CSV
            </button>
          )}
        </div>
      </div>

      {banner && (
        <div className="rounded-lg border border-emerald-500/40 bg-emerald-500/10 px-4 py-2.5 text-xs text-emerald-200">
          {banner}
        </div>
      )}
      {error && (
        <div className="rounded-lg border border-rose-500/40 bg-rose-500/10 px-4 py-2.5 text-xs text-rose-300">
          {error}
        </div>
      )}

      {/* Summary Cards */}
      <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <StatCard title="Filtered Calls" value={formatNumber(summary.total_calls)} subtitle={formatDuration(summary.total_duration_seconds) + ' total'} accent="sky" />
        <StatCard title="Total Cost" value={formatCents(summary.total_cost_cents)} accent="rose" />
        <StatCard title="Total Revenue" value={formatCents(summary.total_revenue_cents)} accent="emerald" />
        <StatCard
          title="Net Profit / Margin"
          value={formatCents(summary.total_profit_cents)}
          subtitle={`Gross margin: ${summary.margin_pct}%`}
          accent={summary.total_profit_cents >= 0 ? 'emerald' : 'rose'}
        />
      </div>

      {/* Tabs */}
      <div className="flex gap-2 border-b border-slate-800">
        <button
          type="button"
          onClick={() => setTab('ledger')}
          className={`px-4 py-2.5 text-xs font-semibold border-b-2 ${
            tab === 'ledger' ? 'border-indigo-500 text-indigo-300' : 'border-transparent text-slate-400'
          }`}
        >
          Per-Call Ledger
        </button>
        <button
          type="button"
          onClick={() => setTab('organizations')}
          className={`px-4 py-2.5 text-xs font-semibold border-b-2 ${
            tab === 'organizations' ? 'border-indigo-500 text-indigo-300' : 'border-transparent text-slate-400'
          }`}
        >
          Organization Totals &amp; Margin %
        </button>
      </div>

      {/* Filters */}
      <div className="rounded-xl border border-slate-800 bg-slate-900/80 p-4 grid grid-cols-1 md:grid-cols-3 lg:grid-cols-6 gap-3">
        <div className="relative lg:col-span-2">
          <Search className="h-4 w-4 text-slate-500 absolute left-3 top-2.5" />
          <input
            type="text"
            placeholder={tab === 'ledger' ? 'Search Call SID, org, agent, phone...' : 'Search organization...'}
            value={search}
            onChange={(e) => {
              setSearch(e.target.value);
              setLedgerPage(1);
              setOrgPage(1);
            }}
            className="w-full rounded-lg border border-slate-700 bg-slate-950 pl-9 pr-3 py-2 text-xs text-white"
          />
        </div>
        <select
          value={profitFilter}
          onChange={(e) => {
            setProfitFilter(e.target.value as 'all' | 'profit' | 'loss');
            setLedgerPage(1);
            setOrgPage(1);
          }}
          className="rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-xs text-white"
        >
          <option value="all">Profit &amp; Loss (All)</option>
          <option value="profit">Profit-Only (&gt; $0)</option>
          <option value="loss">Loss-Only (&lt; $0)</option>
        </select>
        {tab === 'ledger' ? (
          <select
            value={organizationId}
            onChange={(e) => {
              setOrganizationId(e.target.value);
              setLedgerPage(1);
            }}
            className="rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-xs text-white"
          >
            <option value="">All Organizations</option>
            {orgs.map((o) => (
              <option key={o.id} value={o.id}>
                {o.name}
              </option>
            ))}
          </select>
        ) : (
          <select
            value={`${orgSortBy}:${orgSortDir}`}
            onChange={(e) => {
              const [by, dir] = e.target.value.split(':');
              setOrgSortBy(by);
              setOrgSortDir(dir as 'asc' | 'desc');
            }}
            className="rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-xs text-white"
          >
            <option value="total_profit_cents:desc">Highest Profit</option>
            <option value="total_profit_cents:asc">Biggest Loss First</option>
            <option value="total_revenue_cents:desc">Highest Revenue</option>
            <option value="margin_pct:desc">Highest Margin %</option>
          </select>
        )}
        <input
          type="date"
          value={dateFrom}
          onChange={(e) => {
            setDateFrom(e.target.value);
            setLedgerPage(1);
            setOrgPage(1);
          }}
          className="rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-xs text-white"
        />
        <input
          type="date"
          value={dateTo}
          onChange={(e) => {
            setDateTo(e.target.value);
            setLedgerPage(1);
            setOrgPage(1);
          }}
          className="rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-xs text-white"
        />
      </div>

      {tab === 'ledger' && (
        <div className="space-y-3">
          <div className="flex gap-2">
            <select
              value={direction}
              onChange={(e) => {
                setDirection(e.target.value);
                setLedgerPage(1);
              }}
              className="rounded-lg border border-slate-700 bg-slate-900 px-3 py-1.5 text-xs text-white"
            >
              <option value="">All Directions</option>
              <option value="inbound">Inbound</option>
              <option value="outbound">Outbound</option>
            </select>
            <select
              value={callType}
              onChange={(e) => {
                setCallType(e.target.value);
                setLedgerPage(1);
              }}
              className="rounded-lg border border-slate-700 bg-slate-900 px-3 py-1.5 text-xs text-white"
            >
              <option value="">SIP &amp; Web</option>
              <option value="sip">SIP</option>
              <option value="web">Web</option>
            </select>
          </div>

          <div className="rounded-xl border border-slate-800 bg-slate-900/80 overflow-hidden">
            <div className="overflow-x-auto">
              <table className="w-full text-left text-xs">
                <thead className="bg-slate-950/70 text-slate-400 uppercase border-b border-slate-800">
                  <tr>
                    <th className="px-4 py-3">Organization</th>
                    <th className="px-4 py-3">Agent</th>
                    <th className="px-4 py-3">Direction / Type</th>
                    <th className="px-4 py-3">Duration</th>
                    <th className="px-4 py-3 text-right">Cost</th>
                    <th className="px-4 py-3 text-right">Revenue</th>
                    <th className="px-4 py-3 text-right">Profit/Loss</th>
                    <th className="px-4 py-3">Date</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-slate-800/70">
                  {ledgerData?.data.map((tx) => (
                    <tr key={tx.id} className="hover:bg-slate-800/30">
                      <td className="px-4 py-2.5 font-medium text-white">{tx.organization?.name}</td>
                      <td className="px-4 py-2.5 text-slate-300">{tx.agent?.name}</td>
                      <td className="px-4 py-2.5 capitalize text-slate-300">
                        {tx.direction} · <span className="uppercase text-indigo-300">{tx.call_type}</span>
                      </td>
                      <td className="px-4 py-2.5 text-slate-300">{formatDuration(tx.duration_seconds)}</td>
                      <td className="px-4 py-2.5 text-right font-mono text-rose-300">{formatCents(tx.cost_cents)}</td>
                      <td className="px-4 py-2.5 text-right font-mono text-emerald-300">{formatCents(tx.revenue_cents)}</td>
                      <td className={`px-4 py-2.5 text-right font-mono font-semibold ${tx.profit_cents >= 0 ? 'text-emerald-300' : 'text-rose-400'}`}>
                        {formatCents(tx.profit_cents)}
                      </td>
                      <td className="px-4 py-2.5 text-slate-400">{new Date(tx.occurred_at).toLocaleString()}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
            {ledgerData && (
              <Pagination
                currentPage={ledgerData.current_page}
                lastPage={ledgerData.last_page}
                total={ledgerData.total}
                from={ledgerData.from}
                to={ledgerData.to}
                onPageChange={setLedgerPage}
              />
            )}
          </div>
        </div>
      )}

      {tab === 'organizations' && (
        <div className="rounded-xl border border-slate-800 bg-slate-900/80 overflow-hidden">
          <div className="overflow-x-auto">
            <table className="w-full text-left text-xs">
              <thead className="bg-slate-950/70 text-slate-400 uppercase border-b border-slate-800">
                <tr>
                  <th className="px-4 py-3">Organization</th>
                  <th className="px-4 py-3">Status</th>
                  <th className="px-4 py-3 text-right">Calls</th>
                  <th className="px-4 py-3 text-right">Total Cost</th>
                  <th className="px-4 py-3 text-right">Total Revenue</th>
                  <th className="px-4 py-3 text-right">Net Profit</th>
                  <th className="px-4 py-3 text-right">Margin %</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-800/70">
                {orgTotals?.data.map((row) => (
                  <tr key={row.id} className="hover:bg-slate-800/30">
                    <td className="px-4 py-3 font-semibold text-white">{row.name}</td>
                    <td className="px-4 py-3"><StatusBadge status={row.status} /></td>
                    <td className="px-4 py-3 text-right font-mono text-slate-200">{formatNumber(row.total_calls)}</td>
                    <td className="px-4 py-3 text-right font-mono text-rose-300">{formatCents(row.total_cost_cents)}</td>
                    <td className="px-4 py-3 text-right font-mono text-emerald-300">{formatCents(row.total_revenue_cents)}</td>
                    <td className={`px-4 py-3 text-right font-mono font-semibold ${row.total_profit_cents >= 0 ? 'text-emerald-300' : 'text-rose-400'}`}>
                      {formatCents(row.total_profit_cents)}
                    </td>
                    <td className={`px-4 py-3 text-right font-mono font-semibold ${row.margin_pct >= 0 ? 'text-indigo-300' : 'text-rose-400'}`}>
                      {row.margin_pct}%
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
          {orgTotals && (
            <Pagination
              currentPage={orgTotals.current_page}
              lastPage={orgTotals.last_page}
              total={orgTotals.total}
              from={orgTotals.from}
              to={orgTotals.to}
              onPageChange={setOrgPage}
            />
          )}
        </div>
      )}

      {/* Monthly Finance Email Modal */}
      <Modal open={reportModalOpen} title="Queue Monthly Finance P&L Email" onClose={() => setReportModalOpen(false)}>
        <form onSubmit={handleQueueMonthlyEmail} className="space-y-4 text-xs">
          <div>
            <label className="block text-slate-300 mb-1">Recipient Email</label>
            <input
              type="email"
              required
              value={reportEmail}
              onChange={(e) => setReportEmail(e.target.value)}
              className="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-white"
            />
          </div>
          <div>
            <label className="block text-slate-300 mb-1">Month (YYYY-MM)</label>
            <input
              type="month"
              required
              value={reportMonth}
              onChange={(e) => setReportMonth(e.target.value)}
              className="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-white"
            />
          </div>
          <div className="flex justify-end gap-2">
            <button type="button" onClick={() => setReportModalOpen(false)} className="rounded-lg border border-slate-700 px-4 py-2 text-slate-300">
              Cancel
            </button>
            <button type="submit" className="rounded-lg bg-indigo-600 hover:bg-indigo-500 px-4 py-2 font-semibold text-white">
              Queue Report Job
            </button>
          </div>
        </form>
      </Modal>
    </div>
  );
}

