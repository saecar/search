import * as React from 'react';
import { cn } from '@/lib/cn';

export interface PageHeaderProps {
  title: string;
  description?: string;
  action?: React.ReactNode;
  className?: string;
}

export function PageHeader({
  title,
  description,
  action,
  className,
}: PageHeaderProps): React.ReactElement {
  return (
    <header
      className={cn(
        'mb-6 flex flex-col gap-3 border-b border-[var(--border-default)] pb-4 md:flex-row md:items-center md:justify-between',
        className,
      )}
    >
      <div className="min-w-0">
        <h1 className="text-[28px] leading-[36px] font-semibold text-[var(--text-primary)]">
          {title}
        </h1>
        {description ? (
          <p className="mt-1 text-base leading-6 text-[var(--text-secondary)]">
            {description}
          </p>
        ) : null}
      </div>

      {action ? <div className="shrink-0">{action}</div> : null}
    </header>
  );
}
