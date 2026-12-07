import React from 'react';
import { Link } from 'react-router-dom';
import { Empty } from 'antd';
import { RightOutlined } from '@ant-design/icons';

/**
 * Small layout primitives shared across pages, backed by Ant Design v6 aesthetics.
 */

/** Label/value pairs, e.g. course details. Stacks cleanly on mobile (< sm). */
export const KeyValueList: React.FC<{
  items: { label: string; value: React.ReactNode }[];
  className?: string;
}> = ({ items, className = '' }) => (
  <dl className={`divide-y divide-line m-0 ${className}`}>
    {items.map((it) => (
      <div
        key={it.label}
        className="flex flex-col sm:flex-row sm:items-baseline sm:justify-between gap-1 sm:gap-4 py-2.5"
      >
        <dt className="t-callout text-ink-2 shrink-0">{it.label}</dt>
        <dd className="t-body text-ink sm:text-right break-words min-w-0 m-0">{it.value}</dd>
      </div>
    ))}
  </dl>
);

/** Shown when a list has nothing in it. Uses Ant Design Empty with next-step actions. */
export const EmptyState: React.FC<{
  title: string;
  message?: string;
  action?: React.ReactNode;
}> = ({ title, message, action }) => (
  <div className="py-8 sm:py-10 px-5 sm:px-6">
    <Empty
      image={Empty.PRESENTED_IMAGE_SIMPLE}
      styles={{
        image: { height: 48, marginBottom: 12 },
        description: { margin: 0 },
      }}
      description={
        <div className="max-w-md mx-auto">
          <p className="t-headline text-ink m-0">{title}</p>
          {message && <p className="t-callout text-ink-2 mt-1.5 mb-0">{message}</p>}
        </div>
      }
    >
      {action && (
        <div className="mt-2 flex flex-wrap items-center justify-center gap-2">{action}</div>
      )}
    </Empty>
  </div>
);

/** A tappable row inside a Card with `padding="p-0"`. */
export const LinkRow: React.FC<{
  to: string;
  title: React.ReactNode;
  detail?: React.ReactNode;
  trailing?: React.ReactNode;
}> = ({ to, title, detail, trailing }) => (
  <Link
    to={to}
    className="min-h-12 flex items-center gap-3 sm:gap-4 px-5 py-3.5 border-b border-line last:border-b-0 hover:bg-fill active:bg-fill-strong transition-colors no-underline"
  >
    <div className="min-w-0 flex-1">
      <div className="t-body text-ink truncate">{title}</div>
      {detail && <div className="t-callout text-ink-2 truncate mt-0.5">{detail}</div>}
    </div>
    {trailing}
    <RightOutlined className="text-[12px] text-ink-3 shrink-0" aria-hidden />
  </Link>
);

/** Inline monospace typography for IDs, codes and hashes. */
export const Code: React.FC<{ children: React.ReactNode; className?: string }> = ({
  children,
  className = '',
}) => (
  <code className={`font-mono text-[13px] tabular-nums rounded-[4px] bg-fill px-1.5 py-0.5 ${className}`}>
    {children}
  </code>
);

/** Shortens a long hash: 0x8f3a…91c2 */
export const shortHash = (hash: string, head = 6, tail = 4) =>
  hash.length > head + tail + 1 ? `${hash.slice(0, head)}…${hash.slice(-tail)}` : hash;
