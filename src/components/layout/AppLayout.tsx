import React, { useEffect, useState } from 'react';
import { useLocation } from 'react-router-dom';
import { Layout } from 'antd';
import { Header, type HeaderBreadcrumbItem } from './Header';
import { Sidebar } from './Sidebar';
import { MobileTabBar } from './MobileTabBar';
import { NotificationDrawer } from './NotificationDrawer';
import { CommandPalette } from '../common/CommandPalette';
import { ToastContainer } from '../common/ToastContainer';

interface AppLayoutProps {
  heading?: string;
  breadcrumbs?: HeaderBreadcrumbItem[];
  children: React.ReactNode;
}

export const AppLayout: React.FC<AppLayoutProps> = ({ heading, breadcrumbs, children }) => {
  const { pathname } = useLocation();
  const [notificationOpen, setNotificationOpen] = useState(false);
  const [paletteOpen, setPaletteOpen] = useState(false);
  const [mobileDrawerOpen, setMobileDrawerOpen] = useState(false);
  const [collapsed, setCollapsed] = useState<boolean>(() => {
    try {
      return localStorage.getItem('sidebar_collapsed') === '1';
    } catch {
      return false;
    }
  });

  useEffect(() => {
    const handleOpenPalette = () => setPaletteOpen(true);
    window.addEventListener('open-palette', handleOpenPalette);
    return () => window.removeEventListener('open-palette', handleOpenPalette);
  }, []);

  useEffect(() => {
    setMobileDrawerOpen(false);
  }, [pathname]);

  const handleToggleCollapse = () => {
    setCollapsed((prev) => {
      const next = !prev;
      try {
        localStorage.setItem('sidebar_collapsed', next ? '1' : '0');
      } catch {
        // Ignore storage access errors
      }
      return next;
    });
  };

  return (
    <Layout className="min-h-screen bg-canvas text-ink">
      <Sidebar
        collapsed={collapsed}
        onCollapse={setCollapsed}
        mobileOpen={mobileDrawerOpen}
        onMobileClose={() => setMobileDrawerOpen(false)}
      />

      <Layout className="min-w-0 flex-1 bg-canvas">
        <Header
          heading={heading}
          breadcrumbs={breadcrumbs}
          collapsed={collapsed}
          onToggleCollapse={handleToggleCollapse}
          onOpenMobileNav={() => setMobileDrawerOpen(true)}
          onOpenNotifications={() => setNotificationOpen(true)}
          onOpenPalette={() => setPaletteOpen(true)}
        />

        <Layout.Content className="flex-1 min-w-0 bg-canvas">{children}</Layout.Content>
      </Layout>

      <MobileTabBar />
      <NotificationDrawer isOpen={notificationOpen} onClose={() => setNotificationOpen(false)} />
      <CommandPalette isOpen={paletteOpen} onClose={() => setPaletteOpen(false)} />
      <ToastContainer />
    </Layout>
  );
};
