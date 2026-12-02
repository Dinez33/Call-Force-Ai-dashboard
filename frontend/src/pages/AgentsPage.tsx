import React, { useCallback, useEffect, useState } from 'react';
import { Edit3, PhoneForwarded, Plus, Search, Trash2 } from 'lucide-react';
import { api } from '../api/client';
import { useAuth } from '../context/AuthContext';
import { extractApiError, Modal, Pagination, StatusBadge } from '../components/UiPrimitives';
import type { Agent, Organization, PaginatedResponse } from '../types';

const VOICE_OPTIONS = ['nova', 'alloy', 'echo', 'shimmer', 'onyx', 'fable'];
const LANGUAGE_OPTIONS = ['en-US', 'en-GB', 'es-ES', 'fr-FR', 'de-DE', 'hi-IN', 'ja-JP'];

export function AgentsPage() {
  const { hasPermission } = useAuth();
  const [data, setData] = useState<PaginatedResponse<Agent> | null>(null);
  const [orgs, setOrgs] = useState<Organization[]>([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);

  // Filters
  const [page, setPage] = useState(1);
  const [organizationId, setOrganizationId] = useState('');
  const [status, setStatus] = useState('');
  const [direction, setDirection] = useState('');
  const [callType, setCallType] = useState('');
  const [search, setSearch] = useState('');

  // Modal
  const [modalOpen, setModalOpen] = useState(false);
  const [editing, setEditing] = useState<Agent | null>(null);
  const [saving, setSaving] = useState(false);
  const [form, setForm] = useState({
    organization_id: '' as string | number,
    name: '',
    phone_number: '+14155550190',
    voice: 'nova',
    languages: ['en-US'] as string[],
    direction: 'both' as 'inbound' | 'outbound' | 'both',
    call_type: 'sip' as 'sip' | 'web',
    status: 'active' as 'active' | 'inactive',
    sip_uri: '',
    system_prompt: '',
    transfer_enabled: false,
    transfer_number: '',
    transfer_condition: '',
    transfer_timeout_seconds: 25,
    warm_transfer: true,
  });

  useEffect(() => {
    api.get<PaginatedResponse<Organization>>('/organizations', { params: { per_page: 100 } }).then((res) => {
      setOrgs(res.data.data);
    });
  }, []);

  const fetchAgents = useCallback(async () => {
    setLoading(true);
    setError(null);
    try {
      const params: Record<string, string | number> = { page, per_page: 15 };
      if (organizationId) params.organization_id = organizationId;
      if (status) params.status = status;
      if (direction) params.direction = direction;
      if (callType) params.call_type = callType;
      if (search.trim()) params.search = search.trim();
      const res = await api.get<PaginatedResponse<Agent>>('/agents', { params });
      setData(res.data);
    } catch (err) {
      setError(extractApiError(err, 'Failed to load AI agents.'));
    } finally {
      setLoading(false);
    }
  }, [page, organizationId, status, direction, callType, search]);

  useEffect(() => {
    fetchAgents();
  }, [fetchAgents]);

  const openCreate = () => {
    setEditing(null);
    setForm({
      organization_id: orgs[0]?.id ?? '',
      name: '',
      phone_number: '+14155550190',
      voice: 'nova',
      languages: ['en-US'],
      direction: 'both',
      call_type: 'sip',
      status: 'active',
      sip_uri: 'sip:agent@trunk.callforce-demo.local',
      system_prompt: 'You are a helpful AI voice specialist.',
      transfer_enabled: false,
      transfer_number: '+14155550999',
      transfer_condition: 'Caller asks for a live human representative',
      transfer_timeout_seconds: 25,
      warm_transfer: true,
    });
    setModalOpen(true);
  };

  const openEdit = (agent: Agent) => {
    setEditing(agent);
    setForm({
      organization_id: agent.organization_id,
      name: agent.name,
      phone_number: agent.phone_number,
      voice: agent.voice,
      languages: agent.languages?.length ? agent.languages : ['en-US'],
      direction: agent.direction,
      call_type: agent.call_type,
      status: agent.status,
      sip_uri: agent.sip_uri ?? '',
      system_prompt: agent.system_prompt ?? '',
      transfer_enabled: agent.transfer_enabled,
      transfer_number: agent.transfer_number ?? '',
      transfer_condition: agent.transfer_condition ?? '',
      transfer_timeout_seconds: agent.transfer_timeout_seconds ?? 25,
      warm_transfer: agent.warm_transfer,
    });
    setModalOpen(true);
  };

  const handleSave = async (e: React.FormEvent) => {
    e.preventDefault();
    setSaving(true);
    setError(null);
    try {
      const payload = {
        ...form,
        organization_id: Number(form.organization_id),
        transfer_number: form.transfer_enabled ? form.transfer_number : null,
        transfer_condition: form.transfer_enabled ? form.transfer_condition : null,
      };
      if (editing) {
        await api.put(`/agents/${editing.id}`, payload);
      } else {
        await api.post('/agents', payload);
      }
      setModalOpen(false);
      await fetchAgents();
    } catch (err) {
      setError(extractApiError(err, 'Failed to save agent.'));
    } finally {
      setSaving(false);
    }
  };

  const handleDelete = async (agent: Agent) => {
    if (!window.confirm(`Delete agent "${agent.name}"?`)) return;
    try {
      await api.delete(`/agents/${agent.id}`);
      await fetchAgents();
    } catch (err) {
      setError(extractApiError(err));
    }
  };

  const toggleLanguage = (lang: string) => {
    setForm((prev) => {
      const exists = prev.languages.includes(lang);
      const next = exists ? prev.languages.filter((l) => l !== lang) : [...prev.languages, lang];
      return { ...prev, languages: next.length ? next : [lang] };
    });
  };

  return (
    <div className="space-y-5">
      <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div>
          <h1 className="text-2xl font-bold text-white">AI Voice Agents</h1>
          <p className="text-sm text-slate-400">
            Configure SIP &amp; WebRTC voice agents, language packs, and human call-transfer rules.
          </p>
        </div>
        {hasPermission('agents.manage') && (
          <button
            type="button"
            onClick={openCreate}
            className="inline-flex items-center gap-2 rounded-lg bg-indigo-600 hover:bg-indigo-500 px-3.5 py-2 text-xs font-semibold text-white"
          >
            <Plus className="h-3.5 w-3.5" /> New Agent
          </button>
        )}
      </div>

      {error && (
        <div className="rounded-lg border border-rose-500/40 bg-rose-500/10 px-4 py-2.5 text-xs text-rose-300">
          {error}
        </div>
      )}

      {/* Filters */}
      <div className="rounded-xl border border-slate-800 bg-slate-900/80 p-4 grid grid-cols-1 md:grid-cols-2 lg:grid-cols-5 gap-3">
        <div className="relative">
          <Search className="h-4 w-4 text-slate-500 absolute left-3 top-2.5" />
          <input
            type="text"
            placeholder="Search agent or phone..."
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
          value={status}
          onChange={(e) => {
            setStatus(e.target.value);
            setPage(1);
          }}
          className="rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-xs text-white"
        >
          <option value="">All Statuses</option>
          <option value="active">Active</option>
          <option value="inactive">Inactive</option>
        </select>
        <select
          value={direction}
          onChange={(e) => {
            setDirection(e.target.value);
            setPage(1);
          }}
          className="rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-xs text-white"
        >
          <option value="">All Directions</option>
          <option value="inbound">Inbound</option>
          <option value="outbound">Outbound</option>
          <option value="both">Both</option>
        </select>
        <select
          value={callType}
          onChange={(e) => {
            setCallType(e.target.value);
            setPage(1);
          }}
          className="rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-xs text-white"
        >
          <option value="">SIP &amp; Web</option>
          <option value="sip">SIP Trunk</option>
          <option value="web">WebRTC</option>
        </select>
      </div>

      {/* Table */}
      <div className="rounded-xl border border-slate-800 bg-slate-900/80 overflow-hidden">
        <div className="overflow-x-auto">
          <table className="w-full text-left text-xs">
            <thead className="bg-slate-950/70 text-slate-400 uppercase border-b border-slate-800">
              <tr>
                <th className="px-4 py-3">Agent</th>
                <th className="px-4 py-3">Organization</th>
                <th className="px-4 py-3">Phone</th>
                <th className="px-4 py-3">Mode</th>
                <th className="px-4 py-3">Voice / Languages</th>
                <th className="px-4 py-3">Call Transfer</th>
                <th className="px-4 py-3">Status</th>
                <th className="px-4 py-3 text-right">Actions</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-800/70">
              {loading ? (
                <tr>
                  <td colSpan={8} className="px-4 py-10 text-center text-slate-400">
                    Loading agents...
                  </td>
                </tr>
              ) : data?.data.length === 0 ? (
                <tr>
                  <td colSpan={8} className="px-4 py-10 text-center text-slate-400">
                    No AI agents match the current filters.
                  </td>
                </tr>
              ) : (
                data?.data.map((agent) => (
                  <tr key={agent.id} className="hover:bg-slate-800/30">
                    <td className="px-4 py-3 font-semibold text-white">{agent.name}</td>
                    <td className="px-4 py-3 text-slate-300">{agent.organization?.name}</td>
                    <td className="px-4 py-3 font-mono text-slate-300">{agent.phone_number}</td>
                    <td className="px-4 py-3 capitalize">
                      <span className="text-slate-200">{agent.direction}</span> ·{' '}
                      <span className="uppercase font-semibold text-indigo-300">{agent.call_type}</span>
                    </td>
                    <td className="px-4 py-3 text-slate-300">
                      <span className="capitalize text-white">{agent.voice}</span>{' '}
                      <span className="text-slate-400">({agent.languages.join(', ')})</span>
                    </td>
                    <td className="px-4 py-3">
                      {agent.transfer_enabled ? (
                        <span className="inline-flex items-center gap-1 text-emerald-300 font-mono">
                          <PhoneForwarded className="h-3 w-3" /> {agent.transfer_number}
                        </span>
                      ) : (
                        <span className="text-slate-500">Off</span>
                      )}
                    </td>
                    <td className="px-4 py-3">
                      <StatusBadge status={agent.status} />
                    </td>
                    <td className="px-4 py-3 text-right">
                      {hasPermission('agents.manage') && (
                        <div className="inline-flex items-center gap-1.5">
                          <button
                            type="button"
                            onClick={() => openEdit(agent)}
                            className="rounded-md border border-slate-700 p-1.5 text-slate-300 hover:bg-slate-800"
                          >
                            <Edit3 className="h-3.5 w-3.5" />
                          </button>
                          <button
                            type="button"
                            onClick={() => handleDelete(agent)}
                            className="rounded-md border border-slate-700 p-1.5 text-rose-400 hover:bg-slate-800"
                          >
                            <Trash2 className="h-3.5 w-3.5" />
                          </button>
                        </div>
                      )}
                    </td>
                  </tr>
                ))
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

      {/* Create / Edit Modal */}
      <Modal
        open={modalOpen}
        title={editing ? `Edit Agent: ${editing.name}` : 'Create AI Voice Agent'}
        onClose={() => setModalOpen(false)}
        maxWidth="max-w-2xl"
      >
        <form onSubmit={handleSave} className="space-y-4 text-xs">
          <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <div>
              <label className="block text-slate-300 mb-1">Organization</label>
              <select
                required
                value={form.organization_id}
                onChange={(e) => setForm({ ...form, organization_id: e.target.value })}
                className="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-white"
              >
                {orgs.map((o) => (
                  <option key={o.id} value={o.id}>
                    {o.name}
                  </option>
                ))}
              </select>
            </div>
            <div>
              <label className="block text-slate-300 mb-1">Agent Name</label>
              <input
                type="text"
                required
                value={form.name}
                onChange={(e) => setForm({ ...form, name: e.target.value })}
                className="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-white"
              />
            </div>
            <div>
              <label className="block text-slate-300 mb-1">Phone Number (E.164)</label>
              <input
                type="text"
                required
                placeholder="+14155550190"
                value={form.phone_number}
                onChange={(e) => setForm({ ...form, phone_number: e.target.value })}
                className="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-white font-mono"
              />
            </div>
            <div>
              <label className="block text-slate-300 mb-1">Voice Persona</label>
              <select
                value={form.voice}
                onChange={(e) => setForm({ ...form, voice: e.target.value })}
                className="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-white capitalize"
              >
                {VOICE_OPTIONS.map((v) => (
                  <option key={v} value={v}>
                    {v}
                  </option>
                ))}
              </select>
            </div>
            <div>
              <label className="block text-slate-300 mb-1">Direction</label>
              <select
                value={form.direction}
                onChange={(e) => setForm({ ...form, direction: e.target.value as 'inbound' | 'outbound' | 'both' })}
                className="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-white"
              >
                <option value="inbound">Inbound</option>
                <option value="outbound">Outbound</option>
                <option value="both">Both</option>
              </select>
            </div>
            <div>
              <label className="block text-slate-300 mb-1">Call Type</label>
              <select
                value={form.call_type}
                onChange={(e) => setForm({ ...form, call_type: e.target.value as 'sip' | 'web' })}
                className="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-white"
              >
                <option value="sip">SIP Trunk</option>
                <option value="web">WebRTC Browser</option>
              </select>
            </div>
            <div>
              <label className="block text-slate-300 mb-1">Status</label>
              <select
                value={form.status}
                onChange={(e) => setForm({ ...form, status: e.target.value as 'active' | 'inactive' })}
                className="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-white"
              >
                <option value="active">Active</option>
                <option value="inactive">Inactive</option>
              </select>
            </div>
            <div>
              <label className="block text-slate-300 mb-1">SIP URI (if SIP)</label>
              <input
                type="text"
                value={form.sip_uri}
                onChange={(e) => setForm({ ...form, sip_uri: e.target.value })}
                className="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-white font-mono"
              />
            </div>
          </div>

          <div>
            <label className="block text-slate-300 mb-1.5">Languages</label>
            <div className="flex flex-wrap gap-2">
              {LANGUAGE_OPTIONS.map((lang) => {
                const selected = form.languages.includes(lang);
                return (
                  <button
                    key={lang}
                    type="button"
                    onClick={() => toggleLanguage(lang)}
                    className={`rounded-md px-2.5 py-1 border text-xs ${
                      selected
                        ? 'border-indigo-500 bg-indigo-600/25 text-indigo-200'
                        : 'border-slate-700 bg-slate-950 text-slate-400'
                    }`}
                  >
                    {lang}
                  </button>
                );
              })}
            </div>
          </div>

          <div className="rounded-xl border border-slate-800 bg-slate-950/60 p-4 space-y-3">
            <label className="inline-flex items-center gap-2 font-semibold text-white">
              <input
                type="checkbox"
                checked={form.transfer_enabled}
                onChange={(e) => setForm({ ...form, transfer_enabled: e.target.checked })}
              />
              Enable Call Transfer to Human Escalation Desk
            </label>
            {form.transfer_enabled && (
              <div className="grid grid-cols-1 sm:grid-cols-2 gap-3 pt-1">
                <div>
                  <label className="block text-slate-300 mb-1">Transfer Number (E.164)</label>
                  <input
                    type="text"
                    required
                    value={form.transfer_number}
                    onChange={(e) => setForm({ ...form, transfer_number: e.target.value })}
                    className="w-full rounded-lg border border-slate-700 bg-slate-900 px-3 py-2 text-white font-mono"
                  />
                </div>
                <div>
                  <label className="block text-slate-300 mb-1">Timeout (seconds)</label>
                  <input
                    type="number"
                    min={5}
                    max={120}
                    value={form.transfer_timeout_seconds}
                    onChange={(e) => setForm({ ...form, transfer_timeout_seconds: Number(e.target.value) })}
                    className="w-full rounded-lg border border-slate-700 bg-slate-900 px-3 py-2 text-white"
                  />
                </div>
                <div className="sm:col-span-2">
                  <label className="block text-slate-300 mb-1">Transfer Trigger Condition</label>
                  <input
                    type="text"
                    value={form.transfer_condition}
                    onChange={(e) => setForm({ ...form, transfer_condition: e.target.value })}
                    className="w-full rounded-lg border border-slate-700 bg-slate-900 px-3 py-2 text-white"
                  />
                </div>
                <label className="inline-flex items-center gap-2 text-slate-300">
                  <input
                    type="checkbox"
                    checked={form.warm_transfer}
                    onChange={(e) => setForm({ ...form, warm_transfer: e.target.checked })}
                  />
                  Warm Transfer (whisper summary to human agent)
                </label>
              </div>
            )}
          </div>

          <div className="flex justify-end gap-2 pt-2">
            <button
              type="button"
              onClick={() => setModalOpen(false)}
              className="rounded-lg border border-slate-700 px-4 py-2 text-slate-300 hover:bg-slate-800"
            >
              Cancel
            </button>
            <button
              type="submit"
              disabled={saving}
              className="rounded-lg bg-indigo-600 hover:bg-indigo-500 px-4 py-2 font-semibold text-white disabled:opacity-50"
            >
              {saving ? 'Saving...' : 'Save Agent'}
            </button>
          </div>
        </form>
      </Modal>
    </div>
  );
}

