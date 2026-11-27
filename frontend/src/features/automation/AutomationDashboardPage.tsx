import * as React from 'react';
import { useQuery } from '@tanstack/react-query';
import { ArrowRight, MailCheck, MailWarning, RefreshCw } from 'lucide-react';
import { useNavigate } from 'react-router-dom';
import {
  Bar,
  BarChart,
  CartesianGrid,
  Cell,
  Legend,
  ResponsiveContainer,
  Tooltip,
  XAxis,
  YAxis,
} from 'recharts';
import { PageHeader } from '@/components/layout/PageHeader';
import { StatusBadge } from '@/components/ui/Badge';
import { Button } from '@/components/ui/Button';
import { EmptyState } from '@/components/ui/EmptyState';
import { CardListSkeleton } from '@/components/ui/Skeleton';
import {
  fetchGoogleStatus,
  fetchMatches,
  fetchQueueStatus,
} from '@/features/automation/api';
import { ModeBanner } from '@/features/automation/components/ModeBanner';
import { getOutreachStatusMeta } from '@/lib/status';
import { formatDateId } from '@/lib/url';

const STATUS_BREAKDOWN_ORDER: Array<{
  key: keyof Pick<
    Awaited<ReturnType<typeof fetchQueueStatus>>['status_counts'],
    'draft' | 'queued' | 'sending' | 'sent' | 'simulated' | 'failed' | 'needs_review' | 'invalid'
  >;
  statusCode: string;
}> = [
  { key: 'draft', statusCode: 'draft' },
  { key: 'queued', statusCode: 'queued' },
  { key: 'sending', statusCode: 'sending' },
  { key: 'sent', statusCode: 'sent' },
  { key: 'simulated', statusCode: 'simulated' },
  { key: 'needs_review', statusCode: 'needs_review' },
  { key: 'failed', statusCode: 'failed' },
  { key: 'invalid', statusCode: 'invalid' },
];

export function AutomationDashboardPage(): React.ReactElement {
  const navigate = useNavigate();

  const queueQuery = useQuery({
    queryKey: ['automation-queue-status'],
    queryFn: fetchQueueStatus,
  });

  const matchesQuery = useQuery({
    queryKey: ['automation-matches-summary'],
    queryFn: () => fetchMatches({ page: 1, per_page: 50 }),
  });

  const googleQuery = useQuery({
    queryKey: ['automation-google-status'],
    queryFn: fetchGoogleStatus,
  });

  const dailyLogChartData = React.useMemo(() => {
    const logs = queueQuery.data?.recent_logs ?? [];
    if (logs.length === 0) {
      return [];
    }

    const byDate = new Map<string, { date: string; sent: number; simulated: number; failed: number }>();
    for (const log of logs) {
      const dateKey = log.created_at ? log.created_at.slice(0, 10) : 'Tanpa tanggal';
      const label = log.created_at ? formatDateId(log.created_at) : 'Tanpa tanggal';
      const current = byDate.get(dateKey) ?? { date: label, sent: 0, simulated: 0, failed: 0 };
      const res = log.result.toLowerCase();
      if (res === 'sent') {
        current.sent += 1;
      } else if (
        res === 'simulated' ||
        res === 'dry_run' ||
        res === 'dry_run_safety_fallback' ||
        res === 'allowlist_skipped'
      ) {
        current.simulated += 1;
      } else {
        current.failed += 1;
      }
      byDate.set(dateKey, current);
    }

    return Array.from(byDate.entries())
      .sort(([a], [b]) => a.localeCompare(b))
      .map(([, val]) => val);
  }, [queueQuery.data?.recent_logs]);

  const matchDistributionData = React.useMemo(() => {
    const rows = matchesQuery.data?.data ?? [];
    if (rows.length === 0) {
      return [];
    }

    let cocok = 0;
    let ragu = 0;
    let tidakCocok = 0;
    for (const item of rows) {
      if (item.effective_label === 'cocok') {
        cocok += 1;
      } else if (item.effective_label === 'ragu') {
        ragu += 1;
      } else {
        tidakCocok += 1;
      }
    }

    return [
      { label: 'Cocok', jumlah: cocok, color: '#0F766E' },
      { label: 'Ragu', jumlah: ragu, color: '#B45309' },
      { label: 'Tidak cocok', jumlah: tidakCocok, color: '#6B7280' },
    ];
  }, [matchesQuery.data?.data]);

  const queueStatus = queueQuery.data;

  return (
    <div className="space-y-6">
      <PageHeader
        title="Ringkasan Automation"
        description="Pantau mode pengiriman efektif, kuota harian Gmail, dan statistik antrean outreach."
        action={
          <div className="flex flex-wrap items-center gap-2">
            <Button
              variant="secondary"
              onClick={() => void queueQuery.refetch()}
              disabled={queueQuery.isFetching}
            >
              <RefreshCw className="h-4 w-4" aria-hidden="true" />
              <span>Muat ulang</span>
            </Button>
            <Button onClick={() => navigate('/automation/drafts')}>
              <span>Kelola Draft & Antrean</span>
              <ArrowRight className="h-4 w-4" aria-hidden="true" />
            </Button>
          </div>
        }
      />

      {queueQuery.isLoading ? (
        <CardListSkeleton rows={3} />
      ) : queueQuery.isError ? (
        <div
          role="alert"
          className="rounded-[var(--radius-md)] border border-[var(--status-danger-text)]/30 bg-[var(--status-danger-bg)] p-4 text-sm text-[var(--status-danger-text)]"
        >
          <p className="font-semibold">Gagal memuat status antrean automation</p>
          <p className="mt-1">
            {queueQuery.error instanceof Error
              ? queueQuery.error.message
              : 'Terjadi kesalahan saat mengambil data antrean.'}
          </p>
        </div>
      ) : queueStatus ? (
        <>
          <ModeBanner queueStatus={queueStatus} />

          <section
            aria-label="Metrik kuota dan status utama"
            className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4"
          >
            <div className="rounded-[var(--radius-md)] border border-[var(--border-default)] bg-[var(--bg-surface)] p-4">
              <p className="text-sm leading-5 font-medium text-[var(--text-secondary)]">
                Terkirim Hari Ini
              </p>
              <p className="mt-2 text-2xl leading-8 font-semibold text-[var(--text-primary)] tabular-nums">
                {queueStatus.sent_today} / {queueStatus.daily_limit}
              </p>
              <p className="mt-1 text-xs leading-4 text-[var(--text-secondary)] tabular-nums">
                Sisa kuota hari ini: {queueStatus.remaining_today} ({queueStatus.timezone})
              </p>
            </div>

            <div className="rounded-[var(--radius-md)] border border-[var(--border-default)] bg-[var(--bg-surface)] p-4">
              <p className="text-sm leading-5 font-medium text-[var(--text-secondary)]">
                Total Terkirim (Gmail)
              </p>
              <p className="mt-2 text-2xl leading-8 font-semibold text-[var(--status-success-text)] tabular-nums">
                {queueStatus.sent_total}
              </p>
              <p className="mt-1 text-xs leading-4 text-[var(--text-secondary)]">
                Email terverifikasi terkirim melalui Gmail API
              </p>
            </div>

            <div className="rounded-[var(--radius-md)] border border-[var(--border-default)] bg-[var(--bg-surface)] p-4">
              <p className="text-sm leading-5 font-medium text-[var(--text-secondary)]">
                Simulasi (Bukan Terkirim)
              </p>
              <p className="mt-2 text-2xl leading-8 font-semibold text-[var(--status-warning-text)] tabular-nums">
                {queueStatus.simulated_total}
              </p>
              <p className="mt-1 text-xs leading-4 text-[var(--text-secondary)]">
                Tidak memakai kuota dan tidak mengirim email nyata
              </p>
            </div>

            <div className="rounded-[var(--radius-md)] border border-[var(--border-default)] bg-[var(--bg-surface)] p-4">
              <p className="text-sm leading-5 font-medium text-[var(--text-secondary)]">
                Antrean Aktif
              </p>
              <p className="mt-2 text-2xl leading-8 font-semibold text-[var(--accent-primary)] tabular-nums">
                {queueStatus.queued_count}
              </p>
              <p className="mt-1 text-xs leading-4 text-[var(--text-secondary)] tabular-nums">
                Draft: {queueStatus.draft_count}, Perlu tinjau: {queueStatus.needs_review_count}
              </p>
            </div>
          </section>

          <section
            aria-label="Status koneksi Gmail dan rincian status pesan"
            className="grid grid-cols-1 gap-4 lg:grid-cols-3"
          >
            <div className="rounded-[var(--radius-md)] border border-[var(--border-default)] bg-[var(--bg-surface)] p-4">
              <h2 className="text-base leading-6 font-medium text-[var(--text-primary)]">
                Koneksi Akun Gmail
              </h2>
              {googleQuery.isLoading ? (
                <p className="mt-2 text-sm text-[var(--text-secondary)]">Memeriksa status...</p>
              ) : googleQuery.data?.connected ? (
                <div className="mt-3 space-y-2">
                  <div className="flex items-center gap-2 text-sm font-medium text-[var(--text-primary)]">
                    {googleQuery.data.is_expired ? (
                      <MailWarning
                        className="h-4 w-4 text-[var(--status-warning-text)]"
                        aria-hidden="true"
                      />
                    ) : (
                      <MailCheck
                        className="h-4 w-4 text-[var(--status-success-text)]"
                        aria-hidden="true"
                      />
                    )}
                    <span>{googleQuery.data.google_email || 'Akun terhubung'}</span>
                  </div>
                  <p className="text-xs leading-4 text-[var(--text-secondary)]">
                    {googleQuery.data.is_expired
                      ? 'Token akses sudah kedaluwarsa, silakan hubungkan ulang.'
                      : 'Siap digunakan sesuai mode pengiriman aktif.'}
                  </p>
                </div>
              ) : (
                <p className="mt-2 text-sm leading-5 text-[var(--text-secondary)]">
                  Belum ada akun Gmail yang terhubung.
                </p>
              )}
              <div className="mt-4">
                <Button variant="secondary" size="sm" onClick={() => navigate('/automation/gmail')}>
                  Atur Koneksi Gmail
                </Button>
              </div>
            </div>

            <div className="rounded-[var(--radius-md)] border border-[var(--border-default)] bg-[var(--bg-surface)] p-4 lg:col-span-2">
              <h2 className="text-base leading-6 font-medium text-[var(--text-primary)]">
                Jumlah Pesan per Status
              </h2>
              <div className="mt-3 grid grid-cols-2 gap-3 sm:grid-cols-4">
                {STATUS_BREAKDOWN_ORDER.map(({ key, statusCode }) => (
                  <div
                    key={key}
                    className="flex flex-col justify-between gap-2 rounded-[var(--radius-sm)] border border-[var(--border-default)] bg-[var(--bg-page)] p-3"
                  >
                    <StatusBadge meta={getOutreachStatusMeta(statusCode)} />
                    <span className="text-lg leading-6 font-semibold text-[var(--text-primary)] tabular-nums">
                      {queueStatus.status_counts[key]}
                    </span>
                  </div>
                ))}
              </div>
            </div>
          </section>

          <section
            aria-label="Grafik aktivitas outreach dan distribusi kecocokan"
            className="grid grid-cols-1 gap-4 lg:grid-cols-2"
          >
            <div className="rounded-[var(--radius-md)] border border-[var(--border-default)] bg-[var(--bg-surface)] p-4">
              <div className="mb-3">
                <h2 className="text-base leading-6 font-medium text-[var(--text-primary)]">
                  Aktivitas Log Pengiriman Terbaru
                </h2>
                <p className="text-sm leading-5 text-[var(--text-secondary)]">
                  Rekap harian berdasarkan log eksekusi antrean yang tercatat di backend.
                </p>
              </div>
              {dailyLogChartData.length === 0 ? (
                <EmptyState
                  title="Belum ada log pengiriman"
                  description="Grafik aktivitas akan muncul setelah proses pengiriman atau simulasi berjalan."
                />
              ) : (
                <div className="h-64 w-full">
                  <ResponsiveContainer
                    width="100%"
                    height={240}
                    initialDimension={{ width: 460, height: 240 }}
                  >
                    <BarChart data={dailyLogChartData} margin={{ top: 8, right: 12, left: 0, bottom: 8 }}>
                      <CartesianGrid stroke="#DDE1E7" strokeDasharray="3 3" vertical={false} />
                      <XAxis dataKey="date" tick={{ fill: '#556070', fontSize: 12 }} />
                      <YAxis allowDecimals={false} tick={{ fill: '#556070', fontSize: 12 }} />
                      <Tooltip />
                      <Legend />
                      <Bar
                        dataKey="sent"
                        name="Terkirim"
                        fill="#1D4ED8"
                        isAnimationActive={false}
                      />
                      <Bar
                        dataKey="simulated"
                        name="Simulasi"
                        fill="#B45309"
                        isAnimationActive={false}
                      />
                      <Bar
                        dataKey="failed"
                        name="Gagal / Lainnya"
                        fill="#6B7280"
                        isAnimationActive={false}
                      />
                    </BarChart>
                  </ResponsiveContainer>
                </div>
              )}
            </div>

            <div className="rounded-[var(--radius-md)] border border-[var(--border-default)] bg-[var(--bg-surface)] p-4">
              <div className="mb-3 flex flex-wrap items-center justify-between gap-2">
                <div>
                  <h2 className="text-base leading-6 font-medium text-[var(--text-primary)]">
                    Distribusi Kecocokan AI
                  </h2>
                  <p className="text-sm leading-5 text-[var(--text-secondary)]">
                    Ringkasan label efektif dari hasil pencocokan perusahaan saat ini.
                  </p>
                </div>
                {matchesQuery.data?.meta ? (
                  <span className="text-xs leading-4 text-[var(--text-secondary)] tabular-nums">
                    Sampel {matchesQuery.data.data.length} dari {matchesQuery.data.meta.total} data
                  </span>
                ) : null}
              </div>

              {matchesQuery.isLoading ? (
                <CardListSkeleton rows={2} />
              ) : matchDistributionData.length === 0 ? (
                <EmptyState
                  title="Belum ada hasil pencocokan"
                  description="Jalankan pencocokan AI di menu Review Kecocokan setelah mengimport perusahaan."
                />
              ) : (
                <div className="h-64 w-full">
                  <ResponsiveContainer
                    width="100%"
                    height={240}
                    initialDimension={{ width: 460, height: 240 }}
                  >
                    <BarChart data={matchDistributionData} margin={{ top: 8, right: 12, left: 0, bottom: 8 }}>
                      <CartesianGrid stroke="#DDE1E7" strokeDasharray="3 3" vertical={false} />
                      <XAxis dataKey="label" tick={{ fill: '#556070', fontSize: 12 }} />
                      <YAxis allowDecimals={false} tick={{ fill: '#556070', fontSize: 12 }} />
                      <Tooltip />
                      <Bar dataKey="jumlah" name="Perusahaan" isAnimationActive={false}>
                        {matchDistributionData.map((entry) => (
                          <Cell key={entry.label} fill={entry.color} />
                        ))}
                      </Bar>
                    </BarChart>
                  </ResponsiveContainer>
                </div>
              )}
            </div>
          </section>
        </>
      ) : null}
    </div>
  );
}
