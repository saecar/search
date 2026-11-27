export function formatOutreachModeLabel(mode: string): string {
  switch (mode) {
    case 'live':
      return 'Live (kirim Gmail nyata)';
    case 'allowlist':
      return 'Allowlist (khusus domain/email terizinkan)';
    case 'dry_run':
      return 'Dry Run (simulasi lokal)';
    case 'dry_run_safety_fallback':
      return 'Dry Run Safety Fallback (simulasi)';
    default:
      return mode;
  }
}
