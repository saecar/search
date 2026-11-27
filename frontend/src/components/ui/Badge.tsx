import * as React from 'react';
import {
  AlertCircle,
  CheckCircle2,
  Clock,
  FileText,
  HelpCircle,
  Info,
  Send,
} from 'lucide-react';
import { cn } from '@/lib/cn';
import type { StatusIconKind, StatusMeta, StatusTone } from '@/lib/status';

export interface BadgeProps extends React.HTMLAttributes<HTMLSpanElement> {
  tone?: StatusTone;
  icon?: StatusIconKind;
  showIcon?: boolean;
}

const TONE_CLASSES: Record<StatusTone, string> = {
  success: 'bg-[var(--status-success-bg)] text-[var(--status-success-text)] border-[var(--status-success-text)]/20',
  warning: 'bg-[var(--status-warning-bg)] text-[var(--status-warning-text)] border-[var(--status-warning-text)]/20',
  danger: 'bg-[var(--status-danger-bg)] text-[var(--status-danger-text)] border-[var(--status-danger-text)]/20',
  info: 'bg-[var(--status-info-bg)] text-[var(--status-info-text)] border-[var(--status-info-text)]/20',
  neutral: 'bg-[var(--status-neutral-bg)] text-[var(--status-neutral-text)] border-[var(--border-default)]',
};

function renderIcon(icon: StatusIconKind | undefined): React.ReactNode {
  switch (icon) {
    case 'check':
      return <CheckCircle2 className="h-3.5 w-3.5 shrink-0" aria-hidden="true" />;
    case 'clock':
      return <Clock className="h-3.5 w-3.5 shrink-0" aria-hidden="true" />;
    case 'alert':
      return <AlertCircle className="h-3.5 w-3.5 shrink-0" aria-hidden="true" />;
    case 'info':
      return <Info className="h-3.5 w-3.5 shrink-0" aria-hidden="true" />;
    case 'send':
      return <Send className="h-3.5 w-3.5 shrink-0" aria-hidden="true" />;
    case 'file':
      return <FileText className="h-3.5 w-3.5 shrink-0" aria-hidden="true" />;
    case 'help':
      return <HelpCircle className="h-3.5 w-3.5 shrink-0" aria-hidden="true" />;
    default:
      return null;
  }
}

export function Badge({
  tone = 'neutral',
  icon,
  showIcon = true,
  className,
  children,
  ...props
}: BadgeProps): React.ReactElement {
  return (
    <span
      className={cn(
        'inline-flex items-center gap-1.5 rounded-[var(--radius-sm)] border px-2 py-0.5 text-sm leading-5 font-medium whitespace-nowrap',
        TONE_CLASSES[tone],
        className,
      )}
      {...props}
    >
      {showIcon && icon ? renderIcon(icon) : null}
      <span>{children}</span>
    </span>
  );
}

export function StatusBadge({ meta, className }: { meta: StatusMeta; className?: string }): React.ReactElement {
  return (
    <Badge tone={meta.tone} icon={meta.icon} className={className}>
      {meta.label}
    </Badge>
  );
}
