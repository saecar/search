import * as React from 'react';
import { cn } from '@/lib/cn';

export interface FormFieldProps {
  id: string;
  label: string;
  required?: boolean;
  hint?: string;
  error?: string;
  className?: string;
  children: React.ReactElement<{
    id?: string;
    'aria-describedby'?: string;
    'aria-invalid'?: boolean;
  }>;
}

export function FormField({
  id,
  label,
  required = false,
  hint,
  error,
  className,
  children,
}: FormFieldProps): React.ReactElement {
  const hintId = hint ? `${id}-hint` : undefined;
  const errorId = error ? `${id}-error` : undefined;
  const describedBy = [hintId, errorId].filter(Boolean).join(' ') || undefined;

  return (
    <div className={cn('flex flex-col gap-1.5', className)}>
      <label
        htmlFor={id}
        className="text-sm leading-5 font-medium text-[var(--text-primary)]"
      >
        {label}
        {required ? (
          <span className="ml-1 text-[var(--status-danger-text)]" aria-hidden="true">
            *
          </span>
        ) : null}
      </label>

      {React.cloneElement(children, {
        id,
        'aria-describedby': describedBy,
        'aria-invalid': error ? true : children.props['aria-invalid'],
      })}

      {hint ? (
        <p id={hintId} className="text-sm leading-5 text-[var(--text-secondary)]">
          {hint}
        </p>
      ) : null}

      {error ? (
        <p
          id={errorId}
          role="alert"
          className="text-sm leading-5 font-medium text-[var(--status-danger-text)]"
        >
          {error}
        </p>
      ) : null}
    </div>
  );
}
