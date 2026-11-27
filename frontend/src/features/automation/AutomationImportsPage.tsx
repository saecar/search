import * as React from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { AlertCircle, CheckCircle2, FileSpreadsheet, Upload } from 'lucide-react';
import { PageHeader } from '@/components/layout/PageHeader';
import { StatusBadge } from '@/components/ui/Badge';
import { Button } from '@/components/ui/Button';
import { DataTable, type DataTableColumn } from '@/components/ui/DataTable';
import { Pagination } from '@/components/ui/Pagination';
import { useToast } from '@/components/ui/Toast';
import {
  fetchImportBatches,
  previewCompanyImport,
  startCompanyImport,
} from '@/features/automation/api';
import { useRateLimitCooldown } from '@/lib/api/rateLimitStore';
import type { ImportBatchResource, ImportPreviewResponse } from '@/lib/api/types';
import { getImportStatusMeta } from '@/lib/status';
import { formatDateTimeId } from '@/lib/url';

export function AutomationImportsPage(): React.ReactElement {
  const { notify } = useToast();
  const queryClient = useQueryClient();
  const importCooldown = useRateLimitCooldown('automation.import');

  const [page, setPage] = React.useState(1);
  const [selectedFile, setSelectedFile] = React.useState<File | null>(null);
  const [previewResult, setPreviewResult] = React.useState<ImportPreviewResponse | null>(null);
  const [actionError, setActionError] = React.useState<string | null>(null);

  const batchesQuery = useQuery({
    queryKey: ['automation-imports', page],
    queryFn: () => fetchImportBatches(page, 15),
    refetchInterval: (query) => {
      const items = query.state.data?.data ?? [];
      return items.some((batch) => batch.status === 'processing') ? 4000 : false;
    },
    refetchIntervalInBackground: false,
  });

  const previewMutation = useMutation({
    mutationFn: (file: File) => previewCompanyImport(file),
    onSuccess: (res) => {
      setActionError(null);
      setPreviewResult(res);
      notify({
        title: 'Pratinjau selesai',
        description: `Terdeteksi ${res.summary.valid} baris valid dari ${res.summary.total} baris.`,
        tone: 'info',
      });
    },
    onError: (err) => {
      setPreviewResult(null);
      setActionError(err instanceof Error ? err.message : 'Gagal menganalisis berkas import.');
    },
  });

  const importMutation = useMutation({
    mutationFn: (file: File) => startCompanyImport(file),
    onSuccess: (res) => {
      setActionError(null);
      setSelectedFile(null);
      setPreviewResult(null);
      notify({
        title: 'Import dimulai',
        description: res.message,
        tone: 'success',
      });
      void queryClient.invalidateQueries({ queryKey: ['automation-imports'] });
    },
    onError: (err) => {
      setActionError(err instanceof Error ? err.message : 'Gagal mengunggah berkas import.');
    },
  });

  const handleFileChange = (event: React.ChangeEvent<HTMLInputElement>): void => {
    const file = event.target.files?.[0] ?? null;
    setSelectedFile(file);
    setPreviewResult(null);
    setActionError(null);
  };

  const columns: DataTableColumn<ImportBatchResource>[] = [
    {
      key: 'filename',
      header: 'Nama Berkas',
      hideInMobileCard: true,
      render: (row) => (
        <span className="font-medium text-[var(--text-primary)]">{row.filename}</span>
      ),
    },
    {
      key: 'status',
      header: 'Status',
      render: (row) => <StatusBadge meta={getImportStatusMeta(row.status)} />,
    },
    {
      key: 'total',
      header: 'Total',
      numeric: true,
      render: (row) => <span className="tabular-nums">{row.total}</span>,
    },
    {
      key: 'valid',
      header: 'Valid',
      numeric: true,
      render: (row) => <span className="tabular-nums">{row.valid}</span>,
    },
    {
      key: 'duplicate',
      header: 'Duplikat',
      numeric: true,
      render: (row) => <span className="tabular-nums">{row.duplicate}</span>,
    },
    {
      key: 'invalid',
      header: 'Tidak Valid',
      numeric: true,
      render: (row) => <span className="tabular-nums">{row.invalid}</span>,
    },
    {
      key: 'created_at',
      header: 'Diunggah Pada',
      render: (row) => formatDateTimeId(row.created_at),
    },
  ];

  const canStartImport =
    Boolean(selectedFile) &&
    Boolean(previewResult) &&
    (previewResult?.summary.valid ?? 0) > 0 &&
    importCooldown === 0 &&
    !importMutation.isPending;

  return (
    <div className="space-y-6">
      <PageHeader
        title="Import Perusahaan (Excel / CSV)"
        description="Analisis pratinjau data terlebih dahulu sebelum menyimpan ke antrean import. Maksimal 500 baris per berkas."
      />

      <section
        aria-label="Unggah dan pratinjau berkas import"
        className="rounded-[var(--radius-md)] border border-[var(--border-default)] bg-[var(--bg-surface)] p-5"
      >
        <div className="max-w-2xl space-y-4">
          <div className="space-y-1.5">
            <label
              htmlFor="import-excel-file"
              className="block text-sm leading-5 font-medium text-[var(--text-primary)]"
            >
              Berkas Daftar Perusahaan (.xlsx, .xls, .csv)
            </label>
            <input
              id="import-excel-file"
              type="file"
              accept=".xlsx,.xls,.csv"
              onChange={handleFileChange}
              className="block min-h-11 w-full rounded-[var(--radius-md)] border border-[var(--border-default)] bg-[var(--bg-page)] px-3 py-2 text-sm text-[var(--text-primary)] file:mr-3 file:rounded-[var(--radius-sm)] file:border file:border-[var(--border-default)] file:bg-[var(--bg-surface)] file:px-3 file:py-1.5 file:text-sm file:font-medium file:text-[var(--text-primary)]"
            />
            <p className="text-sm leading-5 text-[var(--text-secondary)]">
              Kolom minimal: nama perusahaan dan email HRD yang valid. Batas unggahan 10 MB dan maksimal 500 baris.
            </p>
          </div>

          {actionError ? (
            <div
              role="alert"
              className="flex items-start gap-2 rounded-[var(--radius-md)] border border-[var(--status-danger-text)]/30 bg-[var(--status-danger-bg)] p-3 text-sm text-[var(--status-danger-text)]"
            >
              <AlertCircle className="mt-0.5 h-4 w-4 shrink-0" aria-hidden="true" />
              <span>{actionError}</span>
            </div>
          ) : null}

          <div className="flex flex-wrap items-center gap-3">
            <Button
              variant="secondary"
              disabled={
                !selectedFile || importCooldown > 0 || previewMutation.isPending
              }
              onClick={() => {
                if (selectedFile) {
                  previewMutation.mutate(selectedFile);
                }
              }}
            >
              <FileSpreadsheet className="h-4 w-4" aria-hidden="true" />
              <span>
                {previewMutation.isPending
                  ? 'Menganalisis...'
                  : importCooldown > 0
                    ? `Tunggu ${importCooldown} dtk`
                    : 'Pratinjau Data'}
              </span>
            </Button>

            <Button
              disabled={!canStartImport}
              onClick={() => {
                if (selectedFile) {
                  importMutation.mutate(selectedFile);
                }
              }}
            >
              <Upload className="h-4 w-4" aria-hidden="true" />
              <span>
                {importMutation.isPending
                  ? 'Mengunggah...'
                  : importCooldown > 0
                    ? `Tunggu ${importCooldown} dtk`
                    : 'Proses Import'}
              </span>
            </Button>
          </div>
        </div>

        {previewResult ? (
          <div className="mt-6 space-y-4 border-t border-[var(--border-default)] pt-5">
            <div className="flex items-center gap-2 text-sm font-medium text-[var(--text-primary)]">
              <CheckCircle2
                className="h-4 w-4 text-[var(--status-success-text)]"
                aria-hidden="true"
              />
              <span>Hasil Pratinjau: {previewResult.message}</span>
            </div>

            <div className="grid grid-cols-2 gap-3 sm:grid-cols-4">
              <div className="rounded-[var(--radius-sm)] border border-[var(--border-default)] bg-[var(--bg-page)] p-3">
                <span className="text-xs text-[var(--text-secondary)]">Total Baris</span>
                <p className="mt-1 text-xl font-semibold text-[var(--text-primary)] tabular-nums">
                  {previewResult.summary.total}
                </p>
              </div>
              <div className="rounded-[var(--radius-sm)] border border-[var(--border-default)] bg-[var(--status-success-bg)] p-3">
                <span className="text-xs text-[var(--status-success-text)]">Valid</span>
                <p className="mt-1 text-xl font-semibold text-[var(--status-success-text)] tabular-nums">
                  {previewResult.summary.valid}
                </p>
              </div>
              <div className="rounded-[var(--radius-sm)] border border-[var(--border-default)] bg-[var(--status-warning-bg)] p-3">
                <span className="text-xs text-[var(--status-warning-text)]">Duplikat</span>
                <p className="mt-1 text-xl font-semibold text-[var(--status-warning-text)] tabular-nums">
                  {previewResult.summary.duplicate}
                </p>
              </div>
              <div className="rounded-[var(--radius-sm)] border border-[var(--border-default)] bg-[var(--status-danger-bg)] p-3">
                <span className="text-xs text-[var(--status-danger-text)]">Tidak Valid</span>
                <p className="mt-1 text-xl font-semibold text-[var(--status-danger-text)] tabular-nums">
                  {previewResult.summary.invalid}
                </p>
              </div>
            </div>

            {previewResult.summary.samples_invalid.length > 0 ? (
              <div className="rounded-[var(--radius-md)] border border-[var(--status-danger-text)]/25 bg-[var(--status-danger-bg)] p-4">
                <h3 className="text-sm leading-5 font-semibold text-[var(--status-danger-text)]">
                  Contoh Baris Bermasalah
                </h3>
                <ul className="mt-2 space-y-1.5 text-sm leading-5 text-[var(--status-danger-text)]">
                  {previewResult.summary.samples_invalid.map((item, idx) => {
                    if (typeof item === 'string') {
                      return <li key={idx}>{item}</li>;
                    }
                    const nama = typeof item.data.nama === 'string' ? item.data.nama : '';
                    const email = typeof item.data.email === 'string' ? item.data.email : '';
                    return (
                      <li key={`${item.row}-${idx}`} className="tabular-nums">
                        Baris {item.row}
                        {nama || email ? ` (${[nama, email].filter(Boolean).join(' - ')})` : ''}:{' '}
                        {item.reason}
                      </li>
                    );
                  })}
                </ul>
              </div>
            ) : null}

            {previewResult.summary.samples_valid.length > 0 ? (
              <div className="rounded-[var(--radius-md)] border border-[var(--border-default)] bg-[var(--bg-page)] p-4">
                <h3 className="text-sm leading-5 font-semibold text-[var(--text-primary)]">
                  Contoh Baris Valid
                </h3>
                <ul className="mt-2 space-y-1 text-sm leading-5 text-[var(--text-secondary)]">
                  {previewResult.summary.samples_valid.map((item, idx) => {
                    if (typeof item === 'string') {
                      return <li key={idx}>{item}</li>;
                    }
                    const nama = typeof item.data.nama === 'string' ? item.data.nama : '-';
                    const email = typeof item.data.email === 'string' ? item.data.email : '-';
                    const bidang = typeof item.data.bidang === 'string' ? item.data.bidang : '';
                    return (
                      <li key={`${item.row}-${idx}`} className="tabular-nums">
                        Baris {item.row}: <strong className="text-[var(--text-primary)]">{nama}</strong> ({email})
                        {bidang ? ` - ${bidang}` : ''}
                      </li>
                    );
                  })}
                </ul>
              </div>
            ) : null}
          </div>
        ) : null}
      </section>

      <section aria-label="Riwayat batch import" className="space-y-4">
        <div className="flex flex-wrap items-center justify-between gap-2">
          <h2 className="text-xl leading-7 font-semibold text-[var(--text-primary)]">
            Riwayat Batch Import
          </h2>
          {batchesQuery.data?.data.some((b) => b.status === 'processing') ? (
            <span className="text-xs leading-4 text-[var(--status-info-text)]">
              Memantau proses import secara otomatis
            </span>
          ) : null}
        </div>

        <DataTable
          rows={batchesQuery.data?.data ?? []}
          columns={columns}
          getRowId={(row) => row.id}
          ariaLabel="Riwayat import perusahaan"
          isLoading={batchesQuery.isLoading}
          errorMessage={
            batchesQuery.isError
              ? batchesQuery.error instanceof Error
                ? batchesQuery.error.message
                : 'Gagal memuat riwayat import.'
              : null
          }
          onRetry={() => void batchesQuery.refetch()}
          mobileTitle={(row) => row.filename}
          emptyTitle="Belum ada riwayat import"
          emptyDescription="Unggah berkas Excel atau CSV untuk memulai daftar perusahaan outreach."
        />

        {batchesQuery.data?.meta ? (
          <Pagination
            currentPage={batchesQuery.data.meta.current_page}
            lastPage={batchesQuery.data.meta.last_page}
            total={batchesQuery.data.meta.total}
            onPageChange={setPage}
          />
        ) : null}
      </section>
    </div>
  );
}
