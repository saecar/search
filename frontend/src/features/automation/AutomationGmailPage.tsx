import * as React from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { AlertTriangle, CheckCircle2, Link2Off, Mail } from 'lucide-react';
import { PageHeader } from '@/components/layout/PageHeader';
import { StatusBadge } from '@/components/ui/Badge';
import { Button } from '@/components/ui/Button';
import { Dialog } from '@/components/ui/Dialog';
import { CardListSkeleton } from '@/components/ui/Skeleton';
import { useToast } from '@/components/ui/Toast';
import {
  disconnectGoogle,
  fetchGoogleRedirectUrl,
  fetchGoogleStatus,
} from '@/features/automation/api';
import { formatDateTimeId } from '@/lib/url';

export function AutomationGmailPage(): React.ReactElement {
  const { notify } = useToast();
  const queryClient = useQueryClient();
  const [disconnectOpen, setDisconnectOpen] = React.useState(false);

  const statusQuery = useQuery({
    queryKey: ['automation-google-status'],
    queryFn: fetchGoogleStatus,
  });

  const connectMutation = useMutation({
    mutationFn: fetchGoogleRedirectUrl,
    onSuccess: ({ url }) => {
      if (url.startsWith('https://') || url.startsWith('http://')) {
        window.location.assign(url);
        return;
      }
      notify({
        title: 'URL otorisasi tidak valid',
        description: 'Tautan otorisasi Google tidak sesuai format yang diharapkan.',
        tone: 'danger',
      });
    },
    onError: (err) => {
      notify({
        title: 'Gagal memulai koneksi Gmail',
        description: err instanceof Error ? err.message : 'Terjadi kesalahan.',
        tone: 'danger',
      });
    },
  });

  const disconnectMutation = useMutation({
    mutationFn: disconnectGoogle,
    onSuccess: (res) => {
      setDisconnectOpen(false);
      notify({
        title: 'Koneksi diputuskan',
        description: res.message,
        tone: 'info',
      });
      void queryClient.invalidateQueries({ queryKey: ['automation-google-status'] });
    },
    onError: (err) => {
      notify({
        title: 'Gagal memutuskan akun Gmail',
        description: err instanceof Error ? err.message : 'Terjadi kesalahan.',
        tone: 'danger',
      });
    },
  });

  const status = statusQuery.data;
  const badgeMeta = status?.connected
    ? status.is_expired
      ? { label: 'Token kedaluwarsa', tone: 'warning' as const, icon: 'alert' as const }
      : { label: 'Terhubung', tone: 'success' as const, icon: 'check' as const }
    : { label: 'Belum terhubung', tone: 'neutral' as const, icon: 'info' as const };

  return (
    <div className="space-y-6">
      <PageHeader
        title="Koneksi Gmail"
        description="Hubungkan akun Google OAuth operator untuk pengiriman outreach."
      />

      {statusQuery.isLoading ? (
        <CardListSkeleton rows={2} />
      ) : statusQuery.isError ? (
        <div
          role="alert"
          className="rounded-[var(--radius-md)] border border-[var(--status-danger-text)]/30 bg-[var(--status-danger-bg)] p-4 text-sm text-[var(--status-danger-text)]"
        >
          {statusQuery.error instanceof Error
            ? statusQuery.error.message
            : 'Gagal memuat status koneksi Google.'}
        </div>
      ) : status ? (
        <div className="max-w-2xl space-y-4">
          <section className="rounded-[var(--radius-md)] border border-[var(--border-default)] bg-[var(--bg-surface)] p-5 space-y-4">
            <div className="flex flex-wrap items-center justify-between gap-2">
              <div className="flex items-center gap-2">
                {status.connected && !status.is_expired ? (
                  <CheckCircle2
                    className="h-5 w-5 text-[var(--status-success-text)]"
                    aria-hidden="true"
                  />
                ) : (
                  <Mail className="h-5 w-5 text-[var(--text-secondary)]" aria-hidden="true" />
                )}
                <h2 className="text-lg leading-7 font-semibold text-[var(--text-primary)]">
                  Status OAuth Akun Google
                </h2>
              </div>
              <StatusBadge meta={badgeMeta} />
            </div>

            <dl className="grid grid-cols-1 gap-3 sm:grid-cols-2 text-sm leading-5">
              <div>
                <dt className="text-[var(--text-secondary)]">Email Google Terhubung</dt>
                <dd className="mt-0.5 font-medium text-[var(--text-primary)]">
                  {status.google_email || '-'}
                </dd>
              </div>
              <div>
                <dt className="text-[var(--text-secondary)]">Masa Berlaku Access Token</dt>
                <dd className="mt-0.5 font-medium text-[var(--text-primary)] tabular-nums">
                  {formatDateTimeId(status.expires_at)}
                </dd>
              </div>
            </dl>

            <div className="flex flex-wrap items-center gap-3 border-t border-[var(--border-default)] pt-4">
              <Button
                disabled={connectMutation.isPending}
                onClick={() => connectMutation.mutate()}
              >
                <Mail className="h-4 w-4" aria-hidden="true" />
                <span>
                  {connectMutation.isPending
                    ? 'Membuka Google OAuth...'
                    : status.connected
                      ? 'Hubungkan Ulang Gmail'
                      : 'Hubungkan Gmail'}
                </span>
              </Button>

              {status.connected ? (
                <Button
                  variant="danger"
                  onClick={() => setDisconnectOpen(true)}
                >
                  <Link2Off className="h-4 w-4" aria-hidden="true" />
                  <span>Putuskan Koneksi</span>
                </Button>
              ) : null}
            </div>
          </section>

          <aside
            aria-label="Catatan masa berlaku token Testing Google"
            className="rounded-[var(--radius-md)] border border-[var(--status-warning-text)]/30 bg-[var(--status-warning-bg)] p-4 text-sm leading-5 text-[var(--status-warning-text)]"
          >
            <div className="flex items-start gap-2.5">
              <AlertTriangle className="mt-0.5 h-4 w-4 shrink-0" aria-hidden="true" />
              <div className="space-y-1">
                <p className="font-semibold">
                  Catatan Google OAuth Mode Testing
                </p>
                <p>
                  Jika aplikasi Google Cloud masih berstatus Testing, refresh token umumnya
                  kedaluwarsa sekitar 7 hari sehingga operator perlu mengotorisasi ulang akun
                  Gmail secara berkala.
                </p>
              </div>
            </div>
          </aside>
        </div>
      ) : null}

      <Dialog
        open={disconnectOpen}
        onOpenChange={setDisconnectOpen}
        title="Putuskan Koneksi Gmail?"
        description="Pengiriman email melalui Gmail API tidak akan berjalan hingga akun Google dihubungkan kembali."
        footer={
          <>
            <Button variant="secondary" onClick={() => setDisconnectOpen(false)}>
              Batal
            </Button>
            <Button
              variant="danger"
              disabled={disconnectMutation.isPending}
              onClick={() => disconnectMutation.mutate()}
            >
              {disconnectMutation.isPending ? 'Memutuskan...' : 'Putuskan'}
            </Button>
          </>
        }
      >
        <p className="text-sm text-[var(--text-secondary)]">
          Akun {status?.google_email || 'terhubung'} akan dilepas dari operator ini.
        </p>
      </Dialog>
    </div>
  );
}
