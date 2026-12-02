import React, { createContext, useCallback, useContext, useEffect, useState } from 'react';
import { api } from '../api/client';
import type { StaffUser } from '../types';

interface LoginResult {
  requiresTwoFactor?: boolean;
  challengeToken?: string;
}

interface AuthContextValue {
  user: StaffUser | null;
  loading: boolean;
  login: (email: string, password: string) => Promise<LoginResult>;
  verifyTwoFactor: (challengeToken: string, code: string) => Promise<void>;
  logout: () => Promise<void>;
  refreshUser: () => Promise<void>;
  hasPermission: (permission: string) => boolean;
}

const AuthContext = createContext<AuthContextValue | null>(null);

export function AuthProvider({ children }: { children: React.ReactNode }) {
  const [user, setUser] = useState<StaffUser | null>(null);
  const [loading, setLoading] = useState<boolean>(true);

  const refreshUser = useCallback(async () => {
    const token = localStorage.getItem('callforce_token');
    if (!token) {
      setUser(null);
      setLoading(false);
      return;
    }
    try {
      const res = await api.get<{ user: StaffUser }>('/auth/me');
      setUser(res.data.user);
    } catch {
      localStorage.removeItem('callforce_token');
      setUser(null);
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    refreshUser();
    const handleUnauthorized = () => {
      setUser(null);
    };
    window.addEventListener('callforce:unauthorized', handleUnauthorized);
    return () => window.removeEventListener('callforce:unauthorized', handleUnauthorized);
  }, [refreshUser]);

  const login = async (email: string, password: string): Promise<LoginResult> => {
    const res = await api.post('/auth/login', { email, password });
    if (res.data.requires_two_factor) {
      return {
        requiresTwoFactor: true,
        challengeToken: res.data.challenge_token,
      };
    }
    localStorage.setItem('callforce_token', res.data.token);
    setUser(res.data.user);
    return {};
  };

  const verifyTwoFactor = async (challengeToken: string, code: string): Promise<void> => {
    const res = await api.post('/auth/verify-2fa', {
      challenge_token: challengeToken,
      code,
    });
    localStorage.setItem('callforce_token', res.data.token);
    setUser(res.data.user);
  };

  const logout = async (): Promise<void> => {
    try {
      await api.post('/auth/logout');
    } catch {
      // Ignore network errors on logout
    } finally {
      localStorage.removeItem('callforce_token');
      setUser(null);
    }
  };

  const hasPermission = useCallback(
    (permission: string): boolean => {
      return Boolean(user?.permissions.includes(permission));
    },
    [user],
  );

  return (
    <AuthContext.Provider value={{ user, loading, login, verifyTwoFactor, logout, refreshUser, hasPermission }}>
      {children}
    </AuthContext.Provider>
  );
}

export function useAuth(): AuthContextValue {
  const ctx = useContext(AuthContext);
  if (!ctx) {
    throw new Error('useAuth must be used within AuthProvider');
  }
  return ctx;
}

