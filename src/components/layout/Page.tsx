import React, { useEffect } from 'react';
import { Link, useLocation, useNavigate } from 'react-router-dom';
import { Tabs, Typography } from 'antd';
import { ArrowLeftOutlined } from '@ant-design/icons';
import { findActiveItem } from '../../config/navigation';

interface PageProps {
  title: string;
  titleExtra?: React.ReactNode;
  /** One sentence that says what this page is for. */
  description?: React.ReactNode;
  /** Page-level actions, right of the title. Keep to one primary action. */
  actions?: React.ReactNode;
  /** For create/detail pages: a back link instead of the section's sub-navigation. */
  back?: { to: string; label: string };
  /** Retained for route metadata; every page uses the full available width flush-left. */
  width?: 'default' | 'narrow' | 'wide' | 'full';
  /** Omit outer body padding/margins so split-view layouts sit edge-to-edge without an extra container. */
  flush?: boolean;
  children: React.ReactNode;
}

/**
 * Ant Design Pro PageContainer pattern: crisp white page header bar with optional back link,
 * Typography.Title, optional description, responsive actions, and integrated Ant Design Tabs.
 */
export const Page: React.FC<PageProps> = ({ title, titleExtra, description, actions, back, flush = false, children }) => {
  const { pathname } = useLocation();
  const navigate = useNavigate();
  const item = findActiveItem(pathname);
  const tabs = !back && item?.children?.some((c) => c.to === pathname) ? item.children : undefined;

  useEffect(() => {
    document.title = `${title} · TAR UMT Attendance`;
  }, [title]);

  return (
    <div className="w-full min-w-0">
      <div
        className={`bg-surface border-b border-line px-4 sm:px-6 lg:px-8 pt-4 sm:pt-5 ${
          tabs ? 'pb-0' : 'pb-4 sm:pb-5'
        }`}
      >
        {back && (
          <Link
            to={back.to}
            className="inline-flex items-center gap-1.5 -ml-2 mb-2 px-2 min-h-9 sm:min-h-0 sm:py-1 rounded-md t-callout text-ink-2 hover:text-ink hover:bg-fill transition-colors"
          >
            <ArrowLeftOutlined className="text-[12px]" aria-hidden />
            <span>{back.label}</span>
          </Link>
        )}

        <header className="flex flex-col sm:flex-row sm:items-center justify-between gap-3 sm:gap-4">
          <div className="min-w-0">
            <div className="flex flex-wrap items-center gap-3">
            <Typography.Title
              level={3}
              style={{ margin: 0 }}
              className="!text-ink !font-semibold !tracking-[-0.015em]"
            >
              {title}
            </Typography.Title>
            {titleExtra}
            </div>
            {description && (
              <Typography.Text type="secondary" className="block mt-1 !text-[13px]">
                {description}
              </Typography.Text>
            )}
          </div>
          {actions && (
            <div className="flex flex-wrap items-center gap-2 w-full sm:w-auto sm:shrink-0">
              {actions}
            </div>
          )}
        </header>

        {tabs && (
          <nav aria-label="Section" className="mt-3 -mb-px">
            <Tabs
              activeKey={pathname}
              onChange={(key) => navigate(key)}
              items={tabs.map((t) => ({ key: t.to, label: t.label }))}
              className="[&_.ant-tabs-nav]:!mb-0"
            />
          </nav>
        )}
      </div>

      <div
        className={
          flush
            ? 'pb-[calc(5.5rem+env(safe-area-inset-bottom))] lg:pb-0 animate-rise'
            : 'px-4 sm:px-6 lg:px-8 py-5 sm:py-6 pb-[calc(5.5rem+env(safe-area-inset-bottom))] lg:pb-10 space-y-5 sm:space-y-6 animate-rise'
        }
        key={pathname}
      >
        {children}
      </div>
    </div>
  );
};
