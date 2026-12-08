import { useEffect, useState } from 'react';
import { api } from '../../services/api';
import { useAuth } from '../../context/AuthContext';
import { createNavBadgeLoader, type NavBadges } from '../../services/navBadges';

export type { NavBadges } from '../../services/navBadges';
const loader = createNavBadgeLoader(api);

export const useNavBadges = (role: string): NavBadges => {
  const { user } = useAuth();
  const account = user?.email;
  const [badges, setBadges] = useState<NavBadges>({});

  useEffect(() => {
    let alive = true;
    setBadges({});
    if (!account) return;
    const load = (refresh = false) => loader.all(role, account, refresh)
      .then((value) => { if (alive) setBadges(value); }).catch(() => undefined);
    const notificationsUpdated = () => loader.unread(role, account)
      .then((unread) => { if (alive) setBadges((previous) => ({ ...previous, unread })); }).catch(() => undefined);
    const approvalsUpdated = () => { void load(true); };
    void load();
    window.addEventListener('notifications-updated', notificationsUpdated);
    window.addEventListener('approvals-updated', approvalsUpdated);
    return () => {
      alive = false;
      window.removeEventListener('notifications-updated', notificationsUpdated);
      window.removeEventListener('approvals-updated', approvalsUpdated);
    };
  }, [role, account]);

  return badges;
};
