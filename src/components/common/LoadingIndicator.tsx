import React from 'react';
import { Spin } from 'antd';

interface LoadingIndicatorProps {
  label?: string;
  fullScreen?: boolean;
}

/** Shared, centered Ant Design progress indicator with an accessible status label. */
export const LoadingIndicator: React.FC<LoadingIndicatorProps> = ({ label = 'Loading', fullScreen = false }) => (
  <div
    role="status"
    aria-live="polite"
    aria-label={label}
    className={
      fullScreen
        ? 'fixed inset-0 z-[100] grid place-items-center bg-canvas/80 backdrop-blur-sm'
        : 'grid min-h-[45vh] w-full place-items-center'
    }
  >
    <Spin size="large" />
  </div>
);
