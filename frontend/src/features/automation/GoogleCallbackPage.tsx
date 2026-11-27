import * as React from 'react';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { AlertCircle, CheckCircle2 } from 'lucide-react';
import { useNavigate, useSearchParams } from 'react-router-dom';
import { PageHeader } from '@/components/layout/PageHeader';
import { Button } from '@/components/ui/Button';
import { CardListSkeleton } from '@/components/ui/Skeleton';
import { fetchGoogleStatus } from '@/features/automation/api';

export function GoogleCallbackPage(): React.ReactElement {
  const [searchParams] = useSearchParams();
  const navigate = useNavigate();
  const queryClient = useQueryClient();
  const errorParam = searchParams.get('error');

  const statusQuery = useQuery({
    queryKey: ['automation-google-status-callback'],
    queryFn: async () => {
      const result = await fetchGoogleStatus();
      void queryClient.invalidateQueries({ queryKey: ['automation-google-status'] });
      return result;
    },
  });

  return (
    <div className="space-y-6">
      <PageHeader
        title="Status Koneksi Gmail"
        description="Hasil verifikasi otorisasi Google OAuth setelah pengalihan."
      />

      {statusQuery.isLoading ? (
        <CardListSkeleton rows={1} />
      ) : errorParam ? (
        <div
          role="alert"
          className="max-w-xl rounded-[var(--radius-md)] border border-[var(--status-danger-text)]/30 bg-[var(--status-danger-bg)] p-5 space-y-3"
        >
          <div className="flex items-start gap-2.5 text-[var(--status-danger-text)]">
            <AlertCircle className="mt-0.5 h-5 w-5 shrink-0" aria-hidden="true" />
            <div>
              <h2 className="text-base leading-6 font-semibold">Otorisasi Google gagal</h2>
              <p className="mt-1 text-sm leading-5">{errorParam}</p>
            </div>
          </div>
          <Button onClick={() => navigate('/automation/gmail')}>Kembali ke Koneksi Gmail</Button>
        </div>
      ) : statusQuery.data?.connected ? (
        <div className="max-w-xl rounded-[var(--radius-md)] border border-[var(--status-success-text)]/30 bg-[var(--status-success-bg)] p-5 space-y-3">
          <div className="flex items-start gap-2.5 text-[var(--status-success-text)]">
            <CheckCircle2 className="mt-0.5 h-5 w-5 shrink-0" aria-hidden="true" />
            <div>
              <h2 className="text-base leading-6 font-semibold">Akun Gmail berhasil dihubungkan</h2>
              <p className="mt-1 text-sm leading-5">
                Terhubung sebagai {statusQuery.data.google_email || 'akun Google aktif'}.
              </p>
            </div>
          </div>
          <Button onClick={() => navigate('/automation/gmail')}>Lihat Status Koneksi</Button>
        </div>
      ) : (
        <div
          role="alert"
          className="max-w-xl rounded-[var(--radius-md)] border border-[var(--status-warning-text)]/30 bg-[var(--status-warning-bg)] p-5 space-y-3"
        >
          <p className="text-sm leading-5 text-[var(--status-warning-text)]">
            Status akun Gmail belum terhubung. Silakan ulangi proses otorisasi dari halaman Koneksi Gmail.
          </p>
          <Button onClick={() => navigate('/automation/gmail')}>Buka Koneksi Gmail</Button>
        </div>
      )}
    </div>
  );
}
