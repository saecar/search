import { useEffect, useState } from 'react';

type Listener = () => void;

const cooldownDeadlines = new Map<string, number>();
const listeners = new Set<Listener>();

function emitChange(): void {
  for (const listener of listeners) {
    listener();
  }
}

export function setRateLimitCooldown(scope: string, seconds: number): void {
  const safeSeconds = Math.max(1, Math.ceil(seconds));
  const deadline = Date.now() + safeSeconds * 1000;
  cooldownDeadlines.set(scope, deadline);
  emitChange();
}

export function getRemainingCooldownSeconds(scope: string): number {
  const deadline = cooldownDeadlines.get(scope);
  if (!deadline) {
    return 0;
  }
  const remaining = Math.ceil((deadline - Date.now()) / 1000);
  if (remaining <= 0) {
    cooldownDeadlines.delete(scope);
    return 0;
  }
  return remaining;
}

export function clearAllRateLimitCooldowns(): void {
  cooldownDeadlines.clear();
  emitChange();
}

export function useRateLimitCooldown(scope: string): number {
  const [remaining, setRemaining] = useState<number>(() => getRemainingCooldownSeconds(scope));

  useEffect(() => {
    const sync = (): void => {
      setRemaining(getRemainingCooldownSeconds(scope));
    };
    sync();
    listeners.add(sync);

    const interval = window.setInterval(() => {
      const next = getRemainingCooldownSeconds(scope);
      setRemaining(next);
    }, 1000);

    return () => {
      listeners.delete(sync);
      window.clearInterval(interval);
    };
  }, [scope]);

  return remaining;
}
