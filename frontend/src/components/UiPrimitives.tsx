import React from 'react';
import { ChevronLeft, ChevronRight, X } from 'lucide-react';

export function formatCents(cents: number | null | undefined): string {
  const val = (cents ?? 0) / 100;
  return new Intl.NumberFormat('en-US', {
    style: 'currency',
    currency: 'USD',
    minimumFractionDigits: 2,
  }).format(val);
}

export function formatNumber(n: number | null | undefined): string {
  return new Intl.NumberFormat('en-US').format(n ?? 0);
}

export function formatDuration(seconds: number | null | undefined): string {
  const s = Math.max(0, seconds ?? 0);
  const mins = Math.floor(s / 60);
  const secs = s % 60;
  return `${mins}m ${secs}s`;
}

export function extractApiError(err: unknown, fallback = 'Request failed.'): string {
  if (typeof err === 'object' && err !== null && 'response' in err) {
    const resp = (err as { response?: { data?: { message?: string; errors?: Record<string, string[]> } } }).response;
    const errors = resp?.data?.errors;
    if (errors) {
      const firstKey = Object.keys(errors)[0];
      if (firstKey && errors[firstKey]?.[0]) {
        return errors[firstKey][0];
      }
    }
    if (resp?.data?.message) {
      return resp.data.message;
    }
  }
  return fallback;
}

const BADGE_STYLES: Record<string, string> = {
  active: 'bg-emerald-500/15 text-emerald-300 border-emerald-500/30',
  completed: 'bg-emerald-500/15 text-emerald-300 border-emerald-500/30',
  ended: 'bg-emerald-500/15 text-emerald-300 border-emerald-500/30',
  running: 'bg-sky-500/15 text-sky-300 border-sky-500/30',
  in_progress: 'bg-sky-500/15 text-sky-300 border-sky-500/30',
  dialing: 'bg-indigo-500/15 text-indigo-300 border-indigo-500/30',
  queued: 'bg-amber-500/15 text-amber-300 border-amber-500/30',
  pending: 'bg-amber-500/15 text-amber-300 border-amber-500/30',
  paused: 'bg-amber-500/15 text-amber-300 border-amber-500/30',
  unanswered: 'bg-orange-500/15 text-orange-300 border-orange-500/30',
  declined: 'bg-rose-500/15 text-rose-300 border-rose-500/30',
  failed: 'bg-red-500/15 text-red-300 border-red-500/30',
  stopped: 'bg-slate-600/30 text-slate-300 border-slate-500/40',
  cancelled: 'bg-slate-600/30 text-slate-400 border-slate-500/40',
  inactive: 'bg-slate-600/30 text-slate-300 border-slate-500/40',
  refunded: 'bg-purple-500/15 text-purple-300 border-purple-500/30',
  super_admin: 'bg-violet-500/20 text-violet-200 border-violet-500/40',
  finance: 'bg-emerald-500/20 text-emerald-200 border-emerald-500/40',
  support: 'bg-sky-500/20 text-sky-200 border-sky-500/40',
};

export function StatusBadge({ status, label }: { status: string; label?: string }) {
  const cls = BADGE_STYLES[status] ?? 'bg-slate-700/40 text-slate-300 border-slate-600';
  return (
    <span className={`inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium border capitalize ${cls}`}>
      {label ?? status.replace(/_/g, ' ')}
    </span>
  );
}

export function StatCard({
  title,
  value,
  subtitle,
  accent = 'indigo',
  icon,
}: {
  title: string;
  value: string;
  subtitle?: string;
  accent?: 'indigo' | 'emerald' | 'amber' | 'rose' | 'sky';
  icon?: React.ReactNode;
}) {
  const accentRing: Record<string, string> = {
    indigo: 'border-indigo-500/30 bg-indigo-500/10 text-indigo-400',
    emerald: 'border-emerald-500/30 bg-emerald-500/10 text-emerald-400',
    amber: 'border-amber-500/30 bg-amber-500/10 text-amber-400',
    rose: 'border-rose-500/30 bg-rose-500/10 text-rose-400',
    sky: 'border-sky-500/30 bg-sky-500/10 text-sky-400',
  };

  return (
    <div className="rounded-xl border border-slate-800 bg-slate-900/80 p-5 shadow-sm">
      <div className="flex items-start justify-between gap-3">
        <div>
          <p className="text-xs font-medium uppercase tracking-wider text-slate-400">{title}</p>
          <p className="mt-2 text-2xl font-semibold text-white tabular-nums">{value}</p>
          {subtitle && <p className="mt-1 text-xs text-slate-400">{subtitle}</p>}
        </div>
        {icon && <div className={`rounded-lg border p-2.5 ${accentRing[accent]}`}>{icon}</div>}
      </div>
    </div>
  );
}

export function Pagination({
  currentPage,
  lastPage,
  total,
  from,
  to,
  onPageChange,
}: {
  currentPage: number;
  lastPage: number;
  total: number;
  from?: number | null;
  to?: number | null;
  onPageChange: (page: number) => void;
}) {
  if (total === 0) return null;

  return (
    <div className="flex flex-col sm:flex-row items-center justify-between gap-3 border-t border-slate-800 px-4 py-3 text-xs text-slate-400">
      <span>
        Showing <strong className="text-slate-200">{from ?? 0}</strong>–<strong className="text-slate-200">{to ?? 0}</strong> of{' '}
        <strong className="text-slate-200">{formatNumber(total)}</strong> records
      </span>
      <div className="flex items-center gap-2">
        <button
          type="button"
          disabled={currentPage <= 1}
          onClick={() => onPageChange(currentPage - 1)}
          className="inline-flex items-center gap-1 rounded-lg border border-slate-700 bg-slate-800/80 px-2.5 py-1.5 text-slate-200 hover:bg-slate-700 disabled:opacity-40 disabled:cursor-not-allowed"
        >
          <ChevronLeft className="h-3.5 w-3.5" /> Prev
        </button>
        <span className="px-2 text-slate-300">
          Page {currentPage} / {lastPage}
        </span>
        <button
          type="button"
          disabled={currentPage >= lastPage}
          onClick={() => onPageChange(currentPage + 1)}
          className="inline-flex items-center gap-1 rounded-lg border border-slate-700 bg-slate-800/80 px-2.5 py-1.5 text-slate-200 hover:bg-slate-700 disabled:opacity-40 disabled:cursor-not-allowed"
        >
          Next <ChevronRight className="h-3.5 w-3.5" />
        </button>
      </div>
    </div>
  );
}

export function Modal({
  open,
  title,
  onClose,
  children,
  maxWidth = 'max-w-xl',
}: {
  open: boolean;
  title: string;
  onClose: () => void;
  children: React.ReactNode;
  maxWidth?: string;
}) {
  if (!open) return null;

  return (
    <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/70 backdrop-blur-xs p-4 overflow-y-auto">
      <div className={`w-full ${maxWidth} rounded-2xl border border-slate-800 bg-slate-900 shadow-2xl my-8`}>
        <div className="flex items-center justify-between border-b border-slate-800 px-6 py-4">
          <h3 className="text-base font-semibold text-white">{title}</h3>
          <button
            type="button"
            onClick={onClose}
            className="rounded-lg p-1 text-slate-400 hover:bg-slate-800 hover:text-white"
          >
            <X className="h-4 w-4" />
          </button>
        </div>
        <div className="p-6 max-h-[80vh] overflow-y-auto">{children}</div>
      </div>
    </div>
  );
}

