import React, { useMemo } from 'react';
import { useLocation, useNavigate } from 'react-router-dom';
import { Alert, Button, Collapse, Tag, Typography } from 'antd';
import {
  BugOutlined,
  ExclamationCircleOutlined,
  HomeOutlined,
  LoginOutlined,
  ReloadOutlined,
} from '@ant-design/icons';
import { HandDrawnCampusShell } from '../../components/common/HandDrawnCampusShell';

type SupportedErrorCode = 500 | 502 | 503 | 403;

export interface ServerErrorPageProps {
  statusCode?: SupportedErrorCode;
  title?: string;
  description?: string;
  errorDetail?: string | null;
  requestId?: string | null;
  onRetry?: () => void;
  standalone?: boolean;
}

interface ErrorLocationState {
  statusCode?: unknown;
  title?: string;
  description?: string;
  errorDetail?: string | null;
  requestId?: string | null;
}

interface StatusCopy {
  badgeText: string;
  defaultTitle: string;
  defaultDescription: string;
  cardHeading: string;
  cardSummary: string;
  alertTitle: string;
}

const STATUS_META: Record<SupportedErrorCode, StatusCopy> = {
  500: {
    badgeText: 'HTTP 500 · Server error',
    defaultTitle: 'Something went wrong on our end',
    defaultDescription:
      'The portal encountered an unexpected error while rendering or fetching this view. Your session and academic records remain intact.',
    cardHeading: 'Unable to complete request',
    cardSummary:
      'Retry the current page or return to your portal home. Share the diagnostic reference below if you report this issue.',
    alertTitle: 'An unexpected error interrupted this portal view.',
  },
  502: {
    badgeText: 'HTTP 502 · Bad gateway',
    defaultTitle: 'Upstream service unavailable',
    defaultDescription:
      'The portal received an invalid or incomplete response from the academic backend service. Please try again shortly.',
    cardHeading: 'Gateway interruption',
    cardSummary:
      'A temporary network or upstream interruption prevented the request from completing.',
    alertTitle: 'The upstream university service did not respond as expected.',
  },
  503: {
    badgeText: 'HTTP 503 · Service unavailable',
    defaultTitle: 'Portal service temporarily unavailable',
    defaultDescription:
      'The academic attendance portal is temporarily overloaded or undergoing scheduled maintenance.',
    cardHeading: 'Service temporarily paused',
    cardSummary:
      'Wait a moment and retry loading the view, or navigate back to the portal home.',
    alertTitle: 'The service is temporarily unavailable to handle this request.',
  },
  403: {
    badgeText: 'HTTP 403 · Access restricted',
    defaultTitle: 'Access to this resource is restricted',
    defaultDescription:
      'Your signed-in institutional role does not have permission to view or modify this page.',
    cardHeading: 'Authorisation required',
    cardSummary:
      'Return to your assigned portal workspace or sign in using an authorised university account.',
    alertTitle: 'Insufficient permissions for the requested resource.',
  },
};

const normalizeStatusCode = (value: unknown): SupportedErrorCode | undefined => {
  if (value === 500 || value === 502 || value === 503 || value === 403) {
    return value;
  }
  return undefined;
};

interface ServerErrorViewProps extends ServerErrorPageProps {
  onNavigate: (path: string) => void;
}

const ServerErrorView: React.FC<ServerErrorViewProps> = ({
  statusCode = 500,
  title,
  description,
  errorDetail,
  requestId,
  onRetry,
  onNavigate,
}) => {
  const resolvedCode = normalizeStatusCode(statusCode) ?? 500;
  const meta = STATUS_META[resolvedCode];
  const resolvedTitle = title?.trim() ? title : meta.defaultTitle;
  const resolvedDescription = description?.trim() ? description : meta.defaultDescription;
  const resolvedDetail = errorDetail?.trim() ? errorDetail.trim() : null;
  const resolvedRequestId = requestId?.trim() ? requestId.trim() : null;

  const utcTimestamp = useMemo(() => new Date().toISOString(), []);

  const hasDiagnostics = Boolean(resolvedDetail || resolvedRequestId);
  const diagnosticReport = useMemo(
    () =>
      [
        `Status: HTTP ${resolvedCode}`,
        `Timestamp (UTC): ${utcTimestamp}`,
        resolvedRequestId ? `Request ID: ${resolvedRequestId}` : null,
        resolvedDetail ? `Detail:\n${resolvedDetail}` : null,
      ]
        .filter(Boolean)
        .join('\n'),
    [resolvedCode, utcTimestamp, resolvedRequestId, resolvedDetail]
  );

  const handleRetry = () => {
    if (onRetry) {
      onRetry();
      return;
    }
    window.location.reload();
  };

  return (
    <HandDrawnCampusShell
      pageTitle={`${resolvedCode} · TAR UMT Academic Portal`}
      statusTag={
        <Tag
          variant="outlined"
          color="error"
          icon={<ExclamationCircleOutlined />}
          className="w-fit !m-0 !px-2.5 !py-0.5 !text-[12px] !font-mono !font-medium !rounded-md !bg-surface/85 dark:!bg-surface/80 backdrop-blur-md"
        >
          {meta.badgeText}
        </Tag>
      }
      leftExtra={
        <div
          className="font-mono tabular-nums text-[56px] sm:text-[72px] lg:text-[84px] font-semibold leading-none tracking-[-0.04em] text-ink select-none"
          aria-hidden
        >
          {resolvedCode}
        </div>
      }
      title={resolvedTitle}
      subtitle={resolvedDescription}
    >
      <div>
        <Typography.Title level={4} className="!m-0 !text-ink !text-[18px] !font-semibold">
          {meta.cardHeading}
        </Typography.Title>
        <Typography.Paragraph type="secondary" className="!mt-1.5 !mb-0 !text-ink-2 !text-[13px] !leading-normal">
          {meta.cardSummary}
        </Typography.Paragraph>
      </div>

      <Alert
        type="error"
        showIcon
        role="alert"
        title={meta.alertTitle}
        className="mt-4 !rounded-lg !text-[13px]"
      />

      {hasDiagnostics && (
        <Collapse
          size="small"
          className="mt-4 !bg-surface-2/80 !border-line-strong !rounded-lg"
          items={[
            {
              key: 'diagnostics',
              label: (
                <span className="inline-flex items-center gap-2 text-[13px] font-medium text-ink-2">
                  <BugOutlined aria-hidden />
                  <span>Technical diagnostics</span>
                </span>
              ),
              children: (
                <div className="space-y-2.5 text-[12px]">
                  <div className="flex items-center justify-between gap-2">
                    <span className="text-ink-2 font-medium">Diagnostic bundle</span>
                    <Typography.Text
                      copyable={{ text: diagnosticReport }}
                      className="!font-mono !text-[12px] !text-ink-2"
                    >
                      Copy all
                    </Typography.Text>
                  </div>

                  <div className="space-y-1 font-mono text-[12px]">
                    <div className="text-ink-2">
                      <span className="text-ink-3">UTC: </span>
                      <span className="text-ink tabular-nums">{utcTimestamp}</span>
                    </div>
                    {resolvedRequestId && (
                      <div className="text-ink-2 break-all">
                        <span className="text-ink-3">Request ID: </span>
                        <Typography.Text
                          copyable={{ text: resolvedRequestId }}
                          className="!font-mono !text-[12px] !text-ink"
                        >
                          {resolvedRequestId}
                        </Typography.Text>
                      </div>
                    )}
                  </div>

                  {resolvedDetail && (
                    <pre className="m-0 p-2.5 rounded-md bg-surface border border-line font-mono text-[12px] leading-relaxed text-ink-2 whitespace-pre-wrap break-all max-h-40 overflow-y-auto">
                      {resolvedDetail}
                    </pre>
                  )}
                </div>
              ),
            },
          ]}
        />
      )}

      <div className="mt-5 flex flex-col gap-2.5">
        <Button
          type="primary"
          size="large"
          block
          icon={<ReloadOutlined />}
          onClick={handleRetry}
          className="!h-11 !rounded-lg !text-[14px] !font-medium"
        >
          Try again
        </Button>

        <div className="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
          <Button
            type="default"
            size="large"
            block
            icon={<HomeOutlined />}
            onClick={() => onNavigate('/')}
            className="!h-11 !rounded-lg !bg-surface hover:!bg-fill-strong !border-line-strong !text-ink !text-[14px] !font-medium"
          >
            Return to portal
          </Button>
          <Button
            type="default"
            size="large"
            block
            icon={<LoginOutlined />}
            onClick={() => onNavigate('/login')}
            className="!h-11 !rounded-lg !bg-surface hover:!bg-fill-strong !border-line-strong !text-ink !text-[14px] !font-medium"
          >
            Sign in page
          </Button>
        </div>
      </div>
    </HandDrawnCampusShell>
  );
};

const StandaloneServerError: React.FC<ServerErrorPageProps> = (props) => (
  <ServerErrorView
    {...props}
    onNavigate={(path) => {
      window.location.assign(path);
    }}
  />
);

const RoutedServerError: React.FC<ServerErrorPageProps> = (props) => {
  const location = useLocation();
  const navigate = useNavigate();
  const state = (location.state as ErrorLocationState | null) ?? null;

  return (
    <ServerErrorView
      statusCode={props.statusCode ?? normalizeStatusCode(state?.statusCode) ?? 500}
      title={props.title ?? state?.title}
      description={props.description ?? state?.description}
      errorDetail={props.errorDetail !== undefined ? props.errorDetail : state?.errorDetail}
      requestId={props.requestId !== undefined ? props.requestId : state?.requestId}
      onRetry={props.onRetry}
      onNavigate={(path) => navigate(path)}
    />
  );
};

/**
 * Semantic error page supporting 500/502/503/403 states, both inside React Router
 * (`/500`, `/error` with `location.state`) and standalone inside `AppErrorBoundary`.
 */
export const ServerErrorPage: React.FC<ServerErrorPageProps> = (props) =>
  props.standalone ? <StandaloneServerError {...props} /> : <RoutedServerError {...props} />;
