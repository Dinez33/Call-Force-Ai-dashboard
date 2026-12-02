import { useCallback, useEffect, useState } from 'react';
import { Link, useParams } from 'react-router-dom';
import { ArrowLeft, Download, Pause, Play, RefreshCw, Square } from 'lucide-react';
import { api, downloadAuthenticatedFile } from '../api/client';
import { useAuth } from '../context/AuthContext';
import {
  extractApiError,
  formatDuration,
  formatNumber,
  Pagination,
  StatusBadge,
} from '../components/UiPrimitives';
import type { Campaign, CampaignContact, PaginatedResponse } from '../types';

interface CampaignDetailResponse {
  campaign: Campaign;
  progress: Record<string, number>;
  concurrency: { org_limit: number; org_active_calls: number };
  contacts: PaginatedResponse<CampaignContact>;
}

const CONTACT_STATUSES = [
  'pending',
  'dialing',
  'in_progress',
  'ended',
  'declined',
  'unanswered',
  'failed',
  'cancelled',
];

export function CampaignDetailPage() {
  const { id } = useParams<{ id: string }>();
  const { hasPermission } = useAuth();
  const [detail, setDetail] = useState<CampaignDetailResponse | null>(null);
  const [page, setPage] = useState(1);
  const [statusFilter, setStatusFilter] = useState('');
  const [search, setSearch] = useState('');
  const [error, setError] = useState<string | null>(null);

  const loadDetail = useCallback(async () => {
    try {
      const params: Record<string, string | number> = { page, per_page: 25 };
      if (statusFilter) params.status = statusFilter;
      if (search.trim()) params.search = search.trim();
      const res = await api.get<CampaignDetailResponse>(`/campaigns/${id}`, { params });
      setDetail(res.data);
    } catch (err) {
      setError(extractApiError(err, 'Failed to load campaign detail.'));
    }
  }, [id, page, statusFilter, search]);

  useEffect(() => {
    loadDetail();
  }, [loadDetail]);

  useEffect(() => {
    const st = detail?.campaign.status;
    if (st !== 'running' && st !== 'queued') return;
    const timer = setInterval(() => {
      loadDetail();
    }, 2500);
    return () => clearInterval(timer);
  }, [detail?.campaign.status, loadDetail]);

  const handleControl = async (action: 'pause' | 'resume' | 'stop') => {
    setError(null);
    try {
      await api.post(`/campaigns/${id}/${action}`);
      await loadDetail();
    } catch (err) {
      setError(extractApiError(err));
    }
  };

  if (!detail) {
    return <div className="text-sm text-slate-400 py-12 text-center">Loading campaign telemetry...</div>;
  }

  const { campaign, progress, concurrency, contacts } = detail;
  const customCols = campaign.custom_columns ?? [];

  return (
    <div className="space-y-6">
      <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div>
          <Link to="/campaigns" className="inline-flex items-center gap-1.5 text-xs text-indigo-400 hover:text-indigo-300 mb-2">
            <ArrowLeft className="h-3.5 w-3.5" /> Back to Campaigns
          </Link>
          <div className="flex items-center gap-3">
            <h1 className="text-2xl font-bold text-white">{campaign.name}</h1>
            <StatusBadge status={campaign.status} />
          </div>
          <p className="text-xs text-slate-400 mt-1">
            {campaign.organization?.name} · Agent: {campaign.agent?.name} · Outbound: <span className="font-mono">{campaign.outbound_number}</span> · Org Concurrency: {concurrency.org_active_calls}/{concurrency.org_limit}
          </p>
        </div>

        <div className="flex flex-wrap items-center gap-2">
          <button
            type="button"
            onClick={loadDetail}
            className="inline-flex items-center gap-1.5 rounded-lg border border-slate-700 bg-slate-800 px-3 py-2 text-xs text-slate-200 hover:bg-slate-700"
          >
            <RefreshCw className="h-3.5 w-3.5" /> Refresh
          </button>
          {hasPermission('campaigns.control') && (campaign.status === 'running' || campaign.status === 'queued') && (
            <button
              type="button"
              onClick={() => handleControl('pause')}
              className="inline-flex items-center gap-1.5 rounded-lg bg-amber-600/90 hover:bg-amber-500 px-3 py-2 text-xs font-semibold text-white"
            >
              <Pause className="h-3.5 w-3.5" /> Pause
            </button>
          )}
          {hasPermission('campaigns.control') && campaign.status === 'paused' && (
            <button
              type="button"
              onClick={() => handleControl('resume')}
              className="inline-flex items-center gap-1.5 rounded-lg bg-emerald-600/90 hover:bg-emerald-500 px-3 py-2 text-xs font-semibold text-white"
            >
              <Play className="h-3.5 w-3.5" /> Resume
            </button>
          )}
          {hasPermission('campaigns.control') && ['running', 'queued', 'paused'].includes(campaign.status) && (
            <button
              type="button"
              onClick={() => handleControl('stop')}
              className="inline-flex items-center gap-1.5 rounded-lg bg-rose-600/90 hover:bg-rose-500 px-3 py-2 text-xs font-semibold text-white"
            >
              <Square className="h-3.5 w-3.5" /> Stop
            </button>
          )}
          {hasPermission('campaigns.export') && (
            <>
              <button
                type="button"
                onClick={() => downloadAuthenticatedFile(`/campaigns/${campaign.id}/export?format=csv`, `campaign_${campaign.id}.csv`)}
                className="inline-flex items-center gap-1.5 rounded-lg border border-slate-700 bg-slate-800 px-3 py-2 text-xs text-slate-200 hover:bg-slate-700"
              >
                <Download className="h-3.5 w-3.5" /> CSV
              </button>
              <button
                type="button"
                onClick={() => downloadAuthenticatedFile(`/campaigns/${campaign.id}/export?format=xlsx`, `campaign_${campaign.id}.xlsx`)}
                className="inline-flex items-center gap-1.5 rounded-lg border border-emerald-500/40 bg-emerald-500/10 px-3 py-2 text-xs text-emerald-300 hover:bg-emerald-500/20"
              >
                <Download className="h-3.5 w-3.5" /> Excel (.xlsx)
              </button>
            </>
          )}
        </div>
      </div>

      {error && (
        <div className="rounded-lg border border-rose-500/40 bg-rose-500/10 px-4 py-2.5 text-xs text-rose-300">
          {error}
        </div>
      )}

      {/* 8-status Live Progress Counters */}
      <div className="grid grid-cols-2 sm:grid-cols-4 lg:grid-cols-8 gap-3">
        {CONTACT_STATUSES.map((st) => (
          <button
            key={st}
            type="button"
            onClick={() => {
              setStatusFilter((prev) => (prev === st ? '' : st));
              setPage(1);
            }}
            className={`rounded-xl border p-3 text-left transition-colors ${
              statusFilter === st
                ? 'border-indigo-500 bg-indigo-950/40'
                : 'border-slate-800 bg-slate-900/80 hover:border-slate-700'
            }`}
          >
            <div className="text-[10px] uppercase tracking-wider text-slate-400">{st.replace('_', ' ')}</div>
            <div className="mt-1 text-xl font-bold text-white tabular-nums">{formatNumber(progress[st] ?? 0)}</div>
          </button>
        ))}
      </div>

      {/* Contacts Filter */}
      <div className="flex flex-wrap items-center gap-3">
        <input
          type="text"
          placeholder="Search phone or contact name..."
          value={search}
          onChange={(e) => {
            setSearch(e.target.value);
            setPage(1);
          }}
          className="w-64 rounded-lg border border-slate-700 bg-slate-900 px-3 py-2 text-xs text-white"
        />
        <select
          value={statusFilter}
          onChange={(e) => {
            setStatusFilter(e.target.value);
            setPage(1);
          }}
          className="rounded-lg border border-slate-700 bg-slate-900 px-3 py-2 text-xs text-white"
        >
          <option value="">All Contact Statuses</option>
          {CONTACT_STATUSES.map((s) => (
            <option key={s} value={s}>
              {s.replace('_', ' ')}
            </option>
          ))}
        </select>
        <span className="text-xs text-slate-400 ml-auto">
          Total Talk Time: <strong className="text-slate-200">{formatDuration(progress.total_duration_seconds)}</strong>
        </span>
      </div>

      {/* Contacts Table */}
      <div className="rounded-xl border border-slate-800 bg-slate-900/80 overflow-hidden">
        <div className="overflow-x-auto">
          <table className="w-full text-left text-xs">
            <thead className="bg-slate-950/70 text-slate-400 uppercase border-b border-slate-800">
              <tr>
                <th className="px-4 py-3">Phone (E.164)</th>
                <th className="px-4 py-3">Name</th>
                <th className="px-4 py-3">Context</th>
                {customCols.map((col) => (
                  <th key={col} className="px-4 py-3">
                    {col}
                  </th>
                ))}
                <th className="px-4 py-3">Status</th>
                <th className="px-4 py-3 text-right">Attempts</th>
                <th className="px-4 py-3 text-right">Duration</th>
                <th className="px-4 py-3">Outcome</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-800/70">
              {contacts.data.map((ct) => (
                <tr key={ct.id} className="hover:bg-slate-800/30">
                  <td className="px-4 py-2.5 font-mono text-white">{ct.phone_number}</td>
                  <td className="px-4 py-2.5 text-slate-200">{ct.name ?? '—'}</td>
                  <td className="px-4 py-2.5 text-slate-400 max-w-xs truncate">{ct.context ?? '—'}</td>
                  {customCols.map((col) => (
                    <td key={col} className="px-4 py-2.5 text-slate-300">
                      {ct.custom_fields?.[col] ?? '—'}
                    </td>
                  ))}
                  <td className="px-4 py-2.5">
                    <StatusBadge status={ct.status} />
                  </td>
                  <td className="px-4 py-2.5 text-right font-mono text-slate-300">{ct.attempts}</td>
                  <td className="px-4 py-2.5 text-right font-mono text-slate-300">{formatDuration(ct.duration_seconds)}</td>
                  <td className="px-4 py-2.5 text-slate-400">{ct.outcome_reason ?? '—'}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
        <Pagination
          currentPage={contacts.current_page}
          lastPage={contacts.last_page}
          total={contacts.total}
          from={contacts.from}
          to={contacts.to}
          onPageChange={setPage}
        />
      </div>
    </div>
  );
}

