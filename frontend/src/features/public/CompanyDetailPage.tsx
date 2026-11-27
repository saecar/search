import * as React from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Link, useLocation, useParams } from 'react-router-dom';
import { ArrowLeft, ExternalLink, MapPin } from 'lucide-react';
import { PageHeader } from '@/components/layout/PageHeader';
import { StatusBadge } from '@/components/ui/Badge';
import { Button } from '@/components/ui/Button';
import { Dialog } from '@/components/ui/Dialog';
import { EmptyState } from '@/components/ui/EmptyState';
import { CardListSkeleton } from '@/components/ui/Skeleton';
import { useToast } from '@/components/ui/Toast';
import { useAuth } from '@/features/auth/AuthContext';
import { applyToJobOpening, fetchCvStatus } from '@/features/pelamar/api';
import { fetchPublicCompanyDetail } from '@/features/public/api';
import { ApiError } from '@/lib/api/error';
import type { JobOpeningResource } from '@/lib/api/types';
import { getCompanyStatusMeta } from '@/lib/status';
import { toSafeExternalUrl } from '@/lib/url';

const MAX_CV_SIZE_BYTES = 5 * 1024 * 1024;

export function CompanyDetailPage(): React.ReactElement {
  const { id } = useParams<{ id: string }>();
  const companyId = Number.parseInt(id || '0', 10);
  const { user, isAuthenticated } = useAuth();
  const location = useLocation();
  const { notify } = useToast();
  const queryClient = useQueryClient();

  const [applyTarget, setApplyTarget] = React.useState<JobOpeningResource | null>(null);
  const [cvMode, setCvMode] = React.useState<'stored' | 'upload'>('stored');
  const [selectedFile, setSelectedFile] = React.useState<File | null>(null);
  const [applyError, setApplyError] = React.useState<string | null>(null);

  const companyQuery = useQuery({
    queryKey: ['public-company-detail', companyId],
    queryFn: () => fetchPublicCompanyDetail(companyId),
    enabled: Number.isFinite(companyId) && companyId > 0,
  });

  const cvStatusQuery = useQuery({
    queryKey: ['cv-status'],
    queryFn: fetchCvStatus,
    enabled: isAuthenticated && user?.role === 'pelamar',
  });

  const savedCvPath = cvStatusQuery.data?.cv_path ?? null;

  React.useEffect(() => {
    if (applyTarget) {
      setApplyError(null);
      setSelectedFile(null);
      setCvMode(savedCvPath ? 'stored' : 'upload');
    }
  }, [applyTarget, savedCvPath]);

  const applyMutation = useMutation({
    mutationFn: async () => {
      if (!applyTarget) {
        throw new Error('Lowongan belum dipilih.');
      }
      if (cvMode === 'upload') {
        if (!selectedFile) {
          throw new Error('Pilih berkas CV PDF terlebih dahulu.');
        }
        return applyToJobOpening(applyTarget.id, { file: selectedFile });
      }
      if (!savedCvPath) {
        throw new Error('Anda belum memiliki CV tersimpan. Unggah PDF baru terlebih dahulu.');
      }
      return applyToJobOpening(applyTarget.id, { cvPath: savedCvPath });
    },
    onSuccess: (res) => {
      notify({
        title: 'Lamaran terkirim',
        description: res.message,
        tone: 'success',
      });
      setApplyTarget(null);
      void queryClient.invalidateQueries({ queryKey: ['my-job-applications'] });
    },
    onError: (err) => {
      if (err instanceof ApiError) {
        setApplyError(err.message);
      } else if (err instanceof Error) {
        setApplyError(err.message);
      } else {
        setApplyError('Gagal mengirim lamaran.');
      }
    },
  });

  const handleFileChange = (event: React.ChangeEvent<HTMLInputElement>): void => {
    const file = event.target.files?.[0] ?? null;
    setApplyError(null);
    if (!file) {
      setSelectedFile(null);
      return;
    }
    if (file.type !== 'application/pdf' && !file.name.toLowerCase().endsWith('.pdf')) {
      setApplyError('File CV harus berformat PDF.');
      setSelectedFile(null);
      return;
    }
    if (file.size > MAX_CV_SIZE_BYTES) {
      setApplyError('Ukuran file CV maksimal 5 MB.');
      setSelectedFile(null);
      return;
    }
    setSelectedFile(file);
  };

  if (companyQuery.isLoading) {
    return <CardListSkeleton rows={3} />;
  }

  if (companyQuery.isError || !companyQuery.data) {
    return (
      <div className="flex flex-col gap-4">
        <PageHeader
          title="Detail Perusahaan"
          action={
            <Button asChild variant="secondary">
              <Link to="/cari-pkl">Kembali ke pencarian</Link>
            </Button>
          }
        />
        <div
          role="alert"
          className="rounded-[var(--radius-md)] border border-[var(--status-danger-text)]/30 bg-[var(--status-danger-bg)] p-4 text-sm text-[var(--status-danger-text)]"
        >
          {companyQuery.error instanceof Error
            ? companyQuery.error.message
            : 'Perusahaan tidak ditemukan atau belum diverifikasi.'}
        </div>
      </div>
    );
  }

  const company = companyQuery.data;
  const safeWebsite = toSafeExternalUrl(company.website);
  const openings = company.job_openings ?? [];

  return (
    <div className="flex flex-col gap-6">
      <div>
        <Link
          to="/cari-pkl"
          className="mb-3 inline-flex items-center gap-1.5 text-sm font-medium text-[var(--text-secondary)] hover:text-[var(--text-primary)]"
        >
          <ArrowLeft className="h-4 w-4" aria-hidden="true" />
          <span>Kembali ke Cari PKL</span>
        </Link>

        <PageHeader
          title={company.nama}
          description={company.bidang || 'Perusahaan mitra PKL'}
          action={<StatusBadge meta={getCompanyStatusMeta(company.status)} />}
        />
      </div>

      {/* Profil perusahaan (tanpa mengekspos email publik) */}
      <section className="rounded-[var(--radius-md)] border border-[var(--border-default)] bg-[var(--bg-surface)] p-5">
        <h2>Profil Perusahaan</h2>
        <dl className="mt-3 grid grid-cols-1 gap-4 md:grid-cols-2">
          <div>
            <dt className="text-xs font-medium text-[var(--text-secondary)]">Bidang</dt>
            <dd className="mt-0.5 text-sm text-[var(--text-primary)]">{company.bidang || '-'}</dd>
          </div>
          <div>
            <dt className="text-xs font-medium text-[var(--text-secondary)]">Lokasi</dt>
            <dd className="mt-0.5 flex items-center gap-1.5 text-sm text-[var(--text-primary)]">
              <MapPin className="h-4 w-4 shrink-0 text-[var(--text-secondary)]" aria-hidden="true" />
              <span>{company.alamat || '-'}</span>
            </dd>
          </div>
          {safeWebsite ? (
            <div>
              <dt className="text-xs font-medium text-[var(--text-secondary)]">Situs Web</dt>
              <dd className="mt-0.5 text-sm">
                <a
                  href={safeWebsite}
                  target="_blank"
                  rel="noopener noreferrer"
                  className="inline-flex items-center gap-1 font-medium text-[var(--accent-primary)] hover:underline"
                >
                  <span>{safeWebsite}</span>
                  <ExternalLink className="h-3.5 w-3.5" aria-hidden="true" />
                </a>
              </dd>
            </div>
          ) : null}
          <div className="md:col-span-2">
            <dt className="text-xs font-medium text-[var(--text-secondary)]">Deskripsi</dt>
            <dd className="mt-1 whitespace-pre-line text-sm leading-5 text-[var(--text-primary)]">
              {company.deskripsi || 'Belum ada deskripsi perusahaan.'}
            </dd>
          </div>
        </dl>
      </section>

      {/* Lowongan perusahaan */}
      <section className="flex flex-col gap-3">
        <h2>Lowongan PKL Dibuka</h2>

        {openings.length === 0 ? (
          <EmptyState
            title="Belum ada lowongan aktif"
            description="Perusahaan ini belum membuka posisi PKL saat ini."
          />
        ) : (
          <ul className="flex flex-col gap-3">
            {openings.map((opening) => (
              <li
                key={opening.id}
                className="rounded-[var(--radius-md)] border border-[var(--border-default)] bg-[var(--bg-surface)] p-5"
              >
                <div className="flex flex-col gap-3 md:flex-row md:items-start md:justify-between">
                  <div className="min-w-0 flex-1">
                    <h3 className="text-base font-semibold text-[var(--text-primary)]">
                      {opening.judul}
                    </h3>
                    {opening.deskripsi ? (
                      <p className="mt-1 text-sm leading-5 text-[var(--text-secondary)]">
                        {opening.deskripsi}
                      </p>
                    ) : null}
                    {opening.skills_dicari.length > 0 ? (
                      <div className="mt-2.5 flex flex-wrap gap-1.5">
                        {opening.skills_dicari.map((skillItem) => (
                          <span
                            key={skillItem}
                            className="rounded-[var(--radius-sm)] border border-[var(--border-default)] bg-[var(--bg-subtle)] px-2 py-0.5 text-xs text-[var(--text-primary)]"
                          >
                            {skillItem}
                          </span>
                        ))}
                      </div>
                    ) : null}
                    <p className="mt-2 text-sm font-medium text-[var(--text-primary)] tabular-nums">
                      Kuota tersedia: {opening.kuota}
                    </p>
                  </div>

                  <div className="shrink-0">
                    {!isAuthenticated ? (
                      <Button asChild variant="primary">
                        <Link to="/login" state={{ from: location }}>
                          Masuk untuk melamar
                        </Link>
                      </Button>
                    ) : user?.role === 'pelamar' ? (
                      <Button
                        variant="primary"
                        onClick={() => setApplyTarget(opening)}
                      >
                        Lamar posisi ini
                      </Button>
                    ) : (
                      <span className="text-xs text-[var(--text-secondary)]">
                        Hanya akun pelamar yang dapat melamar
                      </span>
                    )}
                  </div>
                </div>
              </li>
            ))}
          </ul>
        )}
      </section>

      {/* Dialog lamar lowongan */}
      <Dialog
        open={Boolean(applyTarget)}
        onOpenChange={(open) => {
          if (!open) setApplyTarget(null);
        }}
        title={applyTarget ? `Lamar: ${applyTarget.judul}` : 'Lamar Lowongan'}
        description={`Kirim lamaran ke ${company.nama}.`}
        footer={
          <>
            <Button variant="secondary" onClick={() => setApplyTarget(null)}>
              Batal
            </Button>
            <Button
              variant="primary"
              isLoading={applyMutation.isPending}
              loadingText="Mengirim lamaran..."
              onClick={() => applyMutation.mutate()}
            >
              Kirim lamaran
            </Button>
          </>
        }
      >
        <div className="flex flex-col gap-4">
          {applyError ? (
            <div
              role="alert"
              className="rounded-[var(--radius-md)] border border-[var(--status-danger-text)]/30 bg-[var(--status-danger-bg)] p-3 text-sm leading-5 text-[var(--status-danger-text)]"
            >
              {applyError}
            </div>
          ) : null}

          <fieldset className="flex flex-col gap-2">
            <legend className="text-sm font-medium text-[var(--text-primary)]">
              Pilih berkas CV (PDF)
            </legend>

            <label className="flex min-h-11 items-center gap-2 rounded-[var(--radius-md)] border border-[var(--border-default)] px-3 py-2 text-sm cursor-pointer">
              <input
                type="radio"
                name="cv_source"
                checked={cvMode === 'stored'}
                disabled={!savedCvPath}
                onChange={() => {
                  setCvMode('stored');
                  setApplyError(null);
                }}
              />
              <span>
                Gunakan CV tersimpan di profil
                {!savedCvPath ? ' (belum tersedia)' : ''}
              </span>
            </label>

            <label className="flex min-h-11 items-center gap-2 rounded-[var(--radius-md)] border border-[var(--border-default)] px-3 py-2 text-sm cursor-pointer">
              <input
                type="radio"
                name="cv_source"
                checked={cvMode === 'upload'}
                onChange={() => {
                  setCvMode('upload');
                  setApplyError(null);
                }}
              />
              <span>Unggah berkas PDF baru (maksimal 5 MB)</span>
            </label>
          </fieldset>

          {cvMode === 'upload' ? (
            <div className="flex flex-col gap-1.5">
              <label htmlFor="apply-cv-file" className="text-sm font-medium text-[var(--text-primary)]">
                File CV PDF
              </label>
              <input
                id="apply-cv-file"
                type="file"
                accept=".pdf,application/pdf"
                onChange={handleFileChange}
                className="block w-full min-h-11 rounded-[var(--radius-md)] border border-[var(--border-default)] bg-[var(--bg-surface)] px-3 py-2 text-sm file:mr-3 file:rounded-[var(--radius-sm)] file:border file:border-[var(--border-default)] file:bg-[var(--bg-subtle)] file:px-3 file:py-1 file:text-sm file:font-medium"
              />
              {selectedFile ? (
                <p className="text-xs text-[var(--text-secondary)]">
                  Dipilih: {selectedFile.name} ({Math.ceil(selectedFile.size / 1024)} KB)
                </p>
              ) : null}
            </div>
          ) : null}
        </div>
      </Dialog>
    </div>
  );
}
