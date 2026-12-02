import { useCallback, useEffect, useState } from 'react';
import { Search } from 'lucide-react';
import { api } from '../api/client';
import { extractApiError, Pagination, StatusBadge } from '../components/UiPrimitives';
import type { AuditLog, PaginatedResponse } from '../types';

export function AuditLogsPage() {
  const [data, setData] = useState<PaginatedResponse<AuditLog> | null>(null);
  const [page, setPage] = useState(1);
  const [search, setSearch] = useState('');
  const [action, setAction] = useState('');
  const [error, setError] = useState<string | null>(null);

  const fetchLogs = useCallback(async () => {
    setError(null);
    try {
      const params: Record<string, string | number> = { page, per_page: 25 };
      if (search.trim()) params.search = search.trim();
      if (action) params.action = action;
      const res = await api.get<PaginatedResponse<AuditLog>>('/audit-logs', { params });
      setData(res.data);
    } catch (err) {
      setError(extractApiError(err, 'Failed to load audit logs.'));
    }
  }, [page, search, action]);

  useEffect(() => {
    fetchLogs();
  }, [fetchLogs]);

  return (
    <div className="space-y-5">
      <div>
        <h1 className="text-2xl font-bold text-white">Staff Audit Log</h1>
        <p className="text-sm text-slate-400">
          Immutable trail of organization changes, gateway key rotations, webhook credits, and campaign controls.
        </p>
      </div>

      {error && (
        <div className="rounded-lg border border-rose-500/40 bg-rose-500/10 px-4 py-2.5 text-xs text-rose-300">
          {error}
        </div>
      )}

      <div className="flex flex-wrap gap-3">
        <div className="relative flex-1 min-w-[240px]">
          <Search className="h-4 w-4 text-slate-500 absolute left-3 top-2.5" />
          <input
            type="text"
            placeholder="Search actor, summary, action..."
            value={search}
            onChange={(e) => {
              setSearch(e.target.value);
              setPage(1);
            }}
            className="w-full rounded-lg border border-slate-700 bg-slate-900 pl-9 pr-3 py-2 text-xs text-white"
          />
        </div>
        <select
          value={action}
          onChange={(e) => {
            setAction(e.target.value);
            setPage(1);
          }}
          className="rounded-lg border border-slate-700 bg-slate-900 px-3 py-2 text-xs text-white"
        >
          <option value="">All Actions</option>
          <option value="auth.">Auth &amp; 2FA</option>
          <option value="organization.">Organizations</option>
          <option value="agent.">Agents</option>
          <option value="package.">Packages</option>
          <option value="payment.">Payments &amp; Webhooks</option>
          <option value="gateway_keys.">Gateway Keys</option>
          <option value="campaign.">Campaigns</option>
          <option value="finance.">Finance Reports</option>
        </select>
      </div>

      <div className="rounded-xl border border-slate-800 bg-slate-900/80 overflow-hidden">
        <div className="overflow-x-auto">
          <table className="w-full text-left text-xs">
            <thead className="bg-slate-950/70 text-slate-400 uppercase border-b border-slate-800">
              <tr>
                <th className="px-4 py-3">Timestamp</th>
                <th className="px-4 py-3">Actor</th>
                <th className="px-4 py-3">Action</th>
                <th className="px-4 py-3">Summary</th>
                <th className="px-4 py-3">IP</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-800/70">
              {data?.data.map((log) => (
                <tr key={log.id} className="hover:bg-slate-800/30">
                  <td className="px-4 py-2.5 text-slate-400 whitespace-nowrap">
                    {new Date(log.created_at).toLocaleString()}
                  </td>
                  <td className="px-4 py-2.5">
                    <span className="font-medium text-white">{log.user_name ?? 'System'}</span>{' '}
                    {log.user_role && <StatusBadge status={log.user_role} />}
                  </td>
                  <td className="px-4 py-2.5 font-mono text-indigo-300">{log.action}</td>
                  <td className="px-4 py-2.5 text-slate-200">{log.summary}</td>
                  <td className="px-4 py-2.5 font-mono text-slate-400">{log.ip_address ?? '—'}</td>
                </tr>
              ))}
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
    </div>
  );
}

