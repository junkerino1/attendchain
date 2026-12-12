import React from 'react';
import { Skeleton, Spin } from 'antd';

export interface LoadingIndicatorProps {
  label?: string;
  fullScreen?: boolean;
  compact?: boolean;
  size?: 'small' | 'medium' | 'large';
  className?: string;
}

/** Shared, centered Ant Design progress indicator with an accessible status label. */
export const LoadingIndicator: React.FC<LoadingIndicatorProps> = ({
  label = 'Loading',
  fullScreen = false,
  compact = false,
  size = 'large',
  className = '',
}) => {
  const layoutClass = fullScreen
    ? 'fixed inset-0 z-[100] flex flex-col items-center justify-center gap-3 bg-canvas/80 backdrop-blur-sm'
    : compact
      ? 'flex flex-col items-center justify-center gap-2.5 w-full py-8 min-h-[120px]'
      : 'flex flex-col items-center justify-center gap-3 w-full min-h-[45vh]';

  return (
    <div
      role="status"
      aria-live="polite"
      aria-label={label || 'Loading'}
      className={`${layoutClass} ${className}`.trim()}
    >
      <Spin size={size} />
      {label ? <span className="t-callout text-ink-2">{label}</span> : null}
    </div>
  );
};

export interface LoadingOverlayProps {
  spinning: boolean;
  label?: string;
  children: React.ReactNode;
  className?: string;
}

/** Ant Design nested spin overlay for refreshing sections without unmounting content. */
export const LoadingOverlay: React.FC<LoadingOverlayProps> = ({
  spinning,
  label,
  children,
  className = '',
}) => (
  <Spin spinning={spinning} description={label} delay={120} className={className}>
    {children}
  </Spin>
);

export interface SectionSkeletonProps {
  rows?: number;
  title?: boolean;
  avatar?: boolean;
  className?: string;
}

/** Ant Design animated skeleton placeholder for loading cards and content sections. */
export const SectionSkeleton: React.FC<SectionSkeletonProps> = ({
  rows = 4,
  title = true,
  avatar = false,
  className = '',
}) => <Skeleton active title={title} avatar={avatar} paragraph={{ rows }} className={className} />;
