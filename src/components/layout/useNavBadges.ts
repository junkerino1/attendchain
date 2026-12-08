import { useEffect, useState } from 'react';
import { api } from '../../services/api';
import { useAuth } from '../../context/AuthContext';
import { createNavBadgeLoader, type NavBadges } from '../../services/navBadges';

export type { NavBadges } from '../../services/navBadges';
const loader = createNavBadgeLoader(api);

const BADGE_CACHE_TTL_MS = 24 * 60 * 60 * 1000;
const badgeCacheByRole: Record<string, { badges: NavBadges; fetchedAt: number }> = {};
const inFlightByRole: Record<string, Promise<NavBadges> | undefined> = {};

const loadBadgesForRole = (role: string, forceRefresh = false): Promise<NavBadges> => {
  const cached = badgeCacheByRole[role];
  if (!forceRefresh && cached && Date.now() - cached.fetchedAt < BADGE_CACHE_TTL_MS) {
    return Promise.resolve(cached.badges);
  }

  const existing = inFlightByRole[role];
  if (existing) {
    return existing;
  }

  const analyticsPromise = role === 'admin' ? api.getAnalytics() : Promise.resolve(null);
  const request = Promise.allSettled([
    role === 'admin' ? api.getLeaves() : Promise.resolve([]),
    role === 'admin' ? api.getReplacements() : Promise.resolve([]),
    analyticsPromise,
    api.getNotifications(),
  ])
    .then(([leavesRes, repsRes, analyticsRes, notesRes]): NavBadges => {
      const leaves = leavesRes.status === 'fulfilled' ? leavesRes.value : [];
      const reps = repsRes.status === 'fulfilled' ? repsRes.value : [];
      const analytics = analyticsRes.status === 'fulfilled' ? analyticsRes.value : null;
      const notes = notesRes.status === 'fulfilled' ? notesRes.value : [];
      const next: NavBadges = {
        approvals:
          leaves.filter((l) => l.status === 'Pending').length +
          reps.filter((r) => r.status === 'Pending Approval').length,
        risk: analytics ? analytics.critical_low_attendance_students.length : 0,
        unread: notes.filter((n) => !n.is_read).length,
      };
      badgeCacheByRole[role] = { badges: next, fetchedAt: Date.now() };
      return next;
    })
    .finally(() => {
      delete inFlightByRole[role];
    });

  inFlightByRole[role] = request;
  return request;
};

export const useNavBadges = (role: string): NavBadges => {
  const [badges, setBadges] = useState<NavBadges>(() => badgeCacheByRole[role]?.badges ?? {});

  useEffect(() => {
    let alive = true;

    const sync = (forceRefresh = false) => {
      loadBadgesForRole(role, forceRefresh)
        .then((next) => {
          if (alive) setBadges(next);
        })
        .catch(() => undefined);
    };

    const handleNotificationsUpdated = () => sync(true);
    const handleAuthChanged = () => {
      for (const key of Object.keys(badgeCacheByRole)) {
        delete badgeCacheByRole[key];
      }
      sync(true);
    };

    sync(false);
    window.addEventListener('notifications-updated', handleNotificationsUpdated);
    window.addEventListener('tarumt_auth_changed', handleAuthChanged);
    return () => {
      alive = false;
      window.removeEventListener('notifications-updated', handleNotificationsUpdated);
      window.removeEventListener('tarumt_auth_changed', handleAuthChanged);
    };
  }, [role, account]);

  return badges;
};
