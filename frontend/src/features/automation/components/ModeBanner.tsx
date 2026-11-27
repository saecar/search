import * as React from 'react';
import { AlertTriangle, CheckCircle2, Info } from 'lucide-react';
import { formatOutreachModeLabel } from '@/features/automation/modeFormat';
import type { QueueStatusResponse } from '@/lib/api/types';

export function ModeBanner({
  queueStatus,
}: {
  queueStatus: QueueStatusResponse;
}): React.ReactElement {
  const isMismatch =
    queueStatus.configured_mode !== queueStatus.effective_mode || Boolean(queueStatus.warning);
  const isLive = !isMismatch && queueStatus.effective_mode === 'live';

  const containerClass = isMismatch
    ? 'border-[var(--status-warning-text)]/35 bg-[var(--status-warning-bg)] text-[var(--status-warning-text)]'
    : isLive
      ? 'border-[var(--status-success-text)]/35 bg-[var(--status-success-bg)] text-[var(--status-success-text)]'
      : 'border-[var(--border-default)] bg-[var(--bg-surface)] text-[var(--text-primary)]';

  const IconComponent = isMismatch ? AlertTriangle : isLive ? CheckCircle2 : Info;

  return (
    <section
      role={isMismatch ? 'alert' : 'status'}
      aria-label="Status mode pengiriman outreach"
      className={`rounded-[var(--radius-md)] border p-4 ${containerClass}`}
    >
      <div className="flex items-start gap-3">
        <IconComponent className="mt-0.5 h-5 w-5 shrink-0" aria-hidden="true" />
        <div className="min-w-0 flex-1 space-y-1.5">
          <div className="flex flex-wrap items-baseline justify-between gap-2">
            <h2 className="text-base leading-6 font-semibold">
              {isMismatch
                ? 'Peringatan mode pengiriman: mode efektif berbeda'
                : isLive
                  ? 'Mode pengiriman aktif: Live'
                  : `Mode pengiriman aktif: ${formatOutreachModeLabel(queueStatus.effective_mode)}`}
            </h2>
            <span className="text-xs leading-4 font-medium tabular-nums">
              Simulasi (bukan terkirim): {queueStatus.simulated_total}
            </span>
          </div>

          <div className="flex flex-wrap gap-x-6 gap-y-1 text-sm leading-5">
            <span>
              Mode terkonfigurasi:{' '}
              <strong className="font-semibold">
                {formatOutreachModeLabel(queueStatus.configured_mode)}
              </strong>
            </span>
            <span>
              Mode efektif:{' '}
              <strong className="font-semibold">
                {formatOutreachModeLabel(queueStatus.effective_mode)}
              </strong>
            </span>
          </div>

          {queueStatus.warning ? (
            <p className="text-sm leading-5 font-medium">{queueStatus.warning}</p>
          ) : !isLive ? (
            <p className="text-sm leading-5">
              Pada mode selain live, pesan tidak terkirim ke seluruh penerima Gmail dan dapat
              dicatat dengan status Simulasi (terpisah dari Terkirim).
            </p>
          ) : null}
        </div>
      </div>
    </section>
  );
}
