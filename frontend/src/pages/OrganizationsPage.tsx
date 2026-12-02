import React, { useCallback, useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import {
  Download,
  Edit3,
  Eye,
  Plus,
  Power,
  RotateCcw,
  Search,
  Trash2,
} from 'lucide-react';
import { api, downloadAuthenticatedFile } from '../api/client';
import { useAuth } from '../context/AuthContext';
import {
  extractApiError,
  formatCents,
  formatNumber,
  Modal,
  Pagination,
  StatusBadge,
} from '../components/UiPrimitives';
import type { Organization, PaginatedResponse } from '../types';

export function OrganizationsPage() {
  const { hasPermission } = useAuth();
  const [data, setData] = useState<PaginatedResponse<Organization> | null>(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);

  // Filters
  const [page, setPage] = useState(1);
  const [search, setSearch] = useState('');
  const [status, setStatus] = useState('all');
  const [dateFrom, setDateFrom] = useState('');
  const [dateTo, setDateTo] = useState('');
  const [hasSms, setHasSms] = useState<string>('');
  const [hasCallTransfer, setHasCallTransfer] = useState<string>('');
  const [hasCallerMemory, setHasCallerMemory] = useState<string>('');
  const [sortBy, setSortBy] = useState('created_at');
  const [sortDir, setSortDir] = useState<'asc' | 'desc'>('desc');

  // Bulk selection
  const [selectedIds, setSelectedIds] = useState<number[]>([]);

  // Modal Create/Edit
  const [modalOpen, setModalOpen] = useState(false);
  const [editingOrg, setEditingOrg] = useState<Organization | null>(null);
  const [form, setForm] = useState({
    name: '',
    billing_email: '',
    phone: '',
    status: 'active' as 'active' | 'inactive',
    has_sms: false,
    has_call_transfer: true,
    has_caller_memory: false,
    wallet_balance_credits: 5000,
    max_concurrent_calls: 5,
    notes: '',
  });
  const [saving, setSaving] = useState(false);

  const buildParams = useCallback(() => {
    const params: Record<string, string | number> = {
      page,
      per_page: 15,
      sort_by: sortBy,
      sort_dir: sortDir,
    };
    if (search.trim()) params.search = search.trim();
    if (status !== 'all') params.status = status;
    if (dateFrom) params.date_from = dateFrom;
    if (dateTo) params.date_to = dateTo;
    if (hasSms !== '') params.has_sms = hasSms;
    if (hasCallTransfer !== '') params.has_call_transfer = hasCallTransfer;
    if (hasCallerMemory !== '') params.has_caller_memory = hasCallerMemory;
    return params;
  }, [page, sortBy, sortDir, search, status, dateFrom, dateTo, hasSms, hasCallTransfer, hasCallerMemory]);

  const fetchOrgs = useCallback(async () => {
    setLoading(true);
    setError(null);
    try {
      const res = await api.get<PaginatedResponse<Organization>>('/organizations', {
        params: buildParams(),
      });
      setData(res.data);
      setSelectedIds([]);
    } catch (err) {
      setError(extractApiError(err, 'Failed to load organizations.'));
    } finally {
      setLoading(false);
    }
  }, [buildParams]);

  useEffect(() => {
    fetchOrgs();
  }, [fetchOrgs]);

  const openCreate = () => {
    setEditingOrg(null);
    setForm({
      name: '',
      billing_email: '',
      phone: '+14155550100',
      status: 'active',
      has_sms: false,
      has_call_transfer: true,
      has_caller_memory: false,
      wallet_balance_credits: 5000,
      max_concurrent_calls: 5,
      notes: '',
    });
    setModalOpen(true);
  };

  const openEdit = (org: Organization) => {
    setEditingOrg(org);
    setForm({
      name: org.name,
      billing_email: org.billing_email,
      phone: org.phone ?? '',
      status: org.status,
      has_sms: org.has_sms,
      has_call_transfer: org.has_call_transfer,
      has_caller_memory: org.has_caller_memory,
      wallet_balance_credits: org.wallet_balance_credits,
      max_concurrent_calls: org.max_concurrent_calls,
      notes: org.notes ?? '',
    });
    setModalOpen(true);
  };

  const handleSave = async (e: React.FormEvent) => {
    e.preventDefault();
    setSaving(true);
    setError(null);
    try {
      if (editingOrg) {
        await api.put(`/organizations/${editingOrg.id}`, form);
      } else {
        await api.post('/organizations', form);
      }
      setModalOpen(false);
      await fetchOrgs();
    } catch (err) {
      setError(extractApiError(err, 'Failed to save organization.'));
    } finally {
      setSaving(false);
    }
  };

  const handleToggleStatus = async (org: Organization) => {
    try {
      await api.patch(`/organizations/${org.id}/toggle-status`);
      await fetchOrgs();
    } catch (err) {
      setError(extractApiError(err));
    }
  };

  const handleDelete = async (org: Organization) => {
    if (!window.confirm(`Soft-delete "${org.name}"?`)) return;
    try {
      await api.delete(`/organizations/${org.id}`);
      await fetchOrgs();
    } catch (err) {
      setError(extractApiError(err));
    }
  };

  const handleRestore = async (org: Organization) => {
    try {
      await api.post(`/organizations/${org.id}/restore`);
      await fetchOrgs();
    } catch (err) {
      setError(extractApiError(err));
    }
  };

  const handleBulk = async (action: 'activate' | 'deactivate' | 'delete' | 'restore') => {
    if (selectedIds.length === 0) return;
    if (action === 'delete' && !window.confirm(`Soft-delete ${selectedIds.length} organizations?`)) return;
    try {
      await api.post('/organizations/bulk', { action, ids: selectedIds });
      await fetchOrgs();
    } catch (err) {
      setError(extractApiError(err));
    }
  };

  const handleExport = async () => {
    const params = new URLSearchParams();
    Object.entries(buildParams()).forEach(([k, v]) => {
      if (k !== 'page' && k !== 'per_page') params.set(k, String(v));
    });
    await downloadAuthenticatedFile(`/organizations/export?${params.toString()}`, 'organizations.csv');
  };

  const allOnPageSelected = Boolean(data?.data.length && data.data.every((o) => selectedIds.includes(o.id)));

  return (
    <div className="space-y-5">
      <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div>
          <h1 className="text-2xl font-bold text-white">Organizations</h1>
          <p className="text-sm text-slate-400">
            Manage customer workspaces, feature entitlements, wallet balances, and concurrency caps.
          </p>
        </div>
        <div className="flex flex-wrap items-center gap-2">
          {hasPermission('organizations.export') && (
            <button
              type="button"
              onClick={handleExport}
              className="inline-flex items-center gap-2 rounded-lg border border-slate-700 bg-slate-800 px-3.5 py-2 text-xs font-medium text-slate-200 hover:bg-slate-700"
            >
              <Download className="h-3.5 w-3.5" /> Export CSV
            </button>
          )}
          {hasPermission('organizations.create') && (
            <button
              type="button"
              onClick={openCreate}
              className="inline-flex items-center gap-2 rounded-lg bg-indigo-600 hover:bg-indigo-500 px-3.5 py-2 text-xs font-semibold text-white"
            >
              <Plus className="h-3.5 w-3.5" /> New Organization
            </button>
          )}
        </div>
      </div>

      {error && (
        <div className="rounded-lg border border-rose-500/40 bg-rose-500/10 px-4 py-2.5 text-xs text-rose-300">
          {error}
        </div>
      )}

      {/* Filter Bar */}
      <div className="rounded-xl border border-slate-800 bg-slate-900/80 p-4 space-y-3">
        <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-5 gap-3">
          <div className="relative lg:col-span-2">
            <Search className="h-4 w-4 text-slate-500 absolute left-3 top-2.5" />
            <input
              type="text"
              placeholder="Search name, slug, email, phone..."
              value={search}
              onChange={(e) => {
                setSearch(e.target.value);
                setPage(1);
              }}
              className="w-full rounded-lg border border-slate-700 bg-slate-950 pl-9 pr-3 py-2 text-xs text-white focus:border-indigo-500 focus:outline-none"
            />
          </div>
          <select
            value={status}
            onChange={(e) => {
              setStatus(e.target.value);
              setPage(1);
            }}
            className="rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-xs text-white"
          >
            <option value="all">All Active/Inactive</option>
            <option value="active">Active Only</option>
            <option value="inactive">Inactive Only</option>
            <option value="trashed">Soft Deleted</option>
          </select>
          <input
            type="date"
            value={dateFrom}
            onChange={(e) => {
              setDateFrom(e.target.value);
              setPage(1);
            }}
            className="rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-xs text-white"
            title="Created From"
          />
          <input
            type="date"
            value={dateTo}
            onChange={(e) => {
              setDateTo(e.target.value);
              setPage(1);
            }}
            className="rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-xs text-white"
            title="Created To"
          />
        </div>

        <div className="flex flex-wrap items-center justify-between gap-3 pt-1">
          <div className="flex flex-wrap items-center gap-2 text-xs">
            <span className="text-slate-400">Features:</span>
            {[
              { label: 'SMS', val: hasSms, set: setHasSms },
              { label: 'Call Transfer', val: hasCallTransfer, set: setHasCallTransfer },
              { label: 'Caller Memory', val: hasCallerMemory, set: setHasCallerMemory },
            ].map((f) => (
              <select
                key={f.label}
                value={f.val}
                onChange={(e) => {
                  f.set(e.target.value);
                  setPage(1);
                }}
                className="rounded-lg border border-slate-700 bg-slate-950 px-2.5 py-1.5 text-xs text-slate-200"
              >
                <option value="">{f.label}: Any</option>
                <option value="true">{f.label}: Enabled</option>
                <option value="false">{f.label}: Disabled</option>
              </select>
            ))}
          </div>

          <div className="flex items-center gap-2 text-xs">
            <span className="text-slate-400">Sort:</span>
            <select
              value={`${sortBy}:${sortDir}`}
              onChange={(e) => {
                const [by, dir] = e.target.value.split(':');
                setSortBy(by);
                setSortDir(dir as 'asc' | 'desc');
              }}
              className="rounded-lg border border-slate-700 bg-slate-950 px-2.5 py-1.5 text-xs text-slate-200"
            >
              <option value="created_at:desc">Newest First</option>
              <option value="name:asc">Name (A-Z)</option>
              <option value="wallet_balance_credits:desc">Wallet High-Low</option>
              <option value="wallet_balance_credits:asc">Wallet Low-High</option>
              <option value="agents_count:desc">Most Agents</option>
            </select>
          </div>
        </div>
      </div>

      {/* Bulk Action Bar */}
      {hasPermission('organizations.bulk') && selectedIds.length > 0 && (
        <div className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-indigo-500/40 bg-indigo-950/40 px-4 py-2.5 text-xs">
          <span className="text-indigo-200 font-medium">{selectedIds.length} organizations selected</span>
          <div className="flex flex-wrap items-center gap-2">
            <button
              type="button"
              onClick={() => handleBulk('activate')}
              className="rounded-md bg-emerald-600/80 hover:bg-emerald-600 px-3 py-1.5 text-white font-medium"
            >
              Activate
            </button>
            <button
              type="button"
              onClick={() => handleBulk('deactivate')}
              className="rounded-md bg-amber-600/80 hover:bg-amber-600 px-3 py-1.5 text-white font-medium"
            >
              Deactivate
            </button>
            {status === 'trashed' ? (
              <button
                type="button"
                onClick={() => handleBulk('restore')}
                className="rounded-md bg-sky-600/80 hover:bg-sky-600 px-3 py-1.5 text-white font-medium"
              >
                Restore
              </button>
            ) : (
              <button
                type="button"
                onClick={() => handleBulk('delete')}
                className="rounded-md bg-rose-600/80 hover:bg-rose-600 px-3 py-1.5 text-white font-medium"
              >
                Soft Delete
              </button>
            )}
          </div>
        </div>
      )}

      {/* Table */}
      <div className="rounded-xl border border-slate-800 bg-slate-900/80 overflow-hidden">
        <div className="overflow-x-auto">
          <table className="w-full text-left text-xs">
            <thead className="bg-slate-950/70 text-slate-400 uppercase tracking-wider border-b border-slate-800">
              <tr>
                {hasPermission('organizations.bulk') && (
                  <th className="px-4 py-3 w-10">
                    <input
                      type="checkbox"
                      checked={allOnPageSelected}
                      onChange={(e) => {
                        if (e.target.checked && data) {
                          setSelectedIds(data.data.map((o) => o.id));
                        } else {
                          setSelectedIds([]);
                        }
                      }}
                    />
                  </th>
                )}
                <th className="px-4 py-3">Organization</th>
                <th className="px-4 py-3">Status</th>
                <th className="px-4 py-3">Features</th>
                <th className="px-4 py-3 text-right">Agents</th>
                <th className="px-4 py-3 text-right">Wallet</th>
                <th className="px-4 py-3 text-right">Revenue</th>
                <th className="px-4 py-3 text-right">Actions</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-800/70">
              {loading ? (
                <tr>
                  <td colSpan={8} className="px-4 py-10 text-center text-slate-400">
                    Loading organizations...
                  </td>
                </tr>
              ) : data?.data.length === 0 ? (
                <tr>
                  <td colSpan={8} className="px-4 py-10 text-center text-slate-400">
                    No organizations match these filters.
                  </td>
                </tr>
              ) : (
                data?.data.map((org) => (
                  <tr key={org.id} className="hover:bg-slate-800/30 transition-colors">
                    {hasPermission('organizations.bulk') && (
                      <td className="px-4 py-3">
                        <input
                          type="checkbox"
                          checked={selectedIds.includes(org.id)}
                          onChange={(e) => {
                            setSelectedIds((prev) =>
                              e.target.checked ? [...prev, org.id] : prev.filter((id) => id !== org.id),
                            );
                          }}
                        />
                      </td>
                    )}
                    <td className="px-4 py-3">
                      <Link
                        to={`/organizations/${org.id}`}
                        className="font-semibold text-white hover:text-indigo-300"
                      >
                        {org.name}
                      </Link>
                      <div className="text-[11px] text-slate-400">{org.billing_email}</div>
                    </td>
                    <td className="px-4 py-3">
                      <StatusBadge status={org.deleted_at ? 'stopped' : org.status} label={org.deleted_at ? 'Deleted' : org.status} />
                    </td>
                    <td className="px-4 py-3">
                      <div className="flex flex-wrap gap-1">
                        {org.has_sms && <span className="rounded bg-cyan-500/15 px-1.5 py-0.5 text-[10px] text-cyan-300">SMS</span>}
                        {org.has_call_transfer && <span className="rounded bg-indigo-500/15 px-1.5 py-0.5 text-[10px] text-indigo-300">Transfer</span>}
                        {org.has_caller_memory && <span className="rounded bg-purple-500/15 px-1.5 py-0.5 text-[10px] text-purple-300">Memory</span>}
                      </div>
                    </td>
                    <td className="px-4 py-3 text-right font-mono text-slate-200">{org.agents_count ?? 0}</td>
                    <td className="px-4 py-3 text-right font-mono text-emerald-300">
                      {formatNumber(org.wallet_balance_credits)} cr
                    </td>
                    <td className="px-4 py-3 text-right font-mono text-slate-200">
                      {formatCents(org.total_revenue_cents)}
                    </td>
                    <td className="px-4 py-3 text-right">
                      <div className="inline-flex items-center gap-1.5">
                        <Link
                          to={`/organizations/${org.id}`}
                          className="rounded-md border border-slate-700 p-1.5 text-slate-300 hover:bg-slate-800"
                          title="View Details"
                        >
                          <Eye className="h-3.5 w-3.5" />
                        </Link>
                        {!org.deleted_at && hasPermission('organizations.update') && (
                          <button
                            type="button"
                            onClick={() => openEdit(org)}
                            className="rounded-md border border-slate-700 p-1.5 text-slate-300 hover:bg-slate-800"
                            title="Edit"
                          >
                            <Edit3 className="h-3.5 w-3.5" />
                          </button>
                        )}
                        {!org.deleted_at && hasPermission('organizations.toggle_status') && (
                          <button
                            type="button"
                            onClick={() => handleToggleStatus(org)}
                            className="rounded-md border border-slate-700 p-1.5 text-amber-300 hover:bg-slate-800"
                            title={org.status === 'active' ? 'Deactivate' : 'Activate'}
                          >
                            <Power className="h-3.5 w-3.5" />
                          </button>
                        )}
                        {!org.deleted_at && hasPermission('organizations.delete') && (
                          <button
                            type="button"
                            onClick={() => handleDelete(org)}
                            className="rounded-md border border-slate-700 p-1.5 text-rose-400 hover:bg-slate-800"
                            title="Soft Delete"
                          >
                            <Trash2 className="h-3.5 w-3.5" />
                          </button>
                        )}
                        {org.deleted_at && hasPermission('organizations.delete') && (
                          <button
                            type="button"
                            onClick={() => handleRestore(org)}
                            className="rounded-md border border-slate-700 p-1.5 text-sky-400 hover:bg-slate-800"
                            title="Restore"
                          >
                            <RotateCcw className="h-3.5 w-3.5" />
                          </button>
                        )}
                      </div>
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
        title={editingOrg ? `Edit ${editingOrg.name}` : 'Create Organization'}
        onClose={() => setModalOpen(false)}
      >
        <form onSubmit={handleSave} className="space-y-4 text-xs">
          <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <div>
              <label className="block text-slate-300 mb-1">Organization Name</label>
              <input
                type="text"
                required
                value={form.name}
                onChange={(e) => setForm({ ...form, name: e.target.value })}
                className="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-white"
              />
            </div>
            <div>
              <label className="block text-slate-300 mb-1">Billing Email</label>
              <input
                type="email"
                required
                value={form.billing_email}
                onChange={(e) => setForm({ ...form, billing_email: e.target.value })}
                className="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-white"
              />
            </div>
            <div>
              <label className="block text-slate-300 mb-1">Phone</label>
              <input
                type="text"
                value={form.phone}
                onChange={(e) => setForm({ ...form, phone: e.target.value })}
                className="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-white"
              />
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
              <label className="block text-slate-300 mb-1">Max Concurrent Calls</label>
              <input
                type="number"
                min={1}
                max={100}
                value={form.max_concurrent_calls}
                onChange={(e) => setForm({ ...form, max_concurrent_calls: Number(e.target.value) })}
                className="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-white"
              />
            </div>
            {!editingOrg && (
              <div>
                <label className="block text-slate-300 mb-1">Initial Wallet Credits</label>
                <input
                  type="number"
                  min={0}
                  value={form.wallet_balance_credits}
                  onChange={(e) => setForm({ ...form, wallet_balance_credits: Number(e.target.value) })}
                  className="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-white"
                />
              </div>
            )}
          </div>

          <div className="flex flex-wrap gap-4 pt-1">
            <label className="inline-flex items-center gap-2 text-slate-200">
              <input
                type="checkbox"
                checked={form.has_sms}
                onChange={(e) => setForm({ ...form, has_sms: e.target.checked })}
              />
              SMS Enabled
            </label>
            <label className="inline-flex items-center gap-2 text-slate-200">
              <input
                type="checkbox"
                checked={form.has_call_transfer}
                onChange={(e) => setForm({ ...form, has_call_transfer: e.target.checked })}
              />
              Call Transfer
            </label>
            <label className="inline-flex items-center gap-2 text-slate-200">
              <input
                type="checkbox"
                checked={form.has_caller_memory}
                onChange={(e) => setForm({ ...form, has_caller_memory: e.target.checked })}
              />
              Caller Memory
            </label>
          </div>

          <div>
            <label className="block text-slate-300 mb-1">Notes</label>
            <textarea
              rows={2}
              value={form.notes}
              onChange={(e) => setForm({ ...form, notes: e.target.value })}
              className="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-white"
            />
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
              {saving ? 'Saving...' : 'Save Organization'}
            </button>
          </div>
        </form>
      </Modal>
    </div>
  );
}

