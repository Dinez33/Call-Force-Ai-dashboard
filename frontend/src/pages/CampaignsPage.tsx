import React, { useCallback, useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import {
  AlertTriangle,
  Download,
  Eye,
  FileSpreadsheet,
  Pause,
  Play,
  Plus,
  Search,
  Square,
  Upload,
} from 'lucide-react';
import { api, downloadAuthenticatedFile } from '../api/client';
import { useAuth } from '../context/AuthContext';
import {
  extractApiError,
  formatNumber,
  Modal,
  Pagination,
  StatusBadge,
} from '../components/UiPrimitives';
import type { Agent, Campaign, Organization, PaginatedResponse } from '../types';

interface ValidationPreview {
  total_rows: number;
  valid_count: number;
  duplicates_removed: number;
  invalid_count: number;
  invalid_rows: Array<{ row: number; phone: string; reason: string }>;
  blocked_count: number;
  blocked_numbers: Array<{ phone_number: string; campaign_id: number; campaign_name: string }>;
  custom_columns: string[];
  exceeded_limit: boolean;
  max_limit: number;
}

export function CampaignsPage() {
  const { hasPermission } = useAuth();
  const [data, setData] = useState<PaginatedResponse<Campaign> | null>(null);
  const [orgs, setOrgs] = useState<Organization[]>([]);
  const [agents, setAgents] = useState<Agent[]>([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);
  const [banner, setBanner] = useState<string | null>(null);

  // Filters
  const [page, setPage] = useState(1);
  const [organizationId, setOrganizationId] = useState('');
  const [agentId, setAgentId] = useState('');
  const [status, setStatus] = useState('');
  const [dateFrom, setDateFrom] = useState('');
  const [dateTo, setDateTo] = useState('');
  const [search, setSearch] = useState('');

  // Create Modal
  const [createOpen, setCreateOpen] = useState(false);
  const [formOrgId, setFormOrgId] = useState('');
  const [formAgentId, setFormAgentId] = useState('');
  const [formName, setFormName] = useState('');
  const [formOutbound, setFormOutbound] = useState('+18005550101');
  const [file, setFile] = useState<File | null>(null);
  const [preview, setPreview] = useState<ValidationPreview | null>(null);
  const [validating, setValidating] = useState(false);
  const [creating, setCreating] = useState(false);

  useEffect(() => {
    api.get<PaginatedResponse<Organization>>('/organizations', { params: { per_page: 100, status: 'active' } }).then((res) => {
      setOrgs(res.data.data);
      if (res.data.data[0]) setFormOrgId(String(res.data.data[0].id));
    });
    api.get<PaginatedResponse<Agent>>('/agents', { params: { per_page: 100, status: 'active' } }).then((res) => {
      setAgents(res.data.data);
    });
  }, []);

  const fetchCampaigns = useCallback(async () => {
    setLoading(true);
    setError(null);
    try {
      const params: Record<string, string | number> = { page, per_page: 15 };
      if (organizationId) params.organization_id = organizationId;
      if (agentId) params.agent_id = agentId;
      if (status) params.status = status;
      if (dateFrom) params.date_from = dateFrom;
      if (dateTo) params.date_to = dateTo;
      if (search.trim()) params.search = search.trim();
      const res = await api.get<PaginatedResponse<Campaign>>('/campaigns', { params });
      setData(res.data);
    } catch (err) {
      setError(extractApiError(err, 'Failed to load campaigns.'));
    } finally {
      setLoading(false);
    }
  }, [page, organizationId, agentId, status, dateFrom, dateTo, search]);

  useEffect(() => {
    fetchCampaigns();
  }, [fetchCampaigns]);

  // Poll every 3s if any campaign on current page is active
  useEffect(() => {
    const hasRunning = data?.data.some((c) => c.status === 'running' || c.status === 'queued');
    if (!hasRunning) return;
    const timer = setInterval(() => {
      fetchCampaigns();
    }, 3000);
    return () => clearInterval(timer);
  }, [data, fetchCampaigns]);

  const orgAgents = agents.filter((a) => String(a.organization_id) === formOrgId);

  useEffect(() => {
    if (orgAgents.length > 0 && !orgAgents.some((a) => String(a.id) === formAgentId)) {
      setFormAgentId(String(orgAgents[0].id));
      setFormOutbound(orgAgents[0].phone_number);
    }
  }, [formOrgId, orgAgents, formAgentId]);

  const handleFileChange = async (selected: File | null) => {
    setFile(selected);
    setPreview(null);
    if (!selected || !formOrgId) return;
    setValidating(true);
    setError(null);
    try {
      const fd = new FormData();
      fd.append('organization_id', formOrgId);
      fd.append('file', selected);
      const res = await api.post<ValidationPreview>('/campaigns/validate-contacts', fd);
      setPreview(res.data);
    } catch (err) {
      setError(extractApiError(err, 'Failed to parse contact file.'));
    } finally {
      setValidating(false);
    }
  };

  const handleCreateCampaign = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!file) {
      setError('Please select a CSV or Excel file.');
      return;
    }
    setCreating(true);
    setError(null);
    try {
      const fd = new FormData();
      fd.append('organization_id', formOrgId);
      fd.append('agent_id', formAgentId);
      fd.append('name', formName);
      fd.append('outbound_number', formOutbound);
      fd.append('file', file);
      const res = await api.post('/campaigns', fd);
      const summary = res.data.import_summary;
      setBanner(
        `Campaign "${res.data.campaign.name}" launched with ${summary.inserted_count} contacts (${summary.duplicates_removed} duplicates removed, ${summary.blocked_count} blocked by active campaigns).`,
      );
      setCreateOpen(false);
      setFile(null);
      setPreview(null);
      setFormName('');
      await fetchCampaigns();
    } catch (err) {
      setError(extractApiError(err, 'Failed to launch campaign.'));
    } finally {
      setCreating(false);
    }
  };

  const handleControl = async (id: number, action: 'pause' | 'resume' | 'stop') => {
    setError(null);
    try {
      await api.post(`/campaigns/${id}/${action}`);
      await fetchCampaigns();
    } catch (err) {
      setError(extractApiError(err));
    }
  };

  const downloadSampleCsv = () => {
    const sample = [
      'phone,name,context,company,tier',
      '+14155550141,Maya Lin,Renewal check-in,Northwind Demo,Enterprise',
      '+14155550142,Liam Carter,Appointment confirmation,Apex Clinic,Growth',
      '+14155550142,Liam Duplicate,Should be deduplicated,Apex Clinic,Growth',
      '4155550143,Invalid No Plus,Should be rejected,Bad Format,Starter',
      '+14155550144,Sophia Reyes,VIP onboarding call,Solstice Labs,Enterprise',
    ].join('\n');
    const blob = new Blob([sample], { type: 'text/csv;charset=utf-8;' });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = 'sample_campaign_contacts.csv';
    a.click();
    URL.revokeObjectURL(url);
  };

  return (
    <div className="space-y-5">
      <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div>
          <h1 className="text-2xl font-bold text-white">Outbound Campaigns</h1>
          <p className="text-sm text-slate-400">
            Queued AI dialing with per-org concurrency limits, active-number conflict blocking, and live telemetry.
          </p>
        </div>
        {hasPermission('campaigns.create') && (
          <button
            type="button"
            onClick={() => setCreateOpen(true)}
            className="inline-flex items-center gap-2 rounded-lg bg-indigo-600 hover:bg-indigo-500 px-3.5 py-2 text-xs font-semibold text-white"
          >
            <Plus className="h-3.5 w-3.5" /> Launch Campaign
          </button>
        )}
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

      {/* Filters */}
      <div className="rounded-xl border border-slate-800 bg-slate-900/80 p-4 grid grid-cols-1 md:grid-cols-3 lg:grid-cols-6 gap-3">
        <div className="relative lg:col-span-2">
          <Search className="h-4 w-4 text-slate-500 absolute left-3 top-2.5" />
          <input
            type="text"
            placeholder="Search campaign, number, org..."
            value={search}
            onChange={(e) => {
              setSearch(e.target.value);
              setPage(1);
            }}
            className="w-full rounded-lg border border-slate-700 bg-slate-950 pl-9 pr-3 py-2 text-xs text-white"
          />
        </div>
        <select
          value={organizationId}
          onChange={(e) => {
            setOrganizationId(e.target.value);
            setPage(1);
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
        <select
          value={agentId}
          onChange={(e) => {
            setAgentId(e.target.value);
            setPage(1);
          }}
          className="rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-xs text-white"
        >
          <option value="">All Agents</option>
          {agents.map((a) => (
            <option key={a.id} value={a.id}>
              {a.name}
            </option>
          ))}
        </select>
        <select
          value={status}
          onChange={(e) => {
            setStatus(e.target.value);
            setPage(1);
          }}
          className="rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-xs text-white"
        >
          <option value="">All Statuses</option>
          <option value="queued">Queued</option>
          <option value="running">Running</option>
          <option value="paused">Paused</option>
          <option value="completed">Completed</option>
          <option value="stopped">Stopped</option>
        </select>
        <div className="flex gap-1.5">
          <input
            type="date"
            value={dateFrom}
            onChange={(e) => {
              setDateFrom(e.target.value);
              setPage(1);
            }}
            className="w-1/2 rounded-lg border border-slate-700 bg-slate-950 px-2 py-2 text-[11px] text-white"
          />
          <input
            type="date"
            value={dateTo}
            onChange={(e) => {
              setDateTo(e.target.value);
              setPage(1);
            }}
            className="w-1/2 rounded-lg border border-slate-700 bg-slate-950 px-2 py-2 text-[11px] text-white"
          />
        </div>
      </div>

      {/* Table */}
      <div className="rounded-xl border border-slate-800 bg-slate-900/80 overflow-hidden">
        <div className="overflow-x-auto">
          <table className="w-full text-left text-xs">
            <thead className="bg-slate-950/70 text-slate-400 uppercase border-b border-slate-800">
              <tr>
                <th className="px-4 py-3">Campaign</th>
                <th className="px-4 py-3">Org &amp; Agent</th>
                <th className="px-4 py-3">Status</th>
                <th className="px-4 py-3">Live Progress Counts</th>
                <th className="px-4 py-3 text-right">Actions</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-800/70">
              {loading ? (
                <tr>
                  <td colSpan={5} className="px-4 py-10 text-center text-slate-400">
                    Loading campaigns...
                  </td>
                </tr>
              ) : data?.data.length === 0 ? (
                <tr>
                  <td colSpan={5} className="px-4 py-10 text-center text-slate-400">
                    No campaigns found.
                  </td>
                </tr>
              ) : (
                data?.data.map((c) => {
                  const finished =
                    (c.ended_count ?? 0) +
                    (c.declined_count ?? 0) +
                    (c.unanswered_count ?? 0) +
                    (c.failed_count ?? 0) +
                    (c.cancelled_count ?? 0);
                  const pct = c.total_contacts > 0 ? Math.round((finished / c.total_contacts) * 100) : 0;

                  return (
                    <tr key={c.id} className="hover:bg-slate-800/30">
                      <td className="px-4 py-3">
                        <Link to={`/campaigns/${c.id}`} className="font-semibold text-white hover:text-indigo-300">
                          {c.name}
                        </Link>
                        <div className="text-[11px] font-mono text-slate-400">From {c.outbound_number}</div>
                      </td>
                      <td className="px-4 py-3">
                        <div className="text-slate-200">{c.organization?.name}</div>
                        <div className="text-[11px] text-slate-400">{c.agent?.name}</div>
                      </td>
                      <td className="px-4 py-3">
                        <StatusBadge status={c.status} />
                      </td>
                      <td className="px-4 py-3 min-w-[260px]">
                        <div className="flex items-center justify-between text-[11px] text-slate-300 mb-1">
                          <span>{formatNumber(finished)} / {formatNumber(c.total_contacts)} processed</span>
                          <span className="font-mono">{pct}%</span>
                        </div>
                        <div className="h-1.5 w-full rounded-full bg-slate-800 overflow-hidden">
                          <div className="h-full bg-indigo-500 transition-all" style={{ width: `${pct}%` }} />
                        </div>
                        <div className="mt-1.5 flex flex-wrap gap-2 text-[10px] text-slate-400">
                          <span className="text-amber-300">Pending: {c.pending_count ?? 0}</span>
                          <span className="text-sky-300">Active: {(c.dialing_count ?? 0) + (c.in_progress_count ?? 0)}</span>
                          <span className="text-emerald-300">Ended: {c.ended_count ?? 0}</span>
                          <span className="text-orange-300">Unans: {c.unanswered_count ?? 0}</span>
                          <span className="text-rose-300">Decl/Fail: {(c.declined_count ?? 0) + (c.failed_count ?? 0)}</span>
                          <span className="text-slate-400">Canc: {c.cancelled_count ?? 0}</span>
                        </div>
                      </td>
                      <td className="px-4 py-3 text-right">
                        <div className="inline-flex items-center gap-1.5">
                          <Link
                            to={`/campaigns/${c.id}`}
                            className="rounded-md border border-slate-700 p-1.5 text-slate-300 hover:bg-slate-800"
                            title="View Live Contacts"
                          >
                            <Eye className="h-3.5 w-3.5" />
                          </Link>
                          {hasPermission('campaigns.control') && (c.status === 'running' || c.status === 'queued') && (
                            <button
                              type="button"
                              onClick={() => handleControl(c.id, 'pause')}
                              className="rounded-md border border-amber-500/40 bg-amber-500/10 p-1.5 text-amber-300 hover:bg-amber-500/20"
                              title="Pause Campaign"
                            >
                              <Pause className="h-3.5 w-3.5" />
                            </button>
                          )}
                          {hasPermission('campaigns.control') && c.status === 'paused' && (
                            <button
                              type="button"
                              onClick={() => handleControl(c.id, 'resume')}
                              className="rounded-md border border-emerald-500/40 bg-emerald-500/10 p-1.5 text-emerald-300 hover:bg-emerald-500/20"
                              title="Resume Campaign"
                            >
                              <Play className="h-3.5 w-3.5" />
                            </button>
                          )}
                          {hasPermission('campaigns.control') && ['running', 'queued', 'paused'].includes(c.status) && (
                            <button
                              type="button"
                              onClick={() => handleControl(c.id, 'stop')}
                              className="rounded-md border border-rose-500/40 bg-rose-500/10 p-1.5 text-rose-300 hover:bg-rose-500/20"
                              title="Stop & Cancel Remaining"
                            >
                              <Square className="h-3.5 w-3.5" />
                            </button>
                          )}
                          {hasPermission('campaigns.export') && (
                            <>
                              <button
                                type="button"
                                onClick={() => downloadAuthenticatedFile(`/campaigns/${c.id}/export?format=csv`, `campaign_${c.id}.csv`)}
                                className="rounded-md border border-slate-700 px-2 py-1 text-[10px] text-slate-200 hover:bg-slate-800"
                                title="Export CSV"
                              >
                                CSV
                              </button>
                              <button
                                type="button"
                                onClick={() => downloadAuthenticatedFile(`/campaigns/${c.id}/export?format=xlsx`, `campaign_${c.id}.xlsx`)}
                                className="rounded-md border border-slate-700 px-2 py-1 text-[10px] text-emerald-300 hover:bg-slate-800"
                                title="Export Excel XLSX"
                              >
                                XLSX
                              </button>
                            </>
                          )}
                        </div>
                      </td>
                    </tr>
                  );
                })
              )}
            </tbody>
          </table>
        </div>
        {data && (
          <Pagination
            currentPage={data.current_page}
            lastPage={data.last_page}
            total={data.total}
            from={data.from}
            to={data.to}
            onPageChange={setPage}
          />
        )}
      </div>

      {/* Create Campaign Modal */}
      <Modal open={createOpen} title="Launch Outbound Calling Campaign" onClose={() => setCreateOpen(false)} maxWidth="max-w-2xl">
        <form onSubmit={handleCreateCampaign} className="space-y-4 text-xs">
          <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <div>
              <label className="block text-slate-300 mb-1">Organization</label>
              <select
                required
                value={formOrgId}
                onChange={(e) => {
                  setFormOrgId(e.target.value);
                  setPreview(null);
                }}
                className="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-white"
              >
                {orgs.map((o) => (
                  <option key={o.id} value={o.id}>
                    {o.name} (Concurrency: {o.max_concurrent_calls})
                  </option>
                ))}
              </select>
            </div>
            <div>
              <label className="block text-slate-300 mb-1">Active AI Voice Agent</label>
              <select
                required
                value={formAgentId}
                onChange={(e) => {
                  setFormAgentId(e.target.value);
                  const ag = orgAgents.find((a) => String(a.id) === e.target.value);
                  if (ag) setFormOutbound(ag.phone_number);
                }}
                className="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-white"
              >
                {orgAgents.length === 0 ? (
                  <option value="">No active agents in org</option>
                ) : (
                  orgAgents.map((a) => (
                    <option key={a.id} value={a.id}>
                      {a.name} ({a.call_type.toUpperCase()})
                    </option>
                  ))
                )}
              </select>
            </div>
            <div>
              <label className="block text-slate-300 mb-1">Campaign Name</label>
              <input
                type="text"
                required
                placeholder="e.g. December Renewal Outreach"
                value={formName}
                onChange={(e) => setFormName(e.target.value)}
                className="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-white"
              />
            </div>
            <div>
              <label className="block text-slate-300 mb-1">Outbound Caller ID (E.164)</label>
              <input
                type="text"
                required
                value={formOutbound}
                onChange={(e) => setFormOutbound(e.target.value)}
                className="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-white font-mono"
              />
            </div>
          </div>

          <div className="rounded-xl border border-dashed border-slate-700 bg-slate-950/60 p-4 space-y-2">
            <div className="flex items-center justify-between">
              <div className="flex items-center gap-2 font-semibold text-slate-200">
                <FileSpreadsheet className="h-4 w-4 text-indigo-400" />
                Upload Contact List (CSV, XLSX, XLS)
              </div>
              <button
                type="button"
                onClick={downloadSampleCsv}
                className="inline-flex items-center gap-1 text-[11px] text-indigo-400 hover:text-indigo-300"
              >
                <Download className="h-3 w-3" /> Sample CSV
              </button>
            </div>
            <p className="text-[11px] text-slate-400">
              Required column: <code>phone</code> (E.164 e.g. +14155550199). Optional: <code>name</code>, <code>context</code>, plus any custom columns.
            </p>
            <label className="inline-flex items-center gap-2 cursor-pointer rounded-lg border border-slate-700 bg-slate-800 px-3 py-2 text-slate-200 hover:bg-slate-700">
              <Upload className="h-3.5 w-3.5" />
              <span>{file ? file.name : 'Choose CSV or Excel file...'}</span>
              <input
                type="file"
                accept=".csv,.txt,.xlsx,.xls"
                className="hidden"
                onChange={(e) => handleFileChange(e.target.files?.[0] ?? null)}
              />
            </label>
          </div>

          {validating && <div className="text-slate-400">Validating E.164 numbers, duplicates &amp; active campaign locks...</div>}

          {preview && (
            <div className="rounded-xl border border-slate-800 bg-slate-950 p-4 space-y-2">
              <div className="font-semibold text-white">Pre-Flight Validation Summary</div>
              <div className="grid grid-cols-2 sm:grid-cols-4 gap-2 text-center">
                <div className="rounded-lg bg-emerald-500/10 border border-emerald-500/30 p-2">
                  <div className="text-base font-bold text-emerald-300">{preview.valid_count}</div>
                  <div className="text-[10px] text-slate-400">Ready to Dial</div>
                </div>
                <div className="rounded-lg bg-amber-500/10 border border-amber-500/30 p-2">
                  <div className="text-base font-bold text-amber-300">{preview.duplicates_removed}</div>
                  <div className="text-[10px] text-slate-400">Duplicates Removed</div>
                </div>
                <div className="rounded-lg bg-rose-500/10 border border-rose-500/30 p-2">
                  <div className="text-base font-bold text-rose-300">{preview.invalid_count}</div>
                  <div className="text-[10px] text-slate-400">Invalid E.164</div>
                </div>
                <div className="rounded-lg bg-orange-500/10 border border-orange-500/30 p-2">
                  <div className="text-base font-bold text-orange-300">{preview.blocked_count}</div>
                  <div className="text-[10px] text-slate-400">Blocked (Active Org)</div>
                </div>
              </div>
              {preview.custom_columns.length > 0 && (
                <div className="text-[11px] text-slate-300">
                  Custom columns detected: <span className="font-mono text-indigo-300">{preview.custom_columns.join(', ')}</span>
                </div>
              )}
              {preview.exceeded_limit && (
                <div className="flex items-center gap-1.5 text-rose-300">
                  <AlertTriangle className="h-3.5 w-3.5" /> Exceeds maximum list cap of {preview.max_limit} rows.
                </div>
              )}
            </div>
          )}

          <div className="flex justify-end gap-2 pt-2">
            <button type="button" onClick={() => setCreateOpen(false)} className="rounded-lg border border-slate-700 px-4 py-2 text-slate-300">
              Cancel
            </button>
            <button
              type="submit"
              disabled={creating || !file || Boolean(preview?.exceeded_limit)}
              className="rounded-lg bg-indigo-600 hover:bg-indigo-500 px-4 py-2 font-semibold text-white disabled:opacity-50"
            >
              {creating ? 'Queuing Campaign...' : 'Launch Campaign'}
            </button>
          </div>
        </form>
      </Modal>
    </div>
  );
}

