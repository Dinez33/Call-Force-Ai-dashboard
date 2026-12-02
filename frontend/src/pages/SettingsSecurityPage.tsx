import React, { useCallback, useEffect, useState } from 'react';
import { CheckCircle2, KeyRound, Lock, ShieldCheck } from 'lucide-react';
import { api } from '../api/client';
import { useAuth } from '../context/AuthContext';
import { extractApiError } from '../components/UiPrimitives';
import type { GatewayConfig } from '../types';

export function SettingsSecurityPage() {
  const { user, hasPermission, refreshUser } = useAuth();
  const [gateway, setGateway] = useState<GatewayConfig | null>(null);
  const [pubKey, setPubKey] = useState('');
  const [secKey, setSecKey] = useState('');
  const [whSecret, setWhSecret] = useState('');
  const [isTestMode, setIsTestMode] = useState(true);
  const [isActive, setIsActive] = useState(true);

  // 2FA state
  const [setupData, setSetupData] = useState<{ secret: string; otpauth_uri: string; recovery_codes: string[] } | null>(null);
  const [confirmCode, setConfirmCode] = useState('');
  const [disablePassword, setDisablePassword] = useState('');

  const [banner, setBanner] = useState<string | null>(null);
  const [error, setError] = useState<string | null>(null);

  const loadGateway = useCallback(async () => {
    try {
      const res = await api.get<{ gateway: GatewayConfig }>('/payments/gateway-config');
      setGateway(res.data.gateway);
      setIsTestMode(res.data.gateway.is_test_mode);
      setIsActive(res.data.gateway.is_active);
    } catch {
      // Non-authorized roles shouldn't crash page
    }
  }, []);

  useEffect(() => {
    loadGateway();
  }, [loadGateway]);

  const handleSaveGateway = async (e: React.FormEvent) => {
    e.preventDefault();
    setError(null);
    setBanner(null);
    try {
      const res = await api.put('/payments/gateway-config', {
        is_test_mode: isTestMode,
        is_active: isActive,
        publishable_key: pubKey || undefined,
        secret_key: secKey || undefined,
        webhook_secret: whSecret || undefined,
      });
      setGateway(res.data.gateway);
      setPubKey('');
      setSecKey('');
      setWhSecret('');
      setBanner('Stripe gateway keys encrypted and saved. Full keys are never returned by the API.');
    } catch (err) {
      setError(extractApiError(err, 'Failed to save gateway keys.'));
    }
  };

  const handleStart2fa = async () => {
    setError(null);
    setBanner(null);
    try {
      const res = await api.post('/auth/2fa/setup');
      setSetupData(res.data);
    } catch (err) {
      setError(extractApiError(err));
    }
  };

  const handleConfirm2fa = async (e: React.FormEvent) => {
    e.preventDefault();
    setError(null);
    try {
      await api.post('/auth/2fa/confirm', { code: confirmCode });
      setSetupData(null);
      setConfirmCode('');
      setBanner('Two-factor authentication is now enabled for your account.');
      await refreshUser();
    } catch (err) {
      setError(extractApiError(err));
    }
  };

  const handleDisable2fa = async (e: React.FormEvent) => {
    e.preventDefault();
    setError(null);
    try {
      await api.post('/auth/2fa/disable', { password: disablePassword });
      setDisablePassword('');
      setBanner('Two-factor authentication disabled.');
      await refreshUser();
    } catch (err) {
      setError(extractApiError(err));
    }
  };

  return (
    <div className="space-y-6">
      <div>
        <h1 className="text-2xl font-bold text-white">Payment Gateway &amp; Account Security</h1>
        <p className="text-sm text-slate-400">
          Encrypted Stripe credentials (masked on read) and RFC 6238 TOTP two-factor authentication.
        </p>
      </div>

      {banner && (
        <div className="rounded-lg border border-emerald-500/40 bg-emerald-500/10 px-4 py-3 text-xs text-emerald-200 flex items-center gap-2">
          <CheckCircle2 className="h-4 w-4 text-emerald-400" /> {banner}
        </div>
      )}
      {error && (
        <div className="rounded-lg border border-rose-500/40 bg-rose-500/10 px-4 py-2.5 text-xs text-rose-300">
          {error}
        </div>
      )}

      <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
        {/* Stripe Gateway Keys */}
        <div className="rounded-xl border border-slate-800 bg-slate-900/80 p-6 space-y-4">
          <div className="flex items-center gap-2 text-white font-semibold">
            <Lock className="h-4 w-4 text-indigo-400" /> Stripe Gateway Configuration (Encrypted)
          </div>

          {gateway && (
            <div className="rounded-lg border border-slate-800 bg-slate-950/70 p-3.5 text-xs space-y-1.5 font-mono">
              <div className="flex justify-between">
                <span className="text-slate-400">Publishable Key:</span>
                <span className="text-slate-200">{gateway.publishable_key_masked ?? 'Not set'}</span>
              </div>
              <div className="flex justify-between">
                <span className="text-slate-400">Secret Key:</span>
                <span className="text-emerald-300">{gateway.secret_key_masked ?? 'Not set'}</span>
              </div>
              <div className="flex justify-between">
                <span className="text-slate-400">Webhook Secret:</span>
                <span className="text-sky-300">{gateway.webhook_secret_masked ?? 'Not set'}</span>
              </div>
            </div>
          )}

          {hasPermission('payments.manage_keys') ? (
            <form onSubmit={handleSaveGateway} className="space-y-3 text-xs">
              <div className="flex gap-6">
                <label className="inline-flex items-center gap-2 text-slate-200">
                  <input type="checkbox" checked={isTestMode} onChange={(e) => setIsTestMode(e.target.checked)} />
                  Stripe Test Mode
                </label>
                <label className="inline-flex items-center gap-2 text-slate-200">
                  <input type="checkbox" checked={isActive} onChange={(e) => setIsActive(e.target.checked)} />
                  Gateway Active
                </label>
              </div>
              <div>
                <label className="block text-slate-300 mb-1">Rotate Publishable Key (leave blank to keep)</label>
                <input
                  type="text"
                  placeholder="pk_test_..."
                  value={pubKey}
                  onChange={(e) => setPubKey(e.target.value)}
                  className="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-white font-mono"
                />
              </div>
              <div>
                <label className="block text-slate-300 mb-1">Rotate Secret Key (leave blank to keep)</label>
                <input
                  type="password"
                  placeholder="sk_test_..."
                  value={secKey}
                  onChange={(e) => setSecKey(e.target.value)}
                  className="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-white font-mono"
                />
              </div>
              <div>
                <label className="block text-slate-300 mb-1">Rotate Webhook Signing Secret (leave blank to keep)</label>
                <input
                  type="password"
                  placeholder="whsec_..."
                  value={whSecret}
                  onChange={(e) => setWhSecret(e.target.value)}
                  className="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-white font-mono"
                />
              </div>
              <button
                type="submit"
                className="rounded-lg bg-indigo-600 hover:bg-indigo-500 px-4 py-2 font-semibold text-white"
              >
                Encrypt &amp; Save Keys
              </button>
            </form>
          ) : (
            <p className="text-xs text-slate-400">
              Only <strong>Super Admin</strong> staff can rotate encrypted Stripe gateway keys.
            </p>
          )}
        </div>

        {/* Admin 2FA (Bonus) */}
        <div className="rounded-xl border border-slate-800 bg-slate-900/80 p-6 space-y-4">
          <div className="flex items-center justify-between">
            <div className="flex items-center gap-2 text-white font-semibold">
              <ShieldCheck className="h-4 w-4 text-emerald-400" /> Staff Two-Factor Authentication (TOTP)
            </div>
            <span
              className={`rounded-full px-2.5 py-0.5 text-[11px] font-semibold ${
                user?.two_factor_enabled
                  ? 'bg-emerald-500/15 text-emerald-300'
                  : 'bg-slate-800 text-slate-400'
              }`}
            >
              {user?.two_factor_enabled ? 'Enabled' : 'Disabled'}
            </span>
          </div>

          {!user?.two_factor_enabled && !setupData && (
            <div className="space-y-3 text-xs text-slate-300">
              <p>
                Protect your staff account with an authenticator app (Google Authenticator, 1Password, or Authy).
              </p>
              <button
                type="button"
                onClick={handleStart2fa}
                className="inline-flex items-center gap-2 rounded-lg bg-emerald-600 hover:bg-emerald-500 px-4 py-2 font-semibold text-white"
              >
                <KeyRound className="h-3.5 w-3.5" /> Enable 2FA
              </button>
            </div>
          )}

          {setupData && (
            <form onSubmit={handleConfirm2fa} className="space-y-3 text-xs">
              <div className="rounded-lg border border-slate-700 bg-slate-950 p-3 space-y-2">
                <div className="text-slate-400">1. Add this Base32 secret or URI to your authenticator app:</div>
                <div className="font-mono text-indigo-300 break-all">{setupData.secret}</div>
                <div className="text-[11px] font-mono text-slate-500 break-all">{setupData.otpauth_uri}</div>
                <div className="pt-2 text-slate-400">Recovery Codes (save safely):</div>
                <div className="grid grid-cols-2 gap-1 font-mono text-[11px] text-amber-300">
                  {setupData.recovery_codes.map((c) => (
                    <span key={c}>{c}</span>
                  ))}
                </div>
              </div>
              <div>
                <label className="block text-slate-300 mb-1">2. Enter 6-digit code to confirm</label>
                <input
                  type="text"
                  required
                  placeholder="123456"
                  value={confirmCode}
                  onChange={(e) => setConfirmCode(e.target.value)}
                  className="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-white font-mono"
                />
              </div>
              <div className="flex gap-2">
                <button type="submit" className="rounded-lg bg-emerald-600 hover:bg-emerald-500 px-4 py-2 font-semibold text-white">
                  Verify &amp; Activate 2FA
                </button>
                <button type="button" onClick={() => setSetupData(null)} className="rounded-lg border border-slate-700 px-3 py-2 text-slate-300">
                  Cancel
                </button>
              </div>
            </form>
          )}

          {user?.two_factor_enabled && (
            <form onSubmit={handleDisable2fa} className="space-y-3 text-xs">
              <p className="text-slate-300">
                Your account requires a 6-digit TOTP code on sign-in. Enter your password to disable 2FA.
              </p>
              <input
                type="password"
                required
                placeholder="Confirm password to disable 2FA"
                value={disablePassword}
                onChange={(e) => setDisablePassword(e.target.value)}
                className="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-white"
              />
              <button
                type="submit"
                className="rounded-lg border border-rose-500/40 bg-rose-500/10 hover:bg-rose-500/20 px-4 py-2 font-semibold text-rose-300"
              >
                Disable 2FA
              </button>
            </form>
          )}
        </div>
      </div>
    </div>
  );
}

