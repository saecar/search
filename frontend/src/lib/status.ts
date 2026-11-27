export type StatusTone = 'success' | 'warning' | 'danger' | 'info' | 'neutral';

export type StatusIconKind = 'check' | 'clock' | 'alert' | 'info' | 'send' | 'file' | 'help';

export interface StatusMeta {
  label: string;
  tone: StatusTone;
  icon: StatusIconKind;
}

const MATCH_LABELS: Record<string, StatusMeta> = {
  cocok: { label: 'Cocok', tone: 'success', icon: 'check' },
  ragu: { label: 'Ragu', tone: 'warning', icon: 'clock' },
  tidak_cocok: { label: 'Tidak cocok', tone: 'neutral', icon: 'alert' },
};

const COMPANY_VERIFICATION_STATUSES: Record<string, StatusMeta> = {
  pending: { label: 'Menunggu', tone: 'warning', icon: 'clock' },
  verified: { label: 'Terverifikasi', tone: 'success', icon: 'check' },
  rejected: { label: 'Ditolak', tone: 'danger', icon: 'alert' },
};

const OUTREACH_STATUSES: Record<string, StatusMeta> = {
  draft: { label: 'Draft', tone: 'neutral', icon: 'file' },
  invalid: { label: 'Tidak valid', tone: 'danger', icon: 'alert' },
  queued: { label: 'Antre', tone: 'info', icon: 'clock' },
  sending: { label: 'Mengirim', tone: 'info', icon: 'send' },
  sent: { label: 'Terkirim', tone: 'success', icon: 'check' },
  needs_review: { label: 'Perlu ditinjau', tone: 'warning', icon: 'alert' },
  failed: { label: 'Gagal', tone: 'danger', icon: 'alert' },
  simulated: { label: 'Simulasi', tone: 'warning', icon: 'info' },
  dry_run: { label: 'Simulasi (Dry Run)', tone: 'warning', icon: 'info' },
  dry_run_safety_fallback: { label: 'Simulasi (Safety Fallback)', tone: 'warning', icon: 'info' },
  allowlist_skipped: { label: 'Simulasi (Allowlist)', tone: 'warning', icon: 'info' },
};

const CV_SCAN_STATUSES: Record<string, StatusMeta> = {
  idle: { label: 'Belum ada', tone: 'neutral', icon: 'file' },
  pending: { label: 'Sedang diproses', tone: 'info', icon: 'clock' },
  processing: { label: 'Sedang diproses', tone: 'info', icon: 'clock' },
  completed: { label: 'Selesai', tone: 'success', icon: 'check' },
  failed: { label: 'Gagal', tone: 'danger', icon: 'alert' },
};

const IMPORT_STATUSES: Record<string, StatusMeta> = {
  processing: { label: 'Sedang diproses', tone: 'info', icon: 'clock' },
  completed: { label: 'Selesai', tone: 'success', icon: 'check' },
  failed: { label: 'Gagal', tone: 'danger', icon: 'alert' },
};

const APPLICATION_STATUSES: Record<string, StatusMeta> = {
  pending: { label: 'Menunggu', tone: 'warning', icon: 'clock' },
  accepted: { label: 'Diterima', tone: 'success', icon: 'check' },
  rejected: { label: 'Ditolak', tone: 'danger', icon: 'alert' },
};

function resolveFromMap(map: Record<string, StatusMeta>, rawStatus: string | null | undefined): StatusMeta {
  const key = (rawStatus ?? '').trim().toLowerCase();
  if (key && Object.prototype.hasOwnProperty.call(map, key)) {
    const entry = map[key];
    if (entry) {
      return entry;
    }
  }
  return {
    label: rawStatus && rawStatus.trim() ? rawStatus : 'Tidak diketahui',
    tone: 'neutral',
    icon: 'help',
  };
}

export function getMatchLabelMeta(label: string | null | undefined): StatusMeta {
  return resolveFromMap(MATCH_LABELS, label);
}

export function getCompanyStatusMeta(status: string | null | undefined): StatusMeta {
  return resolveFromMap(COMPANY_VERIFICATION_STATUSES, status);
}

export function getOutreachStatusMeta(status: string | null | undefined): StatusMeta {
  return resolveFromMap(OUTREACH_STATUSES, status);
}

export function getCvScanStatusMeta(status: string | null | undefined): StatusMeta {
  return resolveFromMap(CV_SCAN_STATUSES, status);
}

export function getImportStatusMeta(status: string | null | undefined): StatusMeta {
  return resolveFromMap(IMPORT_STATUSES, status);
}

export function getApplicationStatusMeta(status: string | null | undefined): StatusMeta {
  return resolveFromMap(APPLICATION_STATUSES, status);
}
