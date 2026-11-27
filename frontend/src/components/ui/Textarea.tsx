import * as React from 'react';
import { cn } from '@/lib/cn';

export interface TextareaProps extends React.TextareaHTMLAttributes<HTMLTextAreaElement> {
  hasError?: boolean;
}

export const Textarea = React.forwardRef<HTMLTextAreaElement, TextareaProps>(
  ({ className, hasError = false, rows = 4, ...props }, ref) => {
    return (
      <textarea
        ref={ref}
        rows={rows}
        aria-invalid={hasError || undefined}
        className={cn(
          'block w-full rounded-[var(--radius-md)] border bg-[var(--bg-surface)] px-3 py-2 text-base leading-6 text-[var(--text-primary)] placeholder:text-[var(--text-secondary)] ui-transition disabled:cursor-not-allowed disabled:bg-[var(--bg-subtle)] disabled:opacity-70',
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

Textarea.displayName = 'Textarea';
