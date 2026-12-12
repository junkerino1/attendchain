import React from 'react';
import { Tag } from 'antd';
import type { TagProps } from 'antd';

type Variant = 'brand' | 'success' | 'danger' | 'warning' | 'info' | 'neutral';

interface BadgeProps extends React.HTMLAttributes<HTMLSpanElement> {
  /**
   * `success` = present / approved, `warning` = late / pending, `danger` = absent / at risk,
   * `brand` = primary blue accent, `info` = informational geekblue, `neutral` = default.
   */
  variant?: Variant;
  size?: 'sm' | 'md';
  children: React.ReactNode;
}

const TAG_COLOR: Record<Variant, TagProps['color']> = {
  success: 'success',
  warning: 'warning',
  danger: 'error',
  brand: 'blue',
  info: 'geekblue',
  neutral: 'default',
};

export const Badge: React.FC<BadgeProps> = ({
  variant = 'neutral',
  size = 'md',
  children,
  className = '',
  style,
  color: _ignoredColor,
  ...props
}) => {
  const sizeClass =
    size === 'sm'
      ? 'h-5 px-1.5 text-[12px] leading-[18px]'
      : 'h-6 px-2 text-[12px] leading-[22px]';

  const neutralStyle =
    variant === 'neutral'
      ? 'bg-surface-2 text-ink-2 border-line-strong dark:bg-fill dark:text-ink-2 dark:border-line'
      : '';

  return (
    <Tag
      variant="outlined"
      color={TAG_COLOR[variant]}
      className={`inline-flex items-center gap-1 rounded-[6px] font-medium whitespace-nowrap tabular-nums m-0 ${sizeClass} ${neutralStyle} ${className}`}
      style={{ marginInlineEnd: 0, fontSize: 12, ...style }}
      {...props}
    >
      {children}
    </Tag>
  );
};
