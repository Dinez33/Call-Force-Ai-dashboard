import React, { useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { KeyRound, Lock, ShieldCheck } from 'lucide-react';
import { useAuth } from '../context/AuthContext';
import { extractApiError } from '../components/UiPrimitives';

const DEMO_ACCOUNTS = [
  { label: 'Super Admin', email: 'superadmin@callforce.demo', roleDesc: 'Full access, gateway keys, bulk delete, audit logs' },
  { label: 'Finance', email: 'finance@callforce.demo', roleDesc: 'P&L ledger, org margins, CSV exports, packages' },
  { label: 'Support', email: 'support@callforce.demo', roleDesc: 'Orgs, AI agents, outbound campaigns (no finance)' },
];

export function LoginPage() {
  const { login, verifyTwoFactor } = useAuth();
  const navigate = useNavigate();

  const [email, setEmail] = useState('superadmin@callforce.demo');
  const [password, setPassword] = useState('Password123!');
  const [challengeToken, setChallengeToken] = useState<string | null>(null);
  const [totpCode, setTotpCode] = useState('');
  const [error, setError] = useState<string | null>(null);
  const [submitting, setSubmitting] = useState(false);

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    setError(null);
    setSubmitting(true);
    try {
      if (challengeToken) {
        await verifyTwoFactor(challengeToken, totpCode);
        navigate('/');
      } else {
        const res = await login(email, password);
        if (res.requiresTwoFactor && res.challengeToken) {
          setChallengeToken(res.challengeToken);
        } else {
          navigate('/');
        }
      }
    } catch (err) {
      setError(extractApiError(err, 'Authentication failed.'));
    } finally {
      setSubmitting(false);
    }
  };

  return (
    <div className="min-h-screen bg-slate-950 flex items-center justify-center p-4">
      <div className="w-full max-w-md space-y-6">
        <div className="text-center">
          <div className="mx-auto h-12 w-12 rounded-2xl bg-gradient-to-br from-indigo-500 to-cyan-500 flex items-center justify-center text-lg font-bold text-white shadow-xl shadow-indigo-500/25">
            CF
          </div>
          <h1 className="mt-4 text-2xl font-bold tracking-tight text-white">Call Force AI</h1>
          <p className="mt-1 text-sm text-slate-400">Staff Operations &amp; Super-Admin Console</p>
        </div>

        <form
          onSubmit={handleSubmit}
          className="rounded-2xl border border-slate-800 bg-slate-900/90 p-6 shadow-2xl space-y-4"
        >
          {error && (
            <div className="rounded-lg border border-rose-500/40 bg-rose-500/10 px-3.5 py-2.5 text-xs text-rose-300">
              {error}
            </div>
          )}

          {!challengeToken ? (
            <>
              <div>
                <label className="block text-xs font-medium text-slate-300 mb-1.5">Staff Email</label>
                <input
                  type="email"
                  required
                  value={email}
                  onChange={(e) => setEmail(e.target.value)}
                  className="w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-white focus:border-indigo-500 focus:outline-none"
                />
              </div>
              <div>
                <label className="block text-xs font-medium text-slate-300 mb-1.5">Password</label>
                <div className="relative">
                  <Lock className="h-4 w-4 text-slate-500 absolute left-3 top-3" />
                  <input
                    type="password"
                    required
                    value={password}
                    onChange={(e) => setPassword(e.target.value)}
                    className="w-full rounded-lg border border-slate-700 bg-slate-950 pl-9 pr-3.5 py-2.5 text-sm text-white focus:border-indigo-500 focus:outline-none"
                  />
                </div>
              </div>
            </>
          ) : (
            <div className="space-y-3">
              <div className="flex items-center gap-2 text-indigo-300 text-sm font-medium">
                <ShieldCheck className="h-4 w-4" /> Two-Factor Authentication Required
              </div>
              <p className="text-xs text-slate-400">
                Enter the 6-digit TOTP code from your authenticator app or a recovery code.
              </p>
              <div className="relative">
                <KeyRound className="h-4 w-4 text-slate-500 absolute left-3 top-3" />
                <input
                  type="text"
                  required
                  autoFocus
                  placeholder="123456"
                  value={totpCode}
                  onChange={(e) => setTotpCode(e.target.value)}
                  className="w-full rounded-lg border border-slate-700 bg-slate-950 pl-9 pr-3.5 py-2.5 text-sm text-white tracking-widest focus:border-indigo-500 focus:outline-none"
                />
              </div>
              <button
                type="button"
                onClick={() => {
                  setChallengeToken(null);
                  setTotpCode('');
                }}
                className="text-xs text-slate-400 hover:text-slate-200"
              >
                &larr; Back to password sign-in
              </button>
            </div>
          )}

          <button
            type="submit"
            disabled={submitting}
            className="w-full rounded-lg bg-indigo-600 hover:bg-indigo-500 py-2.5 text-sm font-semibold text-white transition-colors disabled:opacity-50"
          >
            {submitting ? 'Authenticating...' : challengeToken ? 'Verify 2FA Code' : 'Sign In'}
          </button>
        </form>

        <div className="rounded-2xl border border-slate-800/80 bg-slate-900/50 p-4 space-y-2.5">
          <div className="text-xs font-semibold uppercase tracking-wider text-slate-400">
            Demo Staff Accounts (Password: <code className="text-indigo-300">Password123!</code>)
          </div>
          <div className="grid gap-2">
            {DEMO_ACCOUNTS.map((acc) => (
              <button
                key={acc.email}
                type="button"
                onClick={() => {
                  setChallengeToken(null);
                  setEmail(acc.email);
                  setPassword('Password123!');
                }}
                className="text-left rounded-lg border border-slate-800 bg-slate-950/70 hover:border-indigo-500/50 px-3 py-2 transition-colors"
              >
                <div className="flex items-center justify-between">
                  <span className="text-xs font-semibold text-white">{acc.label}</span>
                  <span className="text-[11px] font-mono text-indigo-300">{acc.email}</span>
                </div>
                <p className="text-[11px] text-slate-400 mt-0.5">{acc.roleDesc}</p>
              </button>
            ))}
          </div>
        </div>
      </div>
    </div>
  );
}

