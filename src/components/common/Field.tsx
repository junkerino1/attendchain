import React, { useId } from 'react';
import { Input } from 'antd';
import { PopUpSelect, PopUpOption } from './PopUpSelect';

/**
 * Form controls powered by Ant Design v6 inputs and Select with a visible label,
 * optional hint, and inline error feedback.
 */

interface FieldShellProps {
  label: string;
  hint?: React.ReactNode;
  error?: string | null;
  id: string;
  className?: string;
  children: React.ReactNode;
}

const FieldShell: React.FC<FieldShellProps> = ({ label, hint, error, id, className = '', children }) => (
  <div className={className}>
    <label htmlFor={id} className="block t-callout font-medium text-ink mb-1.5">
      {label}
    </label>
    {children}
    {error ? (
      <p id={`${id}-msg`} className="t-caption text-attention mt-1.5 mb-0">
        {error}
      </p>
    ) : hint ? (
      <p id={`${id}-msg`} className="t-caption text-ink-3 mt-1.5 mb-0">
        {hint}
      </p>
    ) : null}
  </div>
);

type InputProps = React.InputHTMLAttributes<HTMLInputElement> & {
  label: string;
  hint?: React.ReactNode;
  error?: string | null;
  wrapperClassName?: string;
  leadingIcon?: React.ReactNode;
};

export const TextField: React.FC<InputProps> = ({
  label,
  hint,
  error,
  wrapperClassName,
  leadingIcon,
  className = '',
  size: htmlSize,
  prefix: _nativePrefix,
  style,
  ...props
}) => {
  const id = useId();

  return (
    <FieldShell label={label} hint={hint} error={error} id={id} className={wrapperClassName}>
      <Input
        id={id}
        size="large"
        htmlSize={htmlSize}
        prefix={leadingIcon}
        status={error ? 'error' : undefined}
        aria-invalid={Boolean(error) || undefined}
        aria-describedby={hint || error ? `${id}-msg` : undefined}
        className={`w-full min-h-11 sm:min-h-[38px] rounded-[6px] text-[16px] sm:text-[14px] [.dark_&]:!bg-[var(--surface)] [.dark_&]:!border-[var(--line-strong)] [.dark_&]:!text-[var(--ink)] ${className}`}
        classNames={{
          input: 'text-[16px] sm:text-[14px] text-ink placeholder:text-ink-3 bg-transparent',
          prefix: 'text-ink-3 mr-1',
        }}
        style={style}
        {...props}
      />
    </FieldShell>
  );
};

type SelectProps = React.SelectHTMLAttributes<HTMLSelectElement> & {
  label: string;
  hint?: React.ReactNode;
  error?: string | null;
  wrapperClassName?: string;
};

export const SelectField: React.FC<SelectProps> = ({
  label,
  hint,
  error,
  wrapperClassName,
  className = '',
  children,
  value,
  onChange,
  disabled,
}) => {
  const id = useId();

  // Extract `<option>` children so every SelectField renders Ant Design Select via PopUpSelect
  const options: PopUpOption[] = [];
  React.Children.forEach(children, (child) => {
    if (React.isValidElement<{ value?: string | number; disabled?: boolean; children?: React.ReactNode }>(child)) {
      const optValue = String(child.props.value ?? '');
      const rawLabel = React.Children.toArray(child.props.children).join('');
      options.push({
        value: optValue,
        label: rawLabel || optValue,
        disabled: Boolean(child.props.disabled),
      });
    }
  });

  const currentVal = value !== undefined ? String(value) : options[0]?.value ?? '';

  const handleSelectChange = (nextVal: string) => {
    if (!onChange) return;
    const syntheticEvent = {
      target: { value: nextVal },
      currentTarget: { value: nextVal },
    } as React.ChangeEvent<HTMLSelectElement>;
    onChange(syntheticEvent);
  };

  return (
    <FieldShell label={label} hint={hint} error={error} id={id} className={wrapperClassName}>
      <PopUpSelect
        id={id}
        value={currentVal}
        options={options}
        onChange={handleSelectChange}
        ariaLabel={label}
        ariaDescribedBy={hint || error ? `${id}-msg` : undefined}
        disabled={disabled}
        hasError={Boolean(error)}
        className={className}
      />
    </FieldShell>
  );
};

type TextAreaProps = React.TextareaHTMLAttributes<HTMLTextAreaElement> & {
  label: string;
  hint?: React.ReactNode;
  error?: string | null;
  wrapperClassName?: string;
};

export const TextArea: React.FC<TextAreaProps> = ({
  label,
  hint,
  error,
  wrapperClassName,
  className = '',
  rows = 3,
  ...props
}) => {
  const id = useId();
  const hasResizeObserver = typeof ResizeObserver !== 'undefined';

  return (
    <FieldShell label={label} hint={hint} error={error} id={id} className={wrapperClassName}>
      {hasResizeObserver ? (
        <Input.TextArea
          id={id}
          rows={rows}
          status={error ? 'error' : undefined}
          aria-invalid={Boolean(error) || undefined}
          aria-describedby={hint || error ? `${id}-msg` : undefined}
          className={`w-full rounded-[6px] text-[16px] sm:text-[14px] [.dark_&]:!bg-[var(--surface)] [.dark_&]:!border-[var(--line-strong)] [.dark_&]:!text-[var(--ink)] ${className}`}
          classNames={{
            textarea: 'text-[16px] sm:text-[14px] text-ink placeholder:text-ink-3 min-h-24',
          }}
          {...props}
        />
      ) : (
        <textarea
          id={id}
          rows={rows}
          aria-invalid={Boolean(error) || undefined}
          aria-describedby={hint || error ? `${id}-msg` : undefined}
          className={`ant-input w-full min-h-24 rounded-[6px] bg-surface border ${
            error ? 'border-attention' : 'border-line-strong'
          } px-3 py-2 text-[16px] sm:text-[14px] text-ink placeholder:text-ink-3 transition-colors hover:border-[var(--brand,#1677ff)] focus:outline-none focus:border-[var(--brand,#1677ff)] focus:ring-2 focus:ring-[var(--brand,#1677ff)]/20 disabled:opacity-50 resize-y ${className}`}
          {...props}
        />
      )}
    </FieldShell>
  );
};

/** Bottom bar for a form: stacks full-width on mobile for thumb reach, row on desktop. */
export const FormActions: React.FC<{ children: React.ReactNode; className?: string }> = ({ children, className = '' }) => (
  <div className={`pt-5 mt-6 border-t border-line flex flex-col-reverse sm:flex-row sm:items-center sm:justify-end gap-2.5 sm:gap-2 [&>*]:w-full sm:[&>*]:w-auto ${className}`}>
    {children}
  </div>
);
