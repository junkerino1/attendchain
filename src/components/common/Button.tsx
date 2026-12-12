import React from 'react';
import { Link } from 'react-router-dom';
import { LoadingOutlined } from '@ant-design/icons';

type Variant = 'primary' | 'secondary' | 'ghost' | 'danger' | 'success' | 'outline';
type Size = 'sm' | 'md' | 'lg';

export interface ButtonProps extends React.ButtonHTMLAttributes<HTMLButtonElement> {
  variant?: Variant;
  size?: Size;
  href?: string;
  loading?: boolean;
  children: React.ReactNode;
}

/**
 * Ant Design v6 styled action button. Renders `<button>` directly (without an
 * extra inner `<span>`) so accessible labels resolve directly to the native
 * button, using the Register's ink primary action and adaptive touch targets.
 */
export const Button: React.FC<ButtonProps> = ({
  variant = 'primary',
  size = 'md',
  href,
  loading = false,
  disabled,
  children,
  className = '',
  ...props
}) => {
  const base =
    'inline-flex items-center justify-center gap-2 font-medium rounded-[6px] whitespace-nowrap select-none cursor-pointer transition-[background-color,border-color,color,box-shadow,transform] duration-150 active:scale-[0.985] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-focus focus-visible:ring-offset-2 focus-visible:ring-offset-surface disabled:opacity-45 disabled:pointer-events-none';

  const sizes: Record<Size, string> = {
    sm: 'min-h-10 sm:min-h-0 sm:h-8 px-3.5 sm:px-3 text-[14px] sm:text-[13px]',
    md: 'min-h-11 sm:min-h-0 sm:h-9 px-4 text-[15px] sm:text-[14px]',
    lg: 'min-h-12 sm:min-h-10 px-5 text-[15px]',
  };

  const variants: Record<Variant, string> = {
    primary:
      'bg-ink text-on-ink border border-transparent hover:opacity-90',
    secondary:
      'bg-surface-2 text-ink border border-line-strong hover:bg-fill-strong hover:border-[var(--brand,#1677ff)] hover:text-[var(--brand,#1677ff)] shadow-[0_2px_0_rgba(0,0,0,0.02)]',
    outline:
      'bg-surface text-ink border border-line-strong hover:border-[var(--brand,#1677ff)] hover:text-[var(--brand,#1677ff)] shadow-[0_2px_0_rgba(0,0,0,0.02)]',
    ghost:
      'bg-transparent text-ink-2 border border-transparent hover:bg-fill hover:text-ink',
    danger:
      'bg-attention text-white dark:text-[#17181c] border border-transparent hover:opacity-90 shadow-[0_2px_0_rgba(255,38,5,0.06)]',
    success:
      'bg-present text-white dark:text-[#17181c] border border-transparent hover:opacity-90 shadow-[0_2px_0_rgba(26,122,57,0.08)]',
  };

  const classes = `${base} ${sizes[size]} ${variants[variant]} ${className}`;

  if (href) {
    if (href.startsWith('http')) {
      return (
        <a
          href={href}
          className={classes}
          target="_blank"
          rel="noreferrer"
          aria-label={props['aria-label']}
          title={props.title}
          id={props.id}
        >
          {loading && <LoadingOutlined spin aria-hidden="true" />}
          {children}
        </a>
      );
    }
    return (
      <Link
        to={href}
        className={classes}
        aria-label={props['aria-label']}
        title={props.title}
        id={props.id}
      >
        {loading && <LoadingOutlined spin aria-hidden="true" />}
        {children}
      </Link>
    );
  }

  return (
    <button
      type="button"
      className={classes}
      disabled={disabled || loading}
      aria-busy={loading || undefined}
      {...props}
    >
      {loading && <LoadingOutlined spin aria-hidden="true" />}
      {children}
    </button>
  );
};
