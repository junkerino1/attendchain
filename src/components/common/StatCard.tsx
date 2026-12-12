import React from 'react';
import { Link } from 'react-router-dom';
import { Card as AntCard, Skeleton, Statistic, Tag } from 'antd';
import type { TagProps } from 'antd';

interface StatCardProps {
  label: string;
  value: string | number;
  /** Short qualifier shown next to the figure, e.g. "+1.2 pts". */
  change?: string | null;
  trend?: 'up' | 'down' | 'neutral' | 'brand';
  /** One line of context below the figure. */
  hint?: string | null;
  /** Optional visual under the figure, typically a <RegisterStrip />. */
  children?: React.ReactNode;
  /** Makes the whole card a link to the page that explains the figure. */
  to?: string;
  /** Show Ant Design skeleton placeholder while KPI value is loading. */
  loading?: boolean;
  /** Accepted for compatibility; metrics no longer carry decorative icons. */
  icon?: React.ReactNode;
  className?: string;
}

const TREND_TAG_COLOR: Record<NonNullable<StatCardProps['trend']>, TagProps['color']> = {
  up: 'success',
  down: 'error',
  brand: 'error',
  neutral: 'default',
};

/**
 * Ant Design v6 KPI card pairing `<Card>` + `<Statistic>` with semantic `<Tag>`
 * trend qualifiers and tabular numerals.
 */
export const StatCard: React.FC<StatCardProps> = ({
  label,
  value,
  change,
  trend = 'neutral',
  hint,
  children,
  to,
  loading = false,
  className = '',
}) => {
  const isLink = Boolean(to) && !loading;
  const card = (
    <AntCard
      hoverable={isLink}
      variant="outlined"
      className={`h-full transition-[border-color,box-shadow] duration-150 ${isLink ? 'hover:border-[var(--brand,#1677ff)]/45' : ''} ${!isLink ? className : ''}`}
      styles={{
        root: {
          backgroundColor: 'var(--surface)',
          borderColor: 'var(--line)',
          borderRadius: 'var(--radius-card, 8px)',
          color: 'var(--ink)',
          boxShadow: '0 1px 2px 0 rgba(0, 0, 0, 0.03)',
        },
        body: {
          padding: '20px',
        },
      }}
    >
      {loading ? (
        <Skeleton active title={{ width: '55%' }} paragraph={{ rows: 1, width: '75%' }} />
      ) : (
        <>
          <Statistic
            title={<span className="t-callout text-ink-2 font-normal">{label}</span>}
            value={value}
            formatter={(v) => v}
            suffix={
              change ? (
                <Tag
                  variant="outlined"
                  color={TREND_TAG_COLOR[trend]}
                  className="font-medium tabular-nums align-middle"
                  style={{ marginInlineEnd: 0, marginInlineStart: 6, fontSize: 12 }}
                >
                  {change}
                </Tag>
              ) : undefined
            }
            styles={{
              title: {
                marginBottom: 8,
                color: 'var(--ink-2)',
                fontSize: 13,
                lineHeight: '18px',
              },
              content: {
                color: 'var(--ink)',
                fontSize: 28,
                lineHeight: '34px',
                fontWeight: 500,
                letterSpacing: '-0.02em',
                fontVariantNumeric: 'tabular-nums',
                display: 'flex',
                flexWrap: 'wrap',
                alignItems: 'baseline',
                gap: '4px',
              },
            }}
          />
          {children && <div className="mt-3">{children}</div>}
          {hint && <div className="t-caption text-ink-3 mt-2">{hint}</div>}
        </>
      )}
    </AntCard>
  );

  if (isLink && to) {
    return (
      <Link
        to={to}
        className={`block h-full no-underline rounded-[var(--radius-card,8px)] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[var(--brand,#1677ff)]/35 ${className}`}
      >
        {card}
      </Link>
    );
  }
  return card;
};
