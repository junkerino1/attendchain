import React from 'react';
import { useLocation, useNavigate } from 'react-router-dom';
import { Alert, Button, Divider, Tag, Typography } from 'antd';
import {
  ArrowLeftOutlined,
  CompassOutlined,
  HomeOutlined,
  LoginOutlined,
  RightOutlined,
} from '@ant-design/icons';
import { useAuth } from '../../context/AuthContext';
import { ROLE_HOME, ROLE_LABEL } from '../../config/navigation';
import { HandDrawnCampusShell } from '../../components/common/HandDrawnCampusShell';

const useOptionalAuth = () => {
  try {
    return useAuth();
  } catch {
    return { user: null };
  }
};

/**
 * Editorial 404 Not Found page matching the hand-drawn TAR UMT campus login surface.
 * Provides safe, role-aware recovery links without exposing dead routes or generic templates.
 */
export const NotFoundPage: React.FC = () => {
  const { user } = useOptionalAuth();
  const location = useLocation();
  const navigate = useNavigate();

  const requestedPath = `${location.pathname}${location.search}` || '/';

  const handleGoBack = () => {
    if (window.history.length > 1) {
      navigate(-1);
      return;
    }
    navigate(user ? ROLE_HOME[user.role] : '/login', { replace: true });
  };

  const quickLinks = [
    { label: 'Notifications', to: '/notifications' },
    { label: 'Actions', to: '/services' },
    { label: 'Sign in', to: '/login' },
  ];

  return (
    <HandDrawnCampusShell
      pageTitle="404 · Page Not Found · TAR UMT Academic Portal"
      statusTag={
        <Tag
          variant="outlined"
          color="warning"
          icon={<CompassOutlined />}
          className="w-fit !m-0 !px-2.5 !py-0.5 !text-[12px] !font-mono !font-medium !rounded-md !bg-surface/85 dark:!bg-surface/80 backdrop-blur-md"
        >
          HTTP 404 · Page not found
        </Tag>
      }
      leftExtra={
        <div
          className="font-mono tabular-nums text-[56px] sm:text-[72px] lg:text-[84px] font-semibold leading-none tracking-[-0.04em] text-ink select-none"
          aria-hidden
        >
          404
        </div>
      }
      title="This page could not be found"
      subtitle="The requested portal route does not exist, may have been updated for the current academic term, or contains an incomplete path."
    >
      <div>
        <Typography.Title level={4} className="!m-0 !text-ink !text-[18px] !font-semibold">
          {user ? 'Return to your portal workspace' : 'Portal route unavailable'}
        </Typography.Title>
        <Typography.Paragraph type="secondary" className="!mt-1.5 !mb-0 !text-ink-2 !text-[13px] !leading-normal">
          {user
            ? `Signed in as ${user.name} (${ROLE_LABEL[user.role]}). Continue to your active workspace or use a quick link below.`
            : 'Check the URL address or sign in with your institutional TAR UMT account to access portal services.'}
        </Typography.Paragraph>
      </div>

      <div className="mt-5">
        <div className="text-[12px] font-medium text-ink-2 mb-1.5">Requested path</div>
        <div className="bg-surface-2 border border-line rounded-lg px-3.5 py-2.5">
          <Typography.Text
            copyable={{ text: requestedPath }}
            className="!font-mono !text-[12px] !text-ink break-all"
          >
            {requestedPath}
          </Typography.Text>
        </div>
      </div>

      <Alert
        type="info"
        showIcon
        title={
          user
            ? 'Your active session and academic records remain intact.'
            : 'Protected university portal routes require an authenticated session.'
        }
        className="mt-4 !rounded-lg !text-[13px]"
      />

      <div className="mt-5 flex flex-col gap-2.5">
        {user ? (
          <Button
            type="primary"
            size="large"
            block
            icon={<HomeOutlined />}
            onClick={() => navigate(ROLE_HOME[user.role])}
            className="!h-11 !rounded-lg !text-[14px] !font-medium"
          >
            {`Return to ${ROLE_LABEL[user.role]} portal`}
          </Button>
        ) : (
          <Button
            type="primary"
            size="large"
            block
            icon={<LoginOutlined />}
            onClick={() => navigate('/login')}
            className="!h-11 !rounded-lg !text-[14px] !font-medium"
          >
            Continue to Sign In
          </Button>
        )}

        <Button
          type="default"
          size="large"
          block
          icon={<ArrowLeftOutlined />}
          onClick={handleGoBack}
          className="!h-11 !rounded-lg !bg-surface hover:!bg-fill-strong !border-line-strong !text-ink !text-[14px] !font-medium"
        >
          Go back
        </Button>
      </div>

      {user && (
        <div className="mt-5">
          <Divider
            plain
            className="!mt-0 !mb-3"
            classNames={{
              rail: '!border-line-strong/70',
              content: '!px-2.5',
            }}
          >
            <Tag
              variant="outlined"
              className="!m-0 !inline-flex !items-center !gap-1 !px-2.5 !py-0.5 !rounded-md !text-[12px] !font-medium !bg-surface-2 !border-line-strong !text-ink-2"
            >
              Quick links
            </Tag>
          </Divider>

          <div className="flex flex-col gap-2" role="navigation" aria-label="Portal quick links">
            {quickLinks.map((item) => (
              <Button
                key={item.to}
                type="default"
                block
                iconPlacement="end"
                icon={
                  <RightOutlined
                    className="text-[12px] text-ink-3 transition-transform duration-150 group-hover:translate-x-0.5 group-hover:text-ink"
                    aria-hidden
                  />
                }
                onClick={() => navigate(item.to)}
                className="group !h-10 !px-3.5 !rounded-lg !flex !items-center !justify-between !bg-surface dark:!bg-surface-2/60 hover:!bg-surface-2 dark:hover:!bg-surface-2 !border-line-strong hover:!border-[var(--brand)] !text-ink !text-[13px] !font-medium !shadow-none"
                classNames={{
                  content: 'flex-1 text-left',
                  icon: 'shrink-0 inline-flex items-center justify-center text-ink-3',
                }}
              >
                {item.label}
              </Button>
            ))}
          </div>
        </div>
      )}
    </HandDrawnCampusShell>
  );
};
