import * as React from 'react';
import * as DialogPrimitive from '@radix-ui/react-dialog';
import { X } from 'lucide-react';
import { cn } from '@/lib/cn';

export interface SheetProps {
  open: boolean;
  onOpenChange: (open: boolean) => void;
  title: string;
  description?: string;
  mode?: 'bottom-filter' | 'side-drawer';
  children: React.ReactNode;
  footer?: React.ReactNode;
}

export function Sheet({
  open,
  onOpenChange,
  title,
  description,
  mode = 'side-drawer',
  children,
  footer,
}: SheetProps): React.ReactElement {
  const positionClasses =
    mode === 'bottom-filter'
      ? 'inset-x-0 bottom-0 max-h-[85vh] rounded-t-[var(--radius-md)] border-t md:inset-y-0 md:left-auto md:right-0 md:bottom-auto md:max-h-none md:w-[420px] md:rounded-t-none md:border-t-0 md:border-l'
      : 'inset-0 md:inset-y-0 md:left-auto md:right-0 md:w-[560px] md:border-l';

  return (
    <DialogPrimitive.Root open={open} onOpenChange={onOpenChange}>
      <DialogPrimitive.Portal>
        <DialogPrimitive.Overlay className="fixed inset-0 z-40 bg-[#14181F]/40" />
        <DialogPrimitive.Content
          className={cn(
            'fixed z-50 flex flex-col border-[var(--border-default)] bg-[var(--bg-surface)] shadow-[var(--shadow-popover)]',
            positionClasses,
          )}
        >
          <div className="flex items-start justify-between gap-4 border-b border-[var(--border-default)] px-4 py-3 md:px-6">
            <div className="min-w-0 flex-1">
              <DialogPrimitive.Title className="text-lg leading-7 font-semibold text-[var(--text-primary)]">
                {title}
              </DialogPrimitive.Title>
              {description ? (
                <DialogPrimitive.Description className="text-sm leading-5 text-[var(--text-secondary)]">
                  {description}
                </DialogPrimitive.Description>
              ) : null}
            </div>

            <DialogPrimitive.Close
              aria-label="Tutup panel"
              className="flex h-11 w-11 shrink-0 items-center justify-center rounded-[var(--radius-md)] text-[var(--text-secondary)] hover:bg-[var(--bg-subtle)] hover:text-[var(--text-primary)] cursor-pointer"
            >
              <X className="h-5 w-5" aria-hidden="true" />
            </DialogPrimitive.Close>
          </div>

          <div className="flex-1 overflow-y-auto p-4 md:p-6">{children}</div>

          {footer ? (
            <div className="flex flex-wrap items-center justify-end gap-2 border-t border-[var(--border-default)] px-4 py-3 md:px-6">
              {footer}
            </div>
          ) : null}
        </DialogPrimitive.Content>
      </DialogPrimitive.Portal>
    </DialogPrimitive.Root>
  );
}
