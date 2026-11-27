import type { StatusTone } from '@/lib/status';

export interface ToastPayload {
  id: string;
  title: string;
  description?: string;
  tone?: StatusTone;
}

type ToastListener = (payload: ToastPayload) => void;

const listeners = new Set<ToastListener>();

export function subscribeToasts(listener: ToastListener): () => void {
  listeners.add(listener);
  return () => {
    listeners.delete(listener);
  };
}

export function emitToast(payload: Omit<ToastPayload, 'id'>): void {
  const full: ToastPayload = {
    ...payload,
    id: `${Date.now()}-${Math.random().toString(36).slice(2, 8)}`,
  };
  for (const listener of listeners) {
    listener(full);
  }
}
