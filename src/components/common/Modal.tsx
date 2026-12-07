import React from 'react';
import { Modal as AntModal } from 'antd';

interface ModalProps {
  isOpen: boolean;
  onClose: () => void;
  title?: React.ReactNode;
  subtitle?: React.ReactNode;
  children: React.ReactNode;
  maxWidth?: string;
}

const WIDTH_BY_CLASS: Record<string, number> = {
  'max-w-sm': 420,
  'max-w-md': 480,
  'max-w-lg': 560,
  'max-w-xl': 640,
  'max-w-2xl': 720,
  'max-w-3xl': 820,
  'max-w-4xl': 960,
  'max-w-5xl': 1080,
};

/**
 * Ant Design v6 centered dialog with responsive viewport width bounds,
 * safe-area vertical scrolling on mobile, and clean header/body styling.
 */
export const Modal: React.FC<ModalProps> = ({
  isOpen,
  onClose,
  title,
  subtitle,
  children,
  maxWidth = 'max-w-lg',
}) => {
  const modalWidth = WIDTH_BY_CLASS[maxWidth] ?? 560;

  const modalTitle =
    title || subtitle ? (
      <div className="min-w-0 pr-6">
        {title && <div className="t-title text-ink font-semibold">{title}</div>}
        {subtitle && <p className="t-callout text-ink-2 mt-1 mb-0 font-normal">{subtitle}</p>}
      </div>
    ) : undefined;

  return (
    <AntModal
      open={isOpen}
      onCancel={onClose}
      title={modalTitle}
      footer={null}
      centered
      destroyOnHidden
      width={modalWidth}
      style={{ maxWidth: 'calc(100vw - 24px)' }}
      styles={{
        container: {
          backgroundColor: 'var(--surface)',
          color: 'var(--ink)',
          borderRadius: 12,
          border: '1px solid var(--line)',
          padding: '20px 24px',
          boxShadow: '0 20px 50px rgba(0, 0, 0, 0.16)',
        },
        header: {
          backgroundColor: 'var(--surface)',
          marginBottom: 12,
          padding: 0,
        },
        body: {
          maxHeight: 'calc(100dvh - 140px)',
          overflowY: 'auto',
          paddingTop: 4,
          color: 'var(--ink)',
        },
        mask: {
          backdropFilter: 'blur(2px)',
        },
      }}
    >
      {children}
    </AntModal>
  );
};
