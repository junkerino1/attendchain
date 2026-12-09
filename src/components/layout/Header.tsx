import React, { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import { Badge as AntBadge, Breadcrumb, Button as AntButton, Layout, Tooltip } from 'antd';
import {
  BellOutlined,
  MenuFoldOutlined,
  MenuOutlined,
  MenuUnfoldOutlined,
  MoonOutlined,
  SearchOutlined,
  SunOutlined,
} from '@ant-design/icons';
import { useTheme } from '../../context/ThemeContext';
import { useRole } from '../../context/RoleContext';
import { ROLE_HOME, ROLE_LABEL } from '../../config/navigation';
import { api } from '../../services/api';

export interface HeaderBreadcrumbItem {
  label: string;
  to?: string;
}

interface HeaderProps {
  heading?: string;
  breadcrumbs?: HeaderBreadcrumbItem[];
  collapsed?: boolean;
  onToggleCollapse?: () => void;
  onOpenMobileNav?: () => void;
  onOpenNotifications: () => void;
  onOpenPalette: () => void;
}

/**
 * Pure white sticky top header built on Ant Design Layout.Header:
 * sidebar triggers, responsive Breadcrumb, quick command search, theme switch, and notifications.
 */
export const Header: React.FC<HeaderProps> = ({
  heading,
  breadcrumbs,
  collapsed = false,
  onToggleCollapse,
  onOpenMobileNav,
  onOpenNotifications,
  onOpenPalette,
}) => {
  const { isDark, toggleDarkMode } = useTheme();
  const { currentRole, activeProfile } = useRole();
  const [hasUnread, setHasUnread] = useState(false);

  useEffect(() => {
    let alive = true;
    const refresh = () => {
      api
        .getNotifications()
        .then((list) => {
          if (alive) setHasUnread(list.some((n) => !n.is_read));
        })
        .catch(() => {
          if (alive) setHasUnread(false);
        });
    };
    refresh();
    window.addEventListener('notifications-updated', refresh);
    return () => {
      alive = false;
      window.removeEventListener('notifications-updated', refresh);
    };
  }, [currentRole]);

  return (
    <Layout.Header
      style={{ lineHeight: 'normal' }}
      className="sticky top-0 z-30 h-16 bg-surface border-b border-line px-3 sm:px-6 flex items-center justify-between gap-2 leading-normal"
    >
      <div className="flex items-center gap-1.5 sm:gap-2.5 min-w-0 flex-1">
        <AntButton
          type="text"
          icon={<MenuOutlined />}
          onClick={onOpenMobileNav}
          aria-label="Open navigation menu"
          className="lg:!hidden !w-11 !h-11 shrink-0 inline-flex items-center justify-center"
        />

        <AntButton
          type="text"
          icon={collapsed ? <MenuUnfoldOutlined /> : <MenuFoldOutlined />}
          onClick={onToggleCollapse}
          aria-label={collapsed ? 'Expand sidebar' : 'Collapse sidebar'}
          className="!hidden lg:!inline-flex !w-9 !h-9 shrink-0 items-center justify-center"
        />

        <div className="min-w-0 flex-1 overflow-hidden">
          <Breadcrumb
            className="[&_ol]:flex-nowrap [&_ol]:items-center [&_li:not(:last-child)]:shrink-0 [&_.ant-breadcrumb-separator]:shrink-0 [&_li:last-child]:min-w-0 [&_li:last-child]:overflow-hidden [&_li:last-child_.ant-breadcrumb-link]:block [&_li:last-child_.ant-breadcrumb-link]:truncate"
            items={[
              {
                title: (
                  <Link to={ROLE_HOME[currentRole]} className="font-medium text-ink">
                    {ROLE_LABEL[currentRole]}
                  </Link>
                ),
              },
              ...(breadcrumbs?.length
                ? breadcrumbs.map((crumb, index) => {
                    const isLast = index === breadcrumbs.length - 1;
                    return {
                      title:
                        crumb.to && !isLast ? (
                          <Link to={crumb.to} className="text-ink-2 hover:text-ink transition-colors">
                            {crumb.label}
                          </Link>
                        ) : (
                          <span className={`truncate block ${isLast ? 'text-ink-2' : 'text-ink-2'}`}>
                            {crumb.label}
                          </span>
                        ),
                    };
                  })
                : [
                    {
                      title: (
                        <span className="truncate block text-ink-2">
                          {heading || activeProfile.sub}
                        </span>
                      ),
                    },
                  ]),
            ]}
          />
        </div>
      </div>

      <div className="flex items-center gap-1 sm:gap-1.5 shrink-0">
        <AntButton
          type="default"
          onClick={onOpenPalette}
          aria-label="Search pages"
          icon={<SearchOutlined />}
          className="!w-10 !h-10 !px-0 sm:!w-auto sm:!h-8 sm:!px-2.5 !border-transparent sm:!border-line-strong !bg-transparent sm:!bg-surface !shadow-none inline-flex items-center justify-center gap-1.5"
        >
          <span className="hidden sm:inline text-[13px] text-ink-2">Go to…</span>
          <kbd className="hidden sm:inline font-mono text-[12px] text-ink-3 px-1 rounded bg-fill ml-0.5">
            ⌘K
          </kbd>
        </AntButton>

        <Tooltip title={isDark ? 'Switch to light appearance' : 'Switch to dark appearance'}>
          <AntButton
            type="text"
            icon={isDark ? <SunOutlined /> : <MoonOutlined />}
            onClick={toggleDarkMode}
            aria-label={isDark ? 'Switch to light appearance' : 'Switch to dark appearance'}
            className="!w-10 !h-10 sm:!w-9 sm:!h-9 inline-flex items-center justify-center"
          />
        </Tooltip>

        <Tooltip title="Notifications">
          <AntBadge dot={hasUnread} offset={[-6, 6]} color={isDark ? '#ff6b7e' : '#c41230'}>
            <AntButton
              type="text"
              icon={<BellOutlined />}
              onClick={onOpenNotifications}
              aria-label="Open notifications"
              className="!w-10 !h-10 sm:!w-9 sm:!h-9 inline-flex items-center justify-center"
            />
          </AntBadge>
        </Tooltip>
      </div>
    </Layout.Header>
  );
};
