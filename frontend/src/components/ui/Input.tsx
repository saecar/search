import * as React from 'react';
import { cn } from '@/lib/cn';

export interface InputProps extends React.InputHTMLAttributes<HTMLInputElement> {
  hasError?: boolean;
}

export const Input = React.forwardRef<HTMLInputElement, InputProps>(
  ({ className, hasError = false, type = 'text', ...props }, ref) => {
    return (
      <input
        ref={ref}
        type={type}
        aria-invalid={hasError || undefined}
        className={cn(
          'block w-full min-h-11 rounded-[var(--radius-md)] border bg-[var(--bg-surface)] px-3 py-2 text-base leading-6 text-[var(--text-primary)] placeholder:text-[var(--text-secondary)] ui-transition disabled:cursor-not-allowed disabled:bg-[var(--bg-subtle)] disabled:opacity-70',
          hasError
            ? 'border-[var(--status-danger-text)]'
            : 'border-[var(--border-default)] hover:border-[var(--border-strong)]',
          className,
        )}
        {...props}
      />
    );
  },
);

Input.displayName = 'Input';
