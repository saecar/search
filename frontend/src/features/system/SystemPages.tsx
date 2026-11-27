import * as React from 'react';
import { Link } from 'react-router-dom';
import { AlertCircle, Clock, ShieldAlert } from 'lucide-react';
import { Button } from '@/components/ui/Button';
import { PageHeader } from '@/components/layout/PageHeader';

export function ForbiddenPage(): React.ReactElement {
  return (
    <div>
      <PageHeader
        title="Akses ditolak"
        description="Akun Anda tidak memiliki izin untuk membuka halaman ini."
      />
      <div className="rounded-[var(--radius-md)] border border-[var(--border-default)] bg-[var(--bg-surface)] p-6">
        <div className="flex items-start gap-3">
          <ShieldAlert className="mt-0.5 h-5 w-5 shrink-0 text-[var(--status-danger-text)]" aria-hidden="true" />
          <div>
            <h2 className="text-lg font-semibold text-[var(--text-primary)]">
              Area ini dibatasi oleh hak akses
            </h2>
            <p className="mt-1 text-sm leading-5 text-[var(--text-secondary)]">
              Fitur Automation hanya tersedia bagi akun operator yang masuk daftar whitelist dan telah memverifikasi email. Periksa kembali akun yang sedang Anda gunakan.
            </p>
            <div className="mt-4 flex flex-wrap gap-2">
              <Button asChild variant="primary">
                <Link to="/">Kembali ke beranda</Link>
              </Button>
            </div>
          </div>
        </div>
      </div>
    </div>
  );
}

export function NotFoundPage(): React.ReactElement {
  return (
    <div>
      <PageHeader
        title="Halaman tidak ditemukan"
        description="Alamat yang Anda tuju tidak tersedia atau sudah dipindahkan."
      />
      <div className="rounded-[var(--radius-md)] border border-[var(--border-default)] bg-[var(--bg-surface)] p-6">
        <div className="flex items-start gap-3">
          <AlertCircle className="mt-0.5 h-5 w-5 shrink-0 text-[var(--text-secondary)]" aria-hidden="true" />
          <div>
            <p className="text-sm leading-5 text-[var(--text-secondary)]">
              Periksa kembali tautan yang Anda buka atau gunakan menu navigasi untuk menuju halaman yang tersedia.
            </p>
            <div className="mt-4">
              <Button asChild variant="primary">
                <Link to="/">Kembali ke beranda</Link>
              </Button>
            </div>
          </div>
        </div>
      </div>
    </div>
  );
}

export function SessionExpiredPage(): React.ReactElement {
  return (
    <div>
      <PageHeader
        title="Sesi berakhir"
        description="Sesi masuk Anda telah habis atau token tidak lagi berlaku."
      />
      <div className="rounded-[var(--radius-md)] border border-[var(--status-warning-text)]/30 bg-[var(--status-warning-bg)] p-6">
        <div className="flex items-start gap-3">
          <Clock className="mt-0.5 h-5 w-5 shrink-0 text-[var(--status-warning-text)]" aria-hidden="true" />
          <div>
            <h2 className="text-lg font-semibold text-[var(--text-primary)]">
              Sesi berakhir, silakan masuk lagi
            </h2>
            <p className="mt-1 text-sm leading-5 text-[var(--text-secondary)]">
              Demi keamanan akun, token autentikasi hanya berlaku selama 24 jam. Masuk kembali untuk melanjutkan pekerjaan Anda.
            </p>
            <div className="mt-4">
              <Button asChild variant="primary">
                <Link to="/login">Masuk kembali</Link>
              </Button>
            </div>
          </div>
        </div>
      </div>
    </div>
  );
}
