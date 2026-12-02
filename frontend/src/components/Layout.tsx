import React, { useState } from 'react';
import { NavLink, Outlet } from 'react-router-dom';
import {
  Activity,
  Bot,
  Building2,
  CreditCard,
  DollarSign,
  LayoutDashboard,
  LogOut,
  Menu,
  PhoneOutgoing,
  ShieldCheck,
  X,
} from 'lucide-react';
import { useAuth } from '../context/AuthContext';
import { StatusBadge } from './UiPrimitives';

interface NavItem {
  to: string;
  label: string;
  icon: React.ReactNode;
  permission?: string;
}

export function Layout() {
  const { user, logout, hasPermission } = useAuth();
  const [sidebarOpen, setSidebarOpen] = useState(false);

  const navItems: NavItem[] = [
    { to: '/', label: 'Dashboard', icon: <LayoutDashboard className="h-4 w-4" />, permission: 'dashboard.view' },
    { to: '/organizations', label: 'Organizations', icon: <Building2 className="h-4 w-4" />, permission: 'organizations.view' },
    { to: '/agents', label: 'AI Voice Agents', icon: <Bot className="h-4 w-4" />, permission: 'agents.view' },
    { to: '/packages', label: 'Packages & Billing', icon: <CreditCard className="h-4 w-4" />, permission: 'packages.view' },
    { to: '/finance', label: 'Finance & P&L', icon: <DollarSign className="h-4 w-4" />, permission: 'finance.view' },
    { to: '/campaigns', label: 'Campaigns', icon: <PhoneOutgoing className="h-4 w-4" />, permission: 'campaigns.view' },
    { to: '/audit-logs', label: 'Audit Logs', icon: <Activity className="h-4 w-4" />, permission: 'audit_logs.view' },
    { to: '/security', label: 'Gateway & 2FA', icon: <ShieldCheck className="h-4 w-4" /> },
  ];

  const visibleNav = navItems.filter((item) => !item.permission || hasPermission(item.permission));

  return (
    <div className="min-h-screen bg-slate-950 text-slate-100 flex">
      {/* Mobile backdrop */}
      {sidebarOpen && (
        <div
          className="fixed inset-0 z-30 bg-black/60 lg:hidden"
          onClick={() => setSidebarOpen(false)}
        />
      )}

      {/* Sidebar */}
      <aside
        className={`fixed inset-y-0 left-0 z-40 w-64 border-r border-slate-800/80 bg-slate-900/95 backdrop-blur-md flex flex-col transition-transform duration-200 lg:static lg:translate-x-0 ${
          sidebarOpen ? 'translate-x-0' : '-translate-x-full'
        }`}
      >
        <div className="flex items-center justify-between px-5 py-5 border-b border-slate-800/80">
          <div className="flex items-center gap-2.5">
            <div className="h-9 w-9 rounded-xl bg-gradient-to-br from-indigo-500 to-cyan-500 flex items-center justify-center font-bold text-white shadow-lg shadow-indigo-500/20">
              CF
            </div>
            <div>
              <div className="text-sm font-bold tracking-tight text-white">Call Force AI</div>
              <div className="text-[11px] text-slate-400">Staff Super-Admin</div>
            </div>
          </div>
          <button
            type="button"
            className="lg:hidden text-slate-400 hover:text-white"
            onClick={() => setSidebarOpen(false)}
          >
            <X className="h-5 w-5" />
          </button>
        </div>

        <nav className="flex-1 px-3 py-4 space-y-1 overflow-y-auto">
          {visibleNav.map((item) => (
            <NavLink
              key={item.to}
              to={item.to}
              end={item.to === '/'}
              onClick={() => setSidebarOpen(false)}
              className={({ isActive }) =>
                `flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-medium transition-colors ${
                  isActive
                    ? 'bg-indigo-600/20 text-indigo-300 border border-indigo-500/30'
                    : 'text-slate-400 hover:bg-slate-800/70 hover:text-slate-100 border border-transparent'
                }`
              }
            >
              {item.icon}
              <span>{item.label}</span>
            </NavLink>
          ))}
        </nav>

        <div className="p-4 border-t border-slate-800/80 space-y-3">
          <div className="rounded-xl bg-slate-800/50 border border-slate-700/50 p-3">
            <div className="flex items-center justify-between gap-2">
              <div className="truncate text-xs font-semibold text-white">{user?.name}</div>
              {user?.role && <StatusBadge status={user.role} label={user.role_label} />}
            </div>
            <div className="truncate text-[11px] text-slate-400 mt-1">{user?.email}</div>
            <div className="mt-2 flex items-center justify-between text-[11px]">
              <span className={user?.two_factor_enabled ? 'text-emerald-400' : 'text-slate-500'}>
                {user?.two_factor_enabled ? '2FA Protected' : '2FA Off'}
              </span>
              <button
                type="button"
                onClick={logout}
                className="inline-flex items-center gap-1 text-rose-400 hover:text-rose-300 font-medium"
              >
                <LogOut className="h-3 w-3" /> Sign out
              </button>
            </div>
          </div>
        </div>
      </aside>

      {/* Main Content */}
      <div className="flex-1 flex flex-col min-w-0">
        <header className="sticky top-0 z-20 h-14 border-b border-slate-800/80 bg-slate-950/85 backdrop-blur-md px-4 lg:px-8 flex items-center justify-between">
          <button
            type="button"
            onClick={() => setSidebarOpen(true)}
            className="lg:hidden rounded-lg border border-slate-800 p-2 text-slate-300 hover:bg-slate-800"
          >
            <Menu className="h-4 w-4" />
          </button>
          <div className="text-xs text-slate-400 hidden sm:block">
            Internal Voice Operations &amp; Margin Control Plane
          </div>
          <div className="flex items-center gap-3 text-xs">
            <span className="inline-flex items-center gap-1.5 rounded-full border border-emerald-500/30 bg-emerald-500/10 px-2.5 py-1 text-emerald-300">
              <span className="h-1.5 w-1.5 rounded-full bg-emerald-400 animate-pulse" />
              Stripe Test Mode
            </span>
          </div>
        </header>

        <main className="flex-1 p-4 lg:p-8 max-w-7xl w-full mx-auto">
          <Outlet />
        </main>
      </div>
    </div>
  );
}

