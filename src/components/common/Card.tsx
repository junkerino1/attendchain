import React from 'react';
import { Card as AntCard } from 'antd';

interface CardProps extends Omit<React.HTMLAttributes<HTMLDivElement>, 'title'> {
  title?: React.ReactNode;
  subtitle?: React.ReactNode;
  actions?: React.ReactNode;
  footer?: React.ReactNode;
  /** Padding for the body. Use `p-0` when the body is a full-bleed table or list. */
  padding?: string;
  children?: React.ReactNode;
}

/**
 * Ant Design v6 outlined card surface with optional header subtitle,
 * responsive header actions, custom body padding, and footer strip.
 */
export const Card: React.FC<CardProps> = ({
  title,
  subtitle,
  actions,
  footer,
  padding = 'p-5',
  children,
  className = '',
  style,
  ...props
}) => {
  const hasHeader = Boolean(title || subtitle || actions);
  const hasBody = React.Children.toArray(children).length > 0;
  const hasContent = hasBody || Boolean(footer);

  const headerTitle =
    title || subtitle ? (
      <div className="min-w-0">
        {title && <h2 className="t-headline text-ink m-0">{title}</h2>}
        {subtitle && <p className="t-callout text-ink-2 mt-0.5 mb-0 font-normal">{subtitle}</p>}
      </div>
    ) : undefined;

  return (
    <AntCard
      variant="outlined"
      title={headerTitle}
      extra={actions ? <div className="flex items-center gap-2 shrink-0 flex-wrap">{actions}</div> : undefined}
      className={`overflow-hidden ${className}`}
      classNames={{
        header: hasHeader
          ? '[&_.ant-card-head-wrapper]:flex-wrap [&_.ant-card-head-wrapper]:gap-x-3 [&_.ant-card-head-wrapper]:gap-y-2'
          : undefined,
      }}
      styles={{
        root: {
          backgroundColor: 'var(--surface)',
          borderColor: 'var(--line)',
          borderRadius: 'var(--radius-card, 8px)',
          color: 'var(--ink)',
          boxShadow: '0 1px 2px 0 rgba(0, 0, 0, 0.03)',
          ...style,
        },
        header: hasHeader
          ? {
              padding: '14px 20px',
              minHeight: 'auto',
              borderBottom: hasContent ? '1px solid var(--line)' : 'none',
              background: 'transparent',
            }
          : undefined,
        title: {
          whiteSpace: 'normal',
          flex: '1 1 200px',
          minWidth: 0,
          padding: 0,
        },
        extra: {
          padding: 0,
          marginInlineStart: 'auto',
          maxWidth: '100%',
        },
        body: {
          padding: 0,
          ...(footer || className.includes('flex')
            ? { display: 'flex', flexDirection: 'column', flex: 1, minWidth: 0 }
            : {}),
        },
      }}
      {...props}
    >
      {hasContent ? (
        <>
          {hasBody && <div className={`min-w-0 ${padding}`}>{children}</div>}
          {footer && (
            <footer className="px-5 py-3 border-t border-line bg-surface-2">{footer}</footer>
          )}
        </>
      ) : null}
    </AntCard>
  );
};
