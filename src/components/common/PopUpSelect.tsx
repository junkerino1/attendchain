import React, { useId } from 'react';
import { Select } from 'antd';
import type { SelectProps } from 'antd';

export interface PopUpOption {
  value: string;
  label: string;
  detail?: string;
  disabled?: boolean;
}

/** Multiple-selection counterpart for staff rosters and other compact pickers. */
export const MultiPopUpSelect: React.FC<{
  id?: string; value: string[]; options: PopUpOption[]; onChange: (value: string[]) => void;
  ariaLabel: string; disabled?: boolean;
}> = ({ id, value, options, onChange, ariaLabel, disabled }) => (
  <Select<string[]> id={id} mode="multiple" value={value} options={options} onChange={onChange}
    aria-label={ariaLabel} disabled={disabled} placeholder="Select tutors…" size="large"
    optionFilterProp="label" className="w-full min-w-0" popupMatchSelectWidth
    styles={{ popup: { root: { maxWidth: 'calc(100vw - 24px)' } } }} />
);

interface PopUpSelectProps {
  id?: string;
  value: string;
  options: PopUpOption[];
  onChange: (value: string) => void;
  ariaLabel?: string;
  ariaDescribedBy?: string;
  placement?: 'bottom' | 'top';
  align?: 'left' | 'right';
  size?: 'sm' | 'md';
  variant?: 'surface' | 'subtle';
  disabled?: boolean;
  hasError?: boolean;
  className?: string;
  menuClassName?: string;
}

/**
 * Ant Design v6 Select wrapper preserving the project's full PopUpSelect API
 * across forms, filter bars, and toolbars with dark-mode safety and mobile-safe
 * popup width bounds.
 */
export const PopUpSelect: React.FC<PopUpSelectProps> = ({
  id,
  value,
  options,
  onChange,
  ariaLabel,
  ariaDescribedBy,
  placement = 'bottom',
  align = 'left',
  size = 'md',
  variant = 'surface',
  disabled = false,
  hasError = false,
  className = '',
  menuClassName = '',
}) => {
  const fallbackId = useId();
  const controlId = id || fallbackId;

  const selectPlacement: SelectProps['placement'] =
    placement === 'top'
      ? align === 'right'
        ? 'topRight'
        : 'topLeft'
      : align === 'right'
        ? 'bottomRight'
        : 'bottomLeft';

  const hasMatchingOption = options.some((opt) => opt.value === value);
  const resolvedValue = hasMatchingOption ? value : value === '' ? undefined : value;

  const widthClass = /\bw-/.test(className) ? '' : 'w-full';
  const heightClass = size === 'sm' ? 'min-h-10 items-center sm:min-h-0' : 'min-h-11 items-center sm:min-h-0';
  const darkSurfaceClass =
    variant === 'subtle'
      ? '[.dark_&]:!bg-[var(--surface-2)] [.dark_&]:!border-[var(--line)] [.dark_&]:!text-[var(--ink)]'
      : '[.dark_&]:!bg-[var(--surface)] [.dark_&]:!border-[var(--line-strong)] [.dark_&]:!text-[var(--ink)]';

  return (
    <Select<string, PopUpOption>
      id={controlId}
      value={resolvedValue}
      placeholder="Select…"
      options={options}
      onChange={(nextValue) => onChange(String(nextValue ?? ''))}
      disabled={disabled}
      status={hasError ? 'error' : undefined}
      variant={variant === 'subtle' ? 'filled' : 'outlined'}
      size={size === 'sm' ? 'middle' : 'large'}
      placement={selectPlacement}
      popupMatchSelectWidth={false}
      aria-label={ariaLabel}
      aria-describedby={ariaDescribedBy}
      className={`${widthClass} max-w-full min-w-0 ${heightClass} ${darkSurfaceClass} ${className}`}
      classNames={{
        popup: {
          root: menuClassName || undefined,
        },
      }}
      styles={{
        popup: {
          root: {
            maxWidth: 'calc(100vw - 24px)',
          },
        },
      }}
      optionRender={(option) => (
        <div className="flex items-baseline justify-between gap-2 min-w-0">
          <span className="truncate">{option.data.label}</span>
          {option.data.detail && (
            <span className="text-[12px] text-ink-3 shrink-0">{option.data.detail}</span>
          )}
        </div>
      )}
    />
  );
};
