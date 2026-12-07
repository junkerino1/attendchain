import React, { createContext, useCallback, useContext, useEffect, useState } from 'react';
import { api } from '../services/api';
import {
  AUTH_CHANGED, AUTH_USER_KEY, TOKEN_KEY, EXPIRES_KEY,
  clearSession, getSessionExpiry, readSession, saveSession,
} from '../services/session';
import type { SessionUser } from '../services/session';
export type { SessionUser } from '../services/session';

interface AuthContextType {
  user: SessionUser | null;
  isGoogleConfigured: boolean;
  completeGoogleSignIn: (credential: string) => Promise<SessionUser>;
  signInAsDemo: (email: string) => Promise<SessionUser>;
  signOut: () => void;
}

const AuthContext = createContext<AuthContextType | undefined>(undefined);

export const AuthProvider: React.FC<{ children: React.ReactNode }> = ({ children }) => {
  const [user, setUser] = useState<SessionUser | null>(() => {
    return readSession();
  });

  useEffect(() => {
    let timer: ReturnType<typeof setTimeout>;
    const sync = () => {
      clearTimeout(timer);
      const current = readSession();
      setUser(current);
      if (current) {
        timer = setTimeout(sync, Math.min(getSessionExpiry() - Date.now(), 2_147_483_647));
      }
    };
    const onStorage = (event: StorageEvent) => {
      if (!event.key || [AUTH_USER_KEY, TOKEN_KEY, EXPIRES_KEY].includes(event.key)) sync();
    };
    sync();
    window.addEventListener(AUTH_CHANGED, sync);
    window.addEventListener('storage', onStorage);
    window.addEventListener('focus', sync);
    return () => {
      clearTimeout(timer);
      window.removeEventListener(AUTH_CHANGED, sync);
      window.removeEventListener('storage', onStorage);
      window.removeEventListener('focus', sync);
    };
  }, []);

  const signInAsDemo = useCallback(async (email: string) => {
    const { access_token, expires_in, user: payload } = await api.devLogin(email);
    const user: SessionUser = { ...payload, provider: 'demo' };
    saveSession(user, access_token, expires_in);
    return user;
  }, []);

  const completeGoogleSignIn = useCallback(async (credential: string) => {
    const { access_token, expires_in, user: payload } = await api.exchangeGoogleCredential(credential);
    const user: SessionUser = { ...payload, provider: 'google' };
    saveSession(user, access_token, expires_in);
    return user;
  }, []);

  const signOut = useCallback(() => clearSession(), []);

  return (
    <AuthContext.Provider value={{
      user, isGoogleConfigured: Boolean(import.meta.env.VITE_GOOGLE_CLIENT_ID),
      completeGoogleSignIn, signInAsDemo, signOut,
    }}>
      {children}
    </AuthContext.Provider>
  );
};

export const useAuth = (): AuthContextType => {
  const ctx = useContext(AuthContext);
  if (!ctx) throw new Error('useAuth must be used within an AuthProvider');
  return ctx;
};
