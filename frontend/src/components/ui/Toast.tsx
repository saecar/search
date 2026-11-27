import * as React from 'react';
import * as ToastPrimitive from '@radix-ui/react-toast';
import { AlertCircle, CheckCircle2, Info, X } from 'lucide-react';
import { cn } from '@/lib/cn';
import type { StatusTone } from '@/lib/status';
import { emitToast, subscribeToasts, type ToastPayload } from '@/components/ui/toastEmitter';

interface ToastContextValue {
  notify: (payload: Omit<ToastPayload, 'id'>) => void;
}

const ToastContext = React.createContext<ToastContextValue>({
  notify: emitToast,
});

// eslint-disable-next-line react-refresh/only-export-components
export function useToast(): ToastContextValue {
  return React.useContext(ToastContext);
}

const TONE_STYLES: Record<StatusTone, string> = {
  success: 'border-[var(--status-success-text)]/30 bg-[var(--bg-surface)]',
  warning: 'border-[var(--status-warning-text)]/30 bg-[var(--bg-surface)]',
  danger: 'border-[var(--status-danger-text)]/30 bg-[var(--bg-surface)]',
  info: 'border-[var(--accent-primary)]/30 bg-[var(--bg-surface)]',
  neutral: 'border-[var(--border-default)] bg-[var(--bg-surface)]',
};

function ToastIcon({ tone = 'info' }: { tone?: StatusTone }): React.ReactElement {
  if (tone === 'success') {
    return <CheckCircle2 className="h-5 w-5 shrink-0 text-[var(--status-success-text)]" aria-hidden="true" />;
  }
  if (tone === 'warning') {
    return <AlertCircle className="h-5 w-5 shrink-0 text-[var(--status-warning-text)]" aria-hidden="true" />;
  }
  if (tone === 'danger') {
    return <AlertCircle className="h-5 w-5 shrink-0 text-[var(--status-danger-text)]" aria-hidden="true" />;
  }
  return <Info className="h-5 w-5 shrink-0 text-[var(--accent-primary)]" aria-hidden="true" />;
}

export function ToastProvider({ children }: { children: React.ReactNode }): React.ReactElement {
  const [items, setItems] = React.useState<ToastPayload[]>([]);

  React.useEffect(() => {
    return subscribeToasts((toast) => {
      setItems((prev) => [...prev.slice(-3), toast]);
    });
  }, []);

  const notify = React.useCallback((payload: Omit<ToastPayload, 'id'>) => {
    emitToast(payload);
  }, []);

  const remove = React.useCallback((id: string) => {
    setItems((prev) => prev.filter((item) => item.id !== id));
  }, []);

  return (
    <ToastContext.Provider value={{ notify }}>
      <ToastPrimitive.Provider swipeDirection="right" duration={5500}>
        {children}

        {items.map((item) => (
          <ToastPrimitive.Root
            key={item.id}
            open
            onOpenChange={(open) => {
              if (!open) {
                remove(item.id);
              }
            }}
            className={cn(
              'flex items-start gap-3 rounded-[var(--radius-md)] border p-4 shadow-[var(--shadow-popover)]',
              TONE_STYLES[item.tone ?? 'info'],
            )}
          >
            <ToastIcon tone={item.tone} />
            <div className="min-w-0 flex-1">
              <ToastPrimitive.Title className="text-sm leading-5 font-semibold text-[var(--text-primary)]">
                {item.title}
              </ToastPrimitive.Title>
              {item.description ? (
                <ToastPrimitive.Description className="mt-0.5 text-sm leading-5 text-[var(--text-secondary)]">
                  {item.description}
                </ToastPrimitive.Description>
              ) : null}
            </div>
            <ToastPrimitive.Close
              aria-label="Tutup notifikasi"
              className="flex h-11 w-11 -mr-2 -mt-2 shrink-0 items-center justify-center rounded-[var(--radius-sm)] text-[var(--text-secondary)] hover:bg-[var(--bg-subtle)] cursor-pointer"
            >
              <X className="h-4 w-4" aria-hidden="true" />
            </ToastPrimitive.Close>
          </ToastPrimitive.Root>
        ))}

        <ToastPrimitive.Viewport className="fixed bottom-16 right-4 z-50 flex w-[calc(100%-2rem)] max-w-sm flex-col gap-2 md:bottom-4" />
      </ToastPrimitive.Provider>
    </ToastContext.Provider>
  );
}
