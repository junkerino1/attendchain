import React from 'react';
import { CheckCircleFilled, CloseCircleFilled, CloseOutlined, InfoCircleFilled } from '@ant-design/icons';
import { useToast } from '../../context/ToastContext';

/**
 * Ant Design floating notification cards with semantic status icons and
 * mobile positioning safely above MobileTabBar.
 */
export const ToastContainer: React.FC = () => {
  const { toasts, removeToast } = useToast();

  return (
    <div
      aria-live="polite"
      className="fixed bottom-20 lg:bottom-5 left-4 right-4 sm:left-auto sm:right-5 z-50 flex flex-col gap-2.5 sm:w-[min(380px,calc(100vw-40px))] pointer-events-none pb-[env(safe-area-inset-bottom)]"
    >
      {toasts.map((toast) => (
        <div
          key={toast.id}
          className="pointer-events-auto animate-rise flex items-start gap-3 px-4 py-3.5 rounded-[8px] bg-surface text-ink border border-line shadow-[0_6px_16px_0_rgba(0,0,0,0.08),0_3px_6px_-4px_rgba(0,0,0,0.12),0_9px_28px_8px_rgba(0,0,0,0.05)]"
        >
          {toast.type === 'error' ? (
            <CloseCircleFilled
              className="text-[18px] mt-0.5 shrink-0 text-[var(--attention,#ff4d4f)]"
              aria-hidden
            />
          ) : toast.type === 'success' ? (
            <CheckCircleFilled
              className="text-[18px] mt-0.5 shrink-0 text-[var(--present,#52c41a)]"
              aria-hidden
            />
          ) : (
            <InfoCircleFilled
              className="text-[18px] mt-0.5 shrink-0 text-[var(--brand,#1677ff)]"
              aria-hidden
            />
          )}
          <p className="t-callout font-medium text-ink flex-1 m-0 leading-snug">{toast.message}</p>
          <button
            type="button"
            onClick={() => removeToast(toast.id)}
            aria-label="Dismiss"
            className="w-7 h-7 -mr-1 -mt-0.5 rounded-[6px] inline-flex items-center justify-center text-ink-3 hover:text-ink hover:bg-fill cursor-pointer shrink-0 transition-colors"
          >
            <CloseOutlined className="text-[12px]" aria-hidden />
          </button>
        </div>
      ))}
    </div>
  );
};
