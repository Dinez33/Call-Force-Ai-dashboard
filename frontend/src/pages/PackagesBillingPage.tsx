import React, { useCallback, useEffect, useState } from 'react';
import { CheckCircle2, CreditCard, Edit3, Plus, Repeat, ShoppingCart, Trash2, Zap } from 'lucide-react';
import { api } from '../api/client';
import { useAuth } from '../context/AuthContext';
import {
  extractApiError,
  formatCents,
  formatNumber,
  Modal,
  Pagination,
  StatusBadge,
} from '../components/UiPrimitives';
import type { CreditPackage, Organization, PackagePurchase, PaginatedResponse } from '../types';

export function PackagesBillingPage() {
  const { hasPermission } = useAuth();
  const [packages, setPackages] = useState<CreditPackage[]>([]);
  const [purchases, setPurchases] = useState<PaginatedResponse<PackagePurchase> | null>(null);
  const [orgs, setOrgs] = useState<Organization[]>([]);
  const [tab, setTab] = useState<'packages' | 'history'>('packages');
  const [page, setPage] = useState(1);
  const [statusFilter, setStatusFilter] = useState('');
  const [banner, setBanner] = useState<string | null>(null);
  const [error, setError] = useState<string | null>(null);

  // Package CRUD Modal
  const [pkgModalOpen, setPkgModalOpen] = useState(false);
  const [editingPkg, setEditingPkg] = useState<CreditPackage | null>(null);
  const [pkgForm, setPkgForm] = useState({
    name: '',
    description: '',
    price_dollars: '49.00',
    credits_given: 5000,
    status: 'active' as 'active' | 'inactive',
    sort_order: 1,
  });

  // Stripe Checkout Modal
  const [checkoutModalOpen, setCheckoutModalOpen] = useState(false);
  const [checkoutOrgId, setCheckoutOrgId] = useState('');
  const [checkoutPkgId, setCheckoutPkgId] = useState('');
  const [checkoutResult, setCheckoutResult] = useState<{ purchase: PackagePurchase; checkout_url: string } | null>(null);

  const loadPackages = useCallback(async () => {
    const res = await api.get<{ packages: CreditPackage[] }>('/packages');
    setPackages(res.data.packages);
  }, []);

  const loadPurchases = useCallback(async () => {
    const params: Record<string, string | number> = { page, per_page: 15 };
    if (statusFilter) params.status = statusFilter;
    const res = await api.get<PaginatedResponse<PackagePurchase>>('/payments/purchases', { params });
    setPurchases(res.data);
  }, [page, statusFilter]);

  useEffect(() => {
    loadPackages();
    api.get<PaginatedResponse<Organization>>('/organizations', { params: { per_page: 100, status: 'active' } }).then((res) => {
      setOrgs(res.data.data);
      if (res.data.data[0]) setCheckoutOrgId(String(res.data.data[0].id));
    });
  }, [loadPackages]);

  useEffect(() => {
    loadPurchases();
  }, [loadPurchases]);

  const openCreatePkg = () => {
    setEditingPkg(null);
    setPkgForm({ name: '', description: '', price_dollars: '49.00', credits_given: 5000, status: 'active', sort_order: packages.length + 1 });
    setPkgModalOpen(true);
  };

  const openEditPkg = (pkg: CreditPackage) => {
    setEditingPkg(pkg);
    setPkgForm({
      name: pkg.name,
      description: pkg.description ?? '',
      price_dollars: (pkg.price_cents / 100).toFixed(2),
      credits_given: pkg.credits_given,
      status: pkg.status,
      sort_order: pkg.sort_order,
    });
    setPkgModalOpen(true);
  };

  const handleSavePkg = async (e: React.FormEvent) => {
    e.preventDefault();
    setError(null);
    try {
      const payload = {
        name: pkgForm.name,
        description: pkgForm.description,
        price_cents: Math.round(Number(pkgForm.price_dollars) * 100),
        credits_given: Number(pkgForm.credits_given),
        status: pkgForm.status,
        sort_order: Number(pkgForm.sort_order),
      };
      if (editingPkg) {
        await api.put(`/packages/${editingPkg.id}`, payload);
      } else {
        await api.post('/packages', payload);
      }
      setPkgModalOpen(false);
      await loadPackages();
    } catch (err) {
      setError(extractApiError(err, 'Failed to save package.'));
    }
  };

  const handleDeletePkg = async (pkg: CreditPackage) => {
    if (!window.confirm(`Delete package "${pkg.name}"?`)) return;
    try {
      await api.delete(`/packages/${pkg.id}`);
      await loadPackages();
    } catch (err) {
      setError(extractApiError(err));
    }
  };

  const openCheckout = (pkg: CreditPackage) => {
    setCheckoutPkgId(String(pkg.id));
    setCheckoutResult(null);
    setCheckoutModalOpen(true);
  };

  const handleCreateCheckout = async (e: React.FormEvent) => {
    e.preventDefault();
    setError(null);
    try {
      const res = await api.post('/payments/checkout', {
        organization_id: Number(checkoutOrgId),
        package_id: Number(checkoutPkgId),
      });
      setCheckoutResult({ purchase: res.data.purchase, checkout_url: res.data.checkout_url });
      setBanner(`Stripe Checkout session ${res.data.session_id} created (status: pending).`);
      await loadPurchases();
    } catch (err) {
      setError(extractApiError(err, 'Failed to initiate checkout.'));
    }
  };

  const handleSimulateWebhook = async (purchaseId: number, deliverTwice: boolean) => {
    setError(null);
    try {
      const res = await api.post(`/payments/purchases/${purchaseId}/simulate-webhook`, {
        deliver_twice: deliverTwice,
      });
      const first = res.data.first_delivery;
      const second = res.data.second_delivery;
      const msg = deliverTwice
        ? `Webhook ${res.data.event_id} delivered TWICE: 1st=${first.status} (+${first.credits_added} cr), 2nd=${second.status} (+${second.credits_added} cr). New org balance: ${formatNumber(res.data.organization_wallet_balance)} cr.`
        : `Webhook ${res.data.event_id} processed: ${first.status} (+${first.credits_added} cr). New org balance: ${formatNumber(res.data.organization_wallet_balance)} cr.`;
      setBanner(msg);
      await loadPurchases();
      await loadPackages();
    } catch (err) {
      setError(extractApiError(err));
    }
  };

  return (
    <div className="space-y-6">
      <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div>
          <h1 className="text-2xl font-bold text-white">Packages &amp; Stripe Billing</h1>
          <p className="text-sm text-slate-400">
            Manage credit bundles, launch Stripe Checkout (test mode), and verify idempotent webhook fulfillment.
          </p>
        </div>
        {hasPermission('packages.manage') && (
          <button
            type="button"
            onClick={openCreatePkg}
            className="inline-flex items-center gap-2 rounded-lg bg-indigo-600 hover:bg-indigo-500 px-3.5 py-2 text-xs font-semibold text-white"
          >
            <Plus className="h-3.5 w-3.5" /> New Credit Package
          </button>
        )}
      </div>

      {banner && (
        <div className="rounded-lg border border-emerald-500/40 bg-emerald-500/10 px-4 py-3 text-xs text-emerald-200 flex items-start gap-2">
          <CheckCircle2 className="h-4 w-4 shrink-0 mt-0.5 text-emerald-400" />
          <span>{banner}</span>
        </div>
      )}
      {error && (
        <div className="rounded-lg border border-rose-500/40 bg-rose-500/10 px-4 py-2.5 text-xs text-rose-300">
          {error}
        </div>
      )}

      <div className="flex gap-2 border-b border-slate-800">
        <button
          type="button"
          onClick={() => setTab('packages')}
          className={`px-4 py-2.5 text-xs font-semibold border-b-2 ${
            tab === 'packages' ? 'border-indigo-500 text-indigo-300' : 'border-transparent text-slate-400'
          }`}
        >
          Credit Packages ({packages.length})
        </button>
        <button
          type="button"
          onClick={() => setTab('history')}
          className={`px-4 py-2.5 text-xs font-semibold border-b-2 ${
            tab === 'history' ? 'border-indigo-500 text-indigo-300' : 'border-transparent text-slate-400'
          }`}
        >
          Purchase History ({formatNumber(purchases?.total ?? 0)})
        </button>
      </div>

      {tab === 'packages' && (
        <div className="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4">
          {packages.map((pkg) => (
            <div
              key={pkg.id}
              className="rounded-xl border border-slate-800 bg-slate-900/80 p-5 flex flex-col justify-between gap-4"
            >
              <div>
                <div className="flex items-start justify-between gap-2">
                  <div>
                    <h3 className="text-base font-bold text-white">{pkg.name}</h3>
                    <p className="text-xs text-slate-400 mt-1">{pkg.description}</p>
                  </div>
                  <StatusBadge status={pkg.status} />
                </div>
                <div className="mt-4 flex items-baseline gap-2">
                  <span className="text-2xl font-bold text-white">{formatCents(pkg.price_cents)}</span>
                  <span className="text-xs text-emerald-300 font-mono">
                    &rarr; {formatNumber(pkg.credits_given)} credits
                  </span>
                </div>
                <div className="mt-2 text-[11px] text-slate-400">
                  {pkg.purchases_count ?? 0} purchases · Completed rev: {formatCents(pkg.completed_revenue_cents)}
                </div>
              </div>

              <div className="flex items-center justify-between pt-3 border-t border-slate-800">
                {hasPermission('payments.checkout') && pkg.status === 'active' ? (
                  <button
                    type="button"
                    onClick={() => openCheckout(pkg)}
                    className="inline-flex items-center gap-1.5 rounded-lg bg-emerald-600/90 hover:bg-emerald-500 px-3 py-1.5 text-xs font-semibold text-white"
                  >
                    <ShoppingCart className="h-3.5 w-3.5" /> Buy via Stripe
                  </button>
                ) : (
                  <span className="text-[11px] text-slate-500">Inactive</span>
                )}
                {hasPermission('packages.manage') && (
                  <div className="flex items-center gap-1.5">
                    <button
                      type="button"
                      onClick={() => openEditPkg(pkg)}
                      className="rounded-md border border-slate-700 p-1.5 text-slate-300 hover:bg-slate-800"
                    >
                      <Edit3 className="h-3.5 w-3.5" />
                    </button>
                    <button
                      type="button"
                      onClick={() => handleDeletePkg(pkg)}
                      className="rounded-md border border-slate-700 p-1.5 text-rose-400 hover:bg-slate-800"
                    >
                      <Trash2 className="h-3.5 w-3.5" />
                    </button>
                  </div>
                )}
              </div>
            </div>
          ))}
        </div>
      )}

      {tab === 'history' && (
        <div className="space-y-3">
          <div className="flex items-center gap-3">
            <select
              value={statusFilter}
              onChange={(e) => {
                setStatusFilter(e.target.value);
                setPage(1);
              }}
              className="rounded-lg border border-slate-700 bg-slate-900 px-3 py-2 text-xs text-white"
            >
              <option value="">All Statuses</option>
              <option value="pending">Pending</option>
              <option value="completed">Completed</option>
              <option value="failed">Failed</option>
            </select>
          </div>

          <div className="rounded-xl border border-slate-800 bg-slate-900/80 overflow-hidden">
            <div className="overflow-x-auto">
              <table className="w-full text-left text-xs">
                <thead className="bg-slate-950/70 text-slate-400 uppercase border-b border-slate-800">
                  <tr>
                    <th className="px-4 py-3">Organization</th>
                    <th className="px-4 py-3">Package</th>
                    <th className="px-4 py-3 text-right">Amount</th>
                    <th className="px-4 py-3 text-right">Credits</th>
                    <th className="px-4 py-3">Stripe Session</th>
                    <th className="px-4 py-3">Status</th>
                    <th className="px-4 py-3 text-right">Test Mode Webhook</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-slate-800/70">
                  {purchases?.data.map((p) => (
                    <tr key={p.id} className="hover:bg-slate-800/30">
                      <td className="px-4 py-3 font-medium text-white">{p.organization?.name}</td>
                      <td className="px-4 py-3 text-slate-300">{p.package?.name}</td>
                      <td className="px-4 py-3 text-right font-mono text-slate-200">{formatCents(p.amount_cents)}</td>
                      <td className="px-4 py-3 text-right font-mono text-emerald-300">+{formatNumber(p.credits_given)}</td>
                      <td className="px-4 py-3 font-mono text-[11px] text-slate-400">{p.stripe_session_id}</td>
                      <td className="px-4 py-3">
                        <StatusBadge status={p.status} />
                      </td>
                      <td className="px-4 py-3 text-right">
                        {hasPermission('payments.checkout') && (
                          <div className="inline-flex items-center gap-1.5">
                            <button
                              type="button"
                              onClick={() => handleSimulateWebhook(p.id, false)}
                              className="inline-flex items-center gap-1 rounded border border-slate-700 bg-slate-800 px-2 py-1 text-[11px] text-sky-300 hover:bg-slate-700"
                              title="Deliver signed Stripe webhook once"
                            >
                              <Zap className="h-3 w-3" /> Deliver 1x
                            </button>
                            <button
                              type="button"
                              onClick={() => handleSimulateWebhook(p.id, true)}
                              className="inline-flex items-center gap-1 rounded border border-indigo-500/40 bg-indigo-500/10 px-2 py-1 text-[11px] text-indigo-300 hover:bg-indigo-500/20"
                              title="Deliver identical Stripe event twice to prove idempotency"
                            >
                              <Repeat className="h-3 w-3" /> Test 2x Idempotency
                            </button>
                          </div>
                        )}
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
            {purchases && (
              <Pagination
                currentPage={purchases.current_page}
                lastPage={purchases.last_page}
                total={purchases.total}
                from={purchases.from}
                to={purchases.to}
                onPageChange={setPage}
              />
            )}
          </div>
        </div>
      )}

      {/* Package CRUD Modal */}
      <Modal
        open={pkgModalOpen}
        title={editingPkg ? `Edit ${editingPkg.name}` : 'Create Credit Package'}
        onClose={() => setPkgModalOpen(false)}
      >
        <form onSubmit={handleSavePkg} className="space-y-4 text-xs">
          <div>
            <label className="block text-slate-300 mb-1">Package Name</label>
            <input
              type="text"
              required
              value={pkgForm.name}
              onChange={(e) => setPkgForm({ ...pkgForm, name: e.target.value })}
              className="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-white"
            />
          </div>
          <div className="grid grid-cols-2 gap-3">
            <div>
              <label className="block text-slate-300 mb-1">Price (USD)</label>
              <input
                type="number"
                step="0.01"
                min="1"
                required
                value={pkgForm.price_dollars}
                onChange={(e) => setPkgForm({ ...pkgForm, price_dollars: e.target.value })}
                className="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-white"
              />
            </div>
            <div>
              <label className="block text-slate-300 mb-1">Credits Given</label>
              <input
                type="number"
                min="1"
                required
                value={pkgForm.credits_given}
                onChange={(e) => setPkgForm({ ...pkgForm, credits_given: Number(e.target.value) })}
                className="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-white"
              />
            </div>
          </div>
          <div className="grid grid-cols-2 gap-3">
            <div>
              <label className="block text-slate-300 mb-1">Status</label>
              <select
                value={pkgForm.status}
                onChange={(e) => setPkgForm({ ...pkgForm, status: e.target.value as 'active' | 'inactive' })}
                className="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-white"
              >
                <option value="active">Active</option>
                <option value="inactive">Inactive</option>
              </select>
            </div>
            <div>
              <label className="block text-slate-300 mb-1">Sort Order</label>
              <input
                type="number"
                min="0"
                value={pkgForm.sort_order}
                onChange={(e) => setPkgForm({ ...pkgForm, sort_order: Number(e.target.value) })}
                className="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-white"
              />
            </div>
          </div>
          <div>
            <label className="block text-slate-300 mb-1">Description</label>
            <textarea
              rows={2}
              value={pkgForm.description}
              onChange={(e) => setPkgForm({ ...pkgForm, description: e.target.value })}
              className="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-white"
            />
          </div>
          <div className="flex justify-end gap-2">
            <button type="button" onClick={() => setPkgModalOpen(false)} className="rounded-lg border border-slate-700 px-4 py-2 text-slate-300">
              Cancel
            </button>
            <button type="submit" className="rounded-lg bg-indigo-600 hover:bg-indigo-500 px-4 py-2 font-semibold text-white">
              Save Package
            </button>
          </div>
        </form>
      </Modal>

      {/* Stripe Checkout Modal */}
      <Modal
        open={checkoutModalOpen}
        title="Initiate Stripe Test Checkout"
        onClose={() => setCheckoutModalOpen(false)}
      >
        {!checkoutResult ? (
          <form onSubmit={handleCreateCheckout} className="space-y-4 text-xs">
            <div>
              <label className="block text-slate-300 mb-1">Select Organization</label>
              <select
                required
                value={checkoutOrgId}
                onChange={(e) => setCheckoutOrgId(e.target.value)}
                className="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-white"
              >
                {orgs.map((o) => (
                  <option key={o.id} value={o.id}>
                    {o.name} (Wallet: {formatNumber(o.wallet_balance_credits)} cr)
                  </option>
                ))}
              </select>
            </div>
            <div>
              <label className="block text-slate-300 mb-1">Package</label>
              <select
                required
                value={checkoutPkgId}
                onChange={(e) => setCheckoutPkgId(e.target.value)}
                className="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-white"
              >
                {packages
                  .filter((p) => p.status === 'active')
                  .map((p) => (
                    <option key={p.id} value={p.id}>
                      {p.name} — {formatCents(p.price_cents)} ({formatNumber(p.credits_given)} credits)
                    </option>
                  ))}
              </select>
            </div>
            <div className="flex justify-end gap-2">
              <button type="button" onClick={() => setCheckoutModalOpen(false)} className="rounded-lg border border-slate-700 px-4 py-2 text-slate-300">
                Cancel
              </button>
              <button type="submit" className="inline-flex items-center gap-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-500 px-4 py-2 font-semibold text-white">
                <CreditCard className="h-3.5 w-3.5" /> Create Checkout Session
              </button>
            </div>
          </form>
        ) : (
          <div className="space-y-4 text-xs">
            <div className="rounded-lg border border-slate-700 bg-slate-950 p-3 space-y-1">
              <div className="text-slate-400">Session ID</div>
              <div className="font-mono text-white break-all">{checkoutResult.purchase.stripe_session_id}</div>
            </div>
            {checkoutResult.checkout_url.startsWith('https://checkout.stripe.com') && (
              <a
                href={checkoutResult.checkout_url}
                target="_blank"
                rel="noreferrer"
                className="block text-center rounded-lg bg-indigo-600 hover:bg-indigo-500 py-2.5 font-semibold text-white"
              >
                Open Real Stripe Checkout Page &rarr;
              </a>
            )}
            <div className="rounded-lg border border-indigo-500/30 bg-indigo-950/30 p-3 space-y-2">
              <div className="font-semibold text-indigo-200">Test Webhook Fulfillment &amp; Idempotency</div>
              <p className="text-slate-400">
                Deliver a genuinely HMAC-SHA256 signed <code className="text-indigo-300">checkout.session.completed</code> webhook twice to verify the wallet is credited exactly once.
              </p>
              <div className="flex flex-wrap gap-2">
                <button
                  type="button"
                  onClick={async () => {
                    await handleSimulateWebhook(checkoutResult.purchase.id, true);
                    setCheckoutModalOpen(false);
                    setTab('history');
                  }}
                  className="rounded-lg bg-emerald-600 hover:bg-emerald-500 px-3 py-2 font-semibold text-white"
                >
                  Deliver Webhook Twice &amp; Verify
                </button>
                <button
                  type="button"
                  onClick={() => {
                    setCheckoutModalOpen(false);
                    setTab('history');
                  }}
                  className="rounded-lg border border-slate-700 px-3 py-2 text-slate-300"
                >
                  Close
                </button>
              </div>
            </div>
          </div>
        )}
      </Modal>
    </div>
  );
}

