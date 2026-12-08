import type { api } from './api';
import type { NavItem } from '../config/navigation';

export type NavBadges = Partial<Record<NonNullable<NavItem['badgeKey']>, number>>;
type Source = Pick<typeof api, 'getLeaves' | 'getReplacements' | 'getAnalytics' | 'getNotifications'>;

/** Share navigation data across desktop/mobile and route remounts, without polling. */
export function createNavBadgeLoader(source: Source, cacheTtlMs = 60_000) {
  const cache = new Map<string, { value?: NavBadges; expires: number; pending?: Promise<NavBadges>; refreshQueued?: Promise<NavBadges> }>();
  const unreadRequests = new Map<string, Promise<number>>();
  const keyFor = (role: string, account: string) => JSON.stringify([account, role]);
  return {
    all(role: string, account: string, refresh = false): Promise<NavBadges> {
      const key = keyFor(role, account);
      const entry = cache.get(key) ?? { expires: 0 };
      if (entry.pending) {
        if (!refresh) return entry.pending;
        entry.refreshQueued ??= entry.pending.then(() => this.all(role, account, true))
          .finally(() => { entry.refreshQueued = undefined; });
        return entry.refreshQueued;
      }
      if (!refresh && entry.value && entry.expires > Date.now()) return Promise.resolve(entry.value);
      const pending = Promise.allSettled([
        role === 'admin' ? source.getLeaves() : Promise.resolve([]),
        role === 'admin' ? source.getReplacements() : Promise.resolve([]),
        role === 'admin' ? source.getAnalytics() : Promise.resolve(null),
        source.getNotifications(),
      ]).then(([leaves, replacements, analytics, notes]) => ({
        approvals: (leaves.status === 'fulfilled' ? leaves.value.filter((item) => item.status === 'Pending').length : 0)
          + (replacements.status === 'fulfilled' ? replacements.value.filter((item) => item.status === 'Pending Approval').length : 0),
        risk: analytics.status === 'fulfilled' ? analytics.value?.critical_low_attendance_students.length ?? 0 : 0,
        unread: notes.status === 'fulfilled' ? notes.value.filter((item) => !item.is_read).length : 0,
      })).then((value) => {
        entry.value = value; entry.expires = Date.now() + cacheTtlMs; return value;
      }).finally(() => { entry.pending = undefined; });
      entry.pending = pending; cache.set(key, entry);
      return pending;
    },
    unread(role: string, account: string): Promise<number> {
      const key = keyFor(role, account);
      const pending = unreadRequests.get(key);
      if (pending) return pending;
      const request = source.getNotifications().then((notes) => {
        const unread = notes.filter((item) => !item.is_read).length;
        const entry = cache.get(key);
        if (entry?.value) entry.value = { ...entry.value, unread };
        return unread;
      }).finally(() => { unreadRequests.delete(key); });
      unreadRequests.set(key, request);
      return request;
    },
  };
}
