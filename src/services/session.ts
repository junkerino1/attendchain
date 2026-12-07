import type { UserRole } from '../types';

export interface SessionUser {
  id?: number;
  id_number?: string;
  faculty?: string;
  name: string;
  email: string;
  role: UserRole;
  avatar: string;
  provider: 'google' | 'demo';
}

export const AUTH_USER_KEY = 'tarumt_auth_user';
export const TOKEN_KEY = 'tarumt_token';
export const EXPIRES_KEY = 'tarumt_token_expires_at';
export const AUTH_CHANGED = 'tarumt_auth_changed';

export const isUserRole = (role: unknown): role is UserRole =>
  role === 'admin' || role === 'tutor' || role === 'student' || role === 'parent';

/** Reads claims for UI identity/expiry only; the backend verifies JWT authenticity. */
function readTokenClaims(token: string | null): Record<string, unknown> {
  try {
    const part = token?.split('.')[1];
    if (!part) return {};
    const base64 = part.replace(/-/g, '+').replace(/_/g, '/');
    const bytes = Uint8Array.from(atob(base64), (char) => char.charCodeAt(0));
    const claims = JSON.parse(new TextDecoder().decode(bytes));
    return claims && typeof claims === 'object' ? claims : {};
  } catch {
    return {};
  }
}

export function getSessionExpiry(): number {
  const stored = Number(localStorage.getItem(EXPIRES_KEY));
  const { exp } = readTokenClaims(localStorage.getItem(TOKEN_KEY));
  const jwtExpiry = typeof exp === 'number' && Number.isFinite(exp) ? exp * 1000 : 0;
  const expiries = [stored, jwtExpiry].filter((value) => Number.isFinite(value) && value > 0);
  return expiries.length ? Math.min(...expiries) : 0;
}

export function clearSession(): void {
  localStorage.removeItem(AUTH_USER_KEY);
  localStorage.removeItem(TOKEN_KEY);
  localStorage.removeItem(EXPIRES_KEY);
  window.dispatchEvent(new Event(AUTH_CHANGED));
}

export function readSession(): SessionUser | null {
  try {
    const raw = localStorage.getItem(AUTH_USER_KEY);
    const token = localStorage.getItem(TOKEN_KEY);
    if (!raw || !token || getSessionExpiry() <= Date.now()) return null;
    const user = JSON.parse(raw) as Partial<SessionUser>;
    if (typeof user.name !== 'string' || typeof user.email !== 'string' ||
        typeof user.avatar !== 'string' || !isUserRole(user.role) ||
        (user.provider !== 'google' && user.provider !== 'demo')) return null;
    const claims = readTokenClaims(token);
    const idNumber = user.id_number ?? claims.id_number;
    const faculty = claims.faculty ?? user.faculty;
    return {
      ...user,
      faculty: typeof faculty === 'string' && faculty.trim() ? faculty.trim() : undefined,
      id_number: typeof idNumber === 'string' && idNumber.trim() ? idNumber.trim() :
        typeof idNumber === 'number' && Number.isFinite(idNumber) ? String(idNumber) : undefined,
    } as SessionUser;
  } catch {
    return null;
  }
}

export function saveSession(user: SessionUser, token: string, expiresIn?: number): void {
  // Write the user last so a partial storage failure cannot restore a new session.
  localStorage.removeItem(AUTH_USER_KEY);
  localStorage.removeItem(EXPIRES_KEY);
  localStorage.setItem(TOKEN_KEY, token);
  if (expiresIn !== undefined) {
    localStorage.setItem(EXPIRES_KEY, String(Date.now() + expiresIn * 1000));
  }
  if (getSessionExpiry() <= Date.now()) {
    clearSession();
    throw new Error('Sign-in returned an expired or invalid session. Please try again.');
  }
  localStorage.setItem(AUTH_USER_KEY, JSON.stringify(user));
  window.dispatchEvent(new Event(AUTH_CHANGED));
}
