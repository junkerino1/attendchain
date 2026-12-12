import React, { useMemo } from 'react';
import { Link, useLocation, useNavigate } from 'react-router-dom';
import { Avatar, Badge as AntBadge, Button as AntButton, Drawer, Layout, Menu, Tooltip } from 'antd';
import type { MenuProps } from 'antd';
import { LogoutOutlined } from '@ant-design/icons';
import { Bell } from 'lucide-react';
import { useRole } from '../../context/RoleContext';
import { useAuth } from '../../context/AuthContext';
import { useTheme } from '../../context/ThemeContext';
import { NAVIGATION, NavItem, ROLE_HOME, isItemActive } from '../../config/navigation';
import { BrandMark, Wordmark } from '../common/BrandMark';
import { useNavBadges } from './useNavBadges';

export interface SidebarProps {
  collapsed?: boolean;
  onCollapse?: (collapsed: boolean) => void;
  mobileOpen?: boolean;
  onMobileClose?: () => void;
}

type MenuItem = Required<MenuProps>['items'][number];

/**
 * Persistent left sidebar for tablet/desktop (`lg:`+) built on Ant Design Layout.Sider + Menu,
 * paired with a responsive slide-out Drawer for mobile access to all portal links.
 */
export const Sidebar: React.FC<SidebarProps> = ({
  collapsed = false,
  onCollapse,
  mobileOpen = false,
  onMobileClose,
}) => {
  const { currentRole } = useRole();
  const { user, signOut } = useAuth();
  const { isDark } = useTheme();
  const { pathname } = useLocation();
  const navigate = useNavigate();
  const badges = useNavBadges(currentRole);

  const handleSignOut = () => {
    onMobileClose?.();
    try {
      sessionStorage.setItem('tarumt_signed_out', '1');
    } catch {
      // Ignore storage access errors
    }
    signOut();
    navigate('/login', { replace: true, state: null });
  };

  const activeKey = useMemo(() => {
    if (pathname === '/notifications') return '/notifications';
    let best: NavItem | undefined;
    for (const section of NAVIGATION[currentRole]) {
      for (const item of section.items) {
        if (isItemActive(item, pathname) && (!best || item.to.length > best.to.length)) {
          best = item;
        }
      }
    }
    return best?.to ?? '';
  }, [currentRole, pathname]);

  const buildNavItems = (isCollapsedMode: boolean, closeMobileOnNav: boolean): MenuItem[] => {
    const mapItem = (item: NavItem): MenuItem => {
      const Icon = item.icon;
      const badge = item.badgeKey ? badges[item.badgeKey] : undefined;
      const urgent = item.badgeKey === 'approvals' || item.badgeKey === 'risk';
      const iconEl = <Icon className="w-4 h-4 shrink-0" strokeWidth={1.75} aria-hidden />;

      return {
        key: item.to,
        title: item.label,
        icon:
          isCollapsedMode && badge ? (
            <span className="inline-flex items-center justify-center">
              <AntBadge
                dot
                style={{ lineHeight: 1 }}
                color={urgent ? (isDark ? '#ff6b7e' : '#c41230') : '#1677ff'}
              >
                {iconEl}
              </AntBadge>
            </span>
          ) : (
            iconEl
          ),
        label: (
          <Link
            to={item.to}
            onClick={closeMobileOnNav ? onMobileClose : undefined}
            className="flex items-center justify-between gap-2 min-w-0"
          >
            <span className="truncate">{item.label}</span>
            {!isCollapsedMode && badge ? (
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

    const items: MenuItem[] = [];
    NAVIGATION[currentRole].forEach((section, idx) => {
      if (section.title && !isCollapsedMode) {
        items.push({
          type: 'group',
          key: `group-${idx}`,
          label: <span className="text-[12px] font-medium text-ink-3">{section.title}</span>,
          children: section.items.map(mapItem),
        });
      } else {
        if (idx > 0) {
          items.push({ type: 'divider', key: `divider-${idx}` });
        }
        items.push(...section.items.map(mapItem));
      }
    });

    items.push({ type: 'divider', key: 'divider-notifications' });
    items.push(mapItem({ label: 'Notifications', to: '/notifications', icon: Bell, badgeKey: 'unread' }));

    return items;
  };

  const desktopMenuItems = buildNavItems(collapsed, false);
  const mobileMenuItems = buildNavItems(false, true);

  return (
    <>
      <Layout.Sider
        aria-label="Main"
        theme={isDark ? 'dark' : 'light'}
        width={252}
        collapsedWidth={72}
        collapsed={collapsed}
        onCollapse={onCollapse}
        trigger={null}
        className="hidden lg:block border-r border-line sticky top-0 h-screen overflow-hidden"
        classNames={{ body: 'flex flex-col h-full overflow-hidden' }}
      >
        <div
          className={`h-16 px-4 border-b border-line flex items-center shrink-0 ${
            collapsed ? 'justify-center' : 'justify-start'
          }`}
        >
          <Link to={ROLE_HOME[currentRole]} aria-label="Home" className="inline-flex items-center">
            {collapsed ? <BrandMark /> : <Wordmark />}
          </Link>
        </div>

        <nav aria-label="Sidebar navigation" className="flex-1 overflow-y-auto overflow-x-hidden py-2">
          <Menu
            theme={isDark ? 'dark' : 'light'}
            mode="inline"
            selectedKeys={activeKey ? [activeKey] : []}
            items={desktopMenuItems}
            className="!border-e-0"
          />
        </nav>

        <div className="shrink-0 border-t border-line p-3">
          {collapsed ? (
            <div className="flex flex-col items-center gap-2">
              <Tooltip title={`${user?.name ?? 'Account'} · Account & API token`} placement="right">
                <Link
                  to="/account"
                  aria-label="Account and API token settings"
                  className={`inline-flex rounded-full p-0.5 transition-colors hover:bg-fill ${
                    pathname === '/account' ? 'ring-2 ring-brand' : ''
                  }`}
                >
                  <Avatar
                    size={34}
                    style={{
                      backgroundColor: isDark ? '#111a2c' : '#e6f4ff',
                      color: isDark ? '#4096ff' : '#1677ff',
                      fontWeight: 600,
                      fontSize: 13,
                    }}
                  >
                    {user?.avatar ?? '?'}
                  </Avatar>
                </Link>
              </Tooltip>
              <Tooltip title="Sign out" placement="right">
                <AntButton
                  type="text"
                  icon={<LogoutOutlined />}
                  onClick={handleSignOut}
                  aria-label="Sign out"
                />
              </Tooltip>
            </div>
          ) : (
            <div className="flex items-center gap-1.5">
              <Tooltip title="Account & API token settings">
                <Link
                  to="/account"
                  className={`flex items-center gap-2.5 min-w-0 flex-1 px-1.5 py-1.5 rounded-lg transition-colors hover:bg-fill ${
                    pathname === '/account' ? 'bg-brand-tint/60' : ''
                  }`}
                >
                  <Avatar
                    size={34}
                    className="shrink-0"
                    style={{
                      backgroundColor: isDark ? '#111a2c' : '#e6f4ff',
                      color: isDark ? '#4096ff' : '#1677ff',
                      fontWeight: 600,
                      fontSize: 13,
                    }}
                  >
                    {user?.avatar ?? '?'}
                  </Avatar>
                  <div className="min-w-0 flex-1">
                    <div className="t-callout font-medium text-ink truncate">{user?.name}</div>
                    <div className="t-caption text-ink-3 truncate">{user?.email}</div>
                  </div>
                </Link>
              </Tooltip>
              <Tooltip title="Sign out">
                <AntButton
                  type="text"
                  icon={<LogoutOutlined />}
                  onClick={handleSignOut}
                  aria-label="Sign out"
                  className="shrink-0"
                />
              </Tooltip>
            </div>
          )}
        </div>
      </Layout.Sider>

      <Drawer
        placement="left"
        open={mobileOpen}
        onClose={onMobileClose}
        size={280}
        destroyOnHidden
        className="lg:hidden"
        styles={{
          wrapper: { maxWidth: '85vw' },
          header: { padding: '14px 16px' },
          body: { padding: 0, display: 'flex', flexDirection: 'column' },
        }}
        title={
          <Link to={ROLE_HOME[currentRole]} onClick={onMobileClose} aria-label="Home" className="inline-flex items-center">
            <Wordmark />
          </Link>
        }
      >
        <nav aria-label="Mobile navigation" className="flex-1 overflow-y-auto py-2">
          <Menu
            theme={isDark ? 'dark' : 'light'}
            mode="inline"
            selectedKeys={activeKey ? [activeKey] : []}
            items={mobileMenuItems}
            className="!border-e-0"
          />
        </nav>

        <div className="shrink-0 border-t border-line p-3 pb-[calc(0.75rem+env(safe-area-inset-bottom))]">
          <div className="flex items-center gap-1.5">
            <Link
              to="/account"
              onClick={onMobileClose}
              className={`flex items-center gap-2.5 min-w-0 flex-1 px-1.5 py-1.5 rounded-lg transition-colors hover:bg-fill ${
                pathname === '/account' ? 'bg-brand-tint/60' : ''
              }`}
            >
              <Avatar
                size={36}
                className="shrink-0"
                style={{
                  backgroundColor: isDark ? '#111a2c' : '#e6f4ff',
                  color: isDark ? '#4096ff' : '#1677ff',
                  fontWeight: 600,
                  fontSize: 13,
                }}
              >
                {user?.avatar ?? '?'}
              </Avatar>
              <div className="min-w-0 flex-1">
                <div className="t-callout font-medium text-ink truncate">{user?.name}</div>
                <div className="t-caption text-ink-3 truncate">{user?.email}</div>
              </div>
            </Link>
            <AntButton
              type="text"
              icon={<LogoutOutlined />}
              onClick={handleSignOut}
              aria-label="Sign out"
              className="!w-10 !h-10 shrink-0"
            />
          </div>
        </div>
      </Drawer>
    </>
  );
};
