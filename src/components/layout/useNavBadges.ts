import { useEffect, useState } from 'react';
import { NavItem } from '../../config/navigation';
import { api } from '../../services/api';

export type NavBadges = Partial<Record<NonNullable<NavItem['badgeKey']>, number>>;

export const useNavBadges = (role: string): NavBadges => {
  const [badges, setBadges] = useState<NavBadges>({});

  useEffect(() => {
    let alive = true;
    const load = () => {
      const analyticsPromise = role === 'admin' ? api.getAnalytics() : Promise.resolve(null);
      Promise.allSettled([
        role === 'admin' ? api.getLeaves() : Promise.resolve([]),
        role === 'admin' ? api.getReplacements() : Promise.resolve([]),
        analyticsPromise,
        api.getNotifications(),
      ])
        .then(([leavesRes, repsRes, analyticsRes, notesRes]) => {
          if (!alive) return;
          const leaves = leavesRes.status === 'fulfilled' ? leavesRes.value : [];
          const reps = repsRes.status === 'fulfilled' ? repsRes.value : [];
          const analytics = analyticsRes.status === 'fulfilled' ? analyticsRes.value : null;
          const notes = notesRes.status === 'fulfilled' ? notesRes.value : [];
          setBadges({
            approvals:
              leaves.filter((l) => l.status === 'Pending').length +
              reps.filter((r) => r.status === 'Pending Approval').length,
            risk: analytics ? analytics.critical_low_attendance_students.length : 0,
            unread: notes.filter((n) => !n.is_read).length,
          });
        })
        .catch(() => undefined);
    };

    load();
    window.addEventListener('notifications-updated', load);
    return () => {
      alive = false;
      window.removeEventListener('notifications-updated', load);
    };
  }, [role]);

  return badges;
};
