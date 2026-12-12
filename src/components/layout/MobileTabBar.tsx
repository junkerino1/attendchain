import React, { useEffect, useMemo, useState } from 'react';
import { Link, useLocation, useNavigate } from 'react-router-dom';
import { Avatar, Badge as AntBadge, Button as AntButton, Drawer, Menu, Switch } from 'antd';
import type { MenuProps } from 'antd';
import { LogoutOutlined, MoonOutlined, SunOutlined } from '@ant-design/icons';
import { Bell, Menu as MenuIcon } from 'lucide-react';
import { NAVIGATION, NavItem, isItemActive } from '../../config/navigation';
import { useRole } from '../../context/RoleContext';
import { useAuth } from '../../context/AuthContext';
import { useTheme } from '../../context/ThemeContext';
import { UserRole } from '../../types';
import { useNavBadges } from './useNavBadges';

const PRIMARY_TAB_PATHS: Record<UserRole, string[]> = {
  admin: ['/admin', '/admin/approvals', '/admin/risk', '/admin/timetable'],
  tutor: ['/tutor', '/tutor/timetable', '/tutor/replacements', '/tutor/analytics'],
  student: ['/student', '/student/timetable', '/student/leave', '/student/parent'],
  parent: ['/parent', '/parent/attendance', '/parent/timetable', '/parent/alerts'],
};

const SHORT_TAB_LABELS: Record<string, string> = {
  Overview: 'Home',
  'At risk': 'Risk',
  Replacements: 'Replace',
  'Parent access': 'Parents',
  'Link student': 'Link',
};

type MenuItem = Required<MenuProps>['items'][number];

/**
 * Mobile bottom tab bar + Ant Design bottom Drawer ("More" sheet).
 * Keeps primary navigation within thumb reach on `< lg` screens with safe-area insets.
 */
export const MobileTabBar: React.FC = () => {
  const { currentRole } = useRole();
  const { user, signOut } = useAuth();
  const { isDark, toggleDarkMode } = useTheme();
  const { pathname } = useLocation();
  const navigate = useNavigate();
  const badges = useNavBadges(currentRole);
  const [moreOpen, setMoreOpen] = useState(false);

  const sections = NAVIGATION[currentRole];
  const allItems = sections.flatMap((s) => s.items);
  const primaryPaths = PRIMARY_TAB_PATHS[currentRole];
  const primaryItems = primaryPaths
    .map((p) => allItems.find((item) => item.to === p))
    .filter((item): item is NavItem => Boolean(item));

  const primarySet = new Set(primaryItems.map((i) => i.to));
  const activeInPrimary = primaryItems.some((item) => isItemActive(item, pathname));
  const activeInMore =
    !activeInPrimary &&
    (pathname === '/notifications' ||
      allItems.some((item) => !primarySet.has(item.to) && isItemActive(item, pathname)));

  const activeKey = useMemo(() => {
    if (pathname === '/notifications') return '/notifications';
    let best: NavItem | undefined;
    for (const item of allItems) {
      if (isItemActive(item, pathname) && (!best || item.to.length > best.to.length)) {
        best = item;
      }
    }
    return best?.to ?? '';
  }, [allItems, pathname]);

  useEffect(() => {
    setMoreOpen(false);
  }, [pathname]);

  const handleSignOut = () => {
    setMoreOpen(false);
    try {
      sessionStorage.setItem('tarumt_signed_out', '1');
    } catch {
      // Ignore storage access errors
    }
    signOut();
    navigate('/login', { replace: true, state: null });
  };

  const buildMenuItem = (item: NavItem): MenuItem => {
    const Icon = item.icon;
    const badge = item.badgeKey ? badges[item.badgeKey] : undefined;
    const urgent = item.badgeKey === 'approvals' || item.badgeKey === 'risk';
    return {
      key: item.to,
      icon: <Icon className="w-4 h-4 shrink-0" strokeWidth={1.75} aria-hidden />,
      label: (
        <Link
          to={item.to}
          onClick={() => setMoreOpen(false)}
          className="flex items-center justify-between gap-2 min-w-0"
        >
          <span className="truncate">{item.label}</span>
          {badge ? (
            <AntBadge
              count={badge}
              size="small"
              style={
                urgent
                  ? {
                      backgroundColor: isDark ? '#2a1418' : '#fff1f2',
                      color: isDark ? '#ff6b7e' : '#c41230',
                      boxShadow: isDark ? '0 0 0 1px #5c2630' : '0 0 0 1px #fecdd3',
                      fontWeight: 600,
                    }
                  : {
                      backgroundColor: isDark ? 'rgba(255, 255, 255, 0.12)' : '#f5f6f8',
                      color: isDark ? 'rgba(255, 255, 255, 0.85)' : '#4b5563',
                      boxShadow: isDark ? '0 0 0 1px rgba(255, 255, 255, 0.16)' : '0 0 0 1px #d9d9d9',
                      fontWeight: 500,
                    }
              }
            />
          ) : null}
        </Link>
      ),
    };
  };

  const drawerMenuItems: MenuItem[] = [];
  sections.forEach((section, idx) => {
    if (section.title) {
      drawerMenuItems.push({
        type: 'group',
        key: `mob-group-${idx}`,
        label: <span className="text-[12px] font-medium text-ink-3">{section.title}</span>,
        children: section.items.map(buildMenuItem),
      });
    } else {
      if (idx > 0) {
        drawerMenuItems.push({ type: 'divider', key: `mob-divider-${idx}` });
      }
      drawerMenuItems.push(...section.items.map(buildMenuItem));
    }
  });
  drawerMenuItems.push({ type: 'divider', key: 'mob-divider-notifications' });
  drawerMenuItems.push(
    buildMenuItem({ label: 'Notifications', to: '/notifications', icon: Bell, badgeKey: 'unread' })
  );

  return (
    <>
      <nav
        aria-label="Primary navigation"
        className="lg:hidden fixed inset-x-0 bottom-0 z-40 bg-surface/95 backdrop-blur-md border-t border-line pb-[env(safe-area-inset-bottom)]"
      >
        <div className="grid grid-cols-5 h-16 px-1">
          {primaryItems.map((item) => {
            const Icon = item.icon;
            const active = isItemActive(item, pathname);
            const badge = item.badgeKey ? badges[item.badgeKey] : undefined;
            const urgent = item.badgeKey === 'approvals' || item.badgeKey === 'risk';
            return (
              <Link
                key={item.to}
                to={item.to}
                aria-current={active ? 'page' : undefined}
                className={`relative flex flex-col items-center justify-center gap-1 min-h-11 rounded-lg px-1 transition-colors ${
                  active ? 'text-[var(--brand)] font-semibold' : 'text-ink-3 hover:text-ink-2'
                }`}
              >
                <AntBadge
                  count={badge || 0}
                  overflowCount={99}
                  size="small"
                  offset={[6, -2]}
                  color={urgent ? (isDark ? '#e11d48' : '#c41230') : isDark ? '#1668dc' : '#1677ff'}
                >
                  <Icon className="w-5 h-5" strokeWidth={active ? 2.1 : 1.75} aria-hidden />
                </AntBadge>
                <span className="text-[12px] leading-none truncate max-w-full">
                  {SHORT_TAB_LABELS[item.label] ?? item.label}
                </span>
              </Link>
            );
          })}

          <button
            type="button"
            onClick={() => setMoreOpen(true)}
            aria-expanded={moreOpen}
            aria-label="More sections and account"
            className={`relative flex flex-col items-center justify-center gap-1 min-h-11 rounded-lg px-1 cursor-pointer transition-colors ${
              activeInMore || moreOpen
                ? 'text-[var(--brand)] font-semibold'
                : 'text-ink-3 hover:text-ink-2'
            }`}
          >
            <AntBadge
              dot={Boolean(badges.unread)}
              offset={[-2, 2]}
              color={isDark ? '#ff6b7e' : '#c41230'}
            >
              <MenuIcon className="w-5 h-5" strokeWidth={activeInMore || moreOpen ? 2.1 : 1.75} aria-hidden />
            </AntBadge>
            <span className="text-[12px] leading-none">More</span>
          </button>
        </div>
      </nav>

      <Drawer
        placement="bottom"
        open={moreOpen}
        onClose={() => setMoreOpen(false)}
        size="82vh"
        destroyOnHidden
        className="lg:hidden"
        styles={{
          wrapper: { borderTopLeftRadius: 16, borderTopRightRadius: 16, overflow: 'hidden' },
          header: { padding: '14px 16px' },
          body: { padding: 0, display: 'flex', flexDirection: 'column' },
        }}
        title={
          <Link
            to="/account"
            onClick={() => setMoreOpen(false)}
            className="flex items-center gap-3 min-w-0 rounded-lg -mx-1 px-1 py-0.5 hover:bg-fill transition-colors"
          >
            <Avatar
              size={40}
              className="shrink-0"
              style={{
                backgroundColor: isDark ? '#111a2c' : '#e6f4ff',
                color: isDark ? '#4096ff' : '#1677ff',
                fontWeight: 600,
              }}
            >
              {user?.avatar ?? '?'}
            </Avatar>
            <div className="min-w-0">
              <div className="text-[15px] font-semibold text-ink truncate">{user?.name}</div>
              <div className="text-[12px] font-normal text-ink-2 truncate">{user?.email}</div>
            </div>
          </Link>
        }
      >
        <div className="flex-1 overflow-y-auto py-2">
          <Menu
            theme={isDark ? 'dark' : 'light'}
            mode="inline"
            selectedKeys={activeKey ? [activeKey] : []}
            items={drawerMenuItems}
            className="!border-e-0"
          />
        </div>

        <div className="shrink-0 border-t border-line bg-surface-2 px-4 py-3 space-y-3 pb-[calc(0.75rem+env(safe-area-inset-bottom))]">
          <div className="flex items-center justify-between gap-3 px-1">
            <div className="flex items-center gap-2 text-[14px] text-ink">
              {isDark ? <MoonOutlined aria-hidden /> : <SunOutlined aria-hidden />}
              <span>Dark appearance</span>
            </div>
            <Switch
              checked={isDark}
              onChange={toggleDarkMode}
              checkedChildren={<MoonOutlined />}
              unCheckedChildren={<SunOutlined />}
              aria-label="Toggle dark appearance"
            />
          </div>

          <AntButton
            block
            size="large"
            icon={<LogoutOutlined />}
            onClick={handleSignOut}
            className="!h-11"
          >
            Sign out
          </AntButton>
        </div>
      </Drawer>
    </>
  );
};
