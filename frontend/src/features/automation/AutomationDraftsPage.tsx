import * as React from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { AlertCircle, Check, Edit3, Send } from 'lucide-react';
import { PageHeader } from '@/components/layout/PageHeader';
import { StatusBadge } from '@/components/ui/Badge';
import { Button } from '@/components/ui/Button';
import { DataTable, type DataTableColumn } from '@/components/ui/DataTable';
import { Dialog } from '@/components/ui/Dialog';
import { FormField } from '@/components/ui/FormField';
import { Input } from '@/components/ui/Input';
import { Pagination } from '@/components/ui/Pagination';
import { Select } from '@/components/ui/Select';
import { Sheet } from '@/components/ui/Sheet';
import { Textarea } from '@/components/ui/Textarea';
import { useToast } from '@/components/ui/Toast';
import {
  approveDraft,
  bulkApproveDrafts,
  fetchDrafts,
  fetchQueueStatus,
  triggerSendNow,
  updateDraft,
} from '@/features/automation/api';
import { ModeBanner } from '@/features/automation/components/ModeBanner';
import { formatOutreachModeLabel } from '@/features/automation/modeFormat';
import { ApiError, extractFieldError } from '@/lib/api/error';
import { useRateLimitCooldown } from '@/lib/api/rateLimitStore';
import type { OutreachMessageResource } from '@/lib/api/types';
import { getOutreachStatusMeta } from '@/lib/status';
import { formatDateTimeId } from '@/lib/url';

function countWords(text: string): number {
  const trimmed = text.trim();
  if (!trimmed) {
    return 0;
  }
  return trimmed.split(/\s+/).length;
}

const READ_ONLY_STATUSES = new Set(['sent', 'sending']);
const LOCKED_FROM_BULK_APPROVE = new Set(['sent', 'sending', 'needs_review']);

export function AutomationDraftsPage(): React.ReactElement {
  const { notify } = useToast();
  const queryClient = useQueryClient();
  const sendNowCooldown = useRateLimitCooldown('automation.send_now');

  const [page, setPage] = React.useState(1);
  const [statusFilter, setStatusFilter] = React.useState('');
  const [selectedIds, setSelectedIds] = React.useState<Set<string | number>>(() => new Set());
  const [activeDraft, setActiveDraft] = React.useState<OutreachMessageResource | null>(null);
  const [subjectInput, setSubjectInput] = React.useState('');
  const [bodyInput, setBodyInput] = React.useState('');
  const [editorError, setEditorError] = React.useState<unknown>(null);
  const [approveViolations, setApproveViolations] = React.useState<string[]>([]);
  const [sendConfirmOpen, setSendConfirmOpen] = React.useState(false);

  const queueQuery = useQuery({
    queryKey: ['automation-queue-status'],
    queryFn: fetchQueueStatus,
  });

  const draftsQuery = useQuery({
    queryKey: ['automation-drafts', { page, status: statusFilter }],
    queryFn: () =>
      fetchDrafts({
        page,
        per_page: 15,
        status: statusFilter || undefined,
      }),
    refetchInterval: (query) => {
      const items = query.state.data?.data ?? [];
      return items.some((d) => d.status === 'queued' || d.status === 'sending') ? 5000 : false;
    },
    refetchIntervalInBackground: false,
  });

  const openEditor = (draft: OutreachMessageResource): void => {
    setActiveDraft(draft);
    setSubjectInput(draft.subject);
    setBodyInput(draft.body);
    setEditorError(null);
    setApproveViolations([]);
  };

  const saveDraftMutation = useMutation({
    mutationFn: ({ id, subject, body }: { id: number; subject: string; body: string }) =>
      updateDraft(id, { subject, body }),
    onSuccess: (res) => {
      setEditorError(null);
      setApproveViolations([]);
      setActiveDraft(res.data);
      notify({
        title: 'Draft disimpan',
        description: res.message,
        tone: 'success',
      });
      void queryClient.invalidateQueries({ queryKey: ['automation-drafts'] });
      void queryClient.invalidateQueries({ queryKey: ['automation-queue-status'] });
    },
    onError: (err) => {
      setEditorError(err);
    },
  });

  const approveMutation = useMutation({
    mutationFn: (id: number) => approveDraft(id),
    onSuccess: (res) => {
      setEditorError(null);
      setApproveViolations([]);
      if (activeDraft?.id === res.data.id) {
        setActiveDraft(res.data);
      }
      notify({
        title: 'Draft masuk antrean',
        description: res.message,
        tone: 'success',
      });
      void queryClient.invalidateQueries({ queryKey: ['automation-drafts'] });
      void queryClient.invalidateQueries({ queryKey: ['automation-queue-status'] });
    },
    onError: (err) => {
      setEditorError(err);
      if (err instanceof ApiError && err.rawBody && typeof err.rawBody === 'object') {
        const record = err.rawBody as { violations?: unknown };
        if (Array.isArray(record.violations)) {
          setApproveViolations(record.violations.map((v) => String(v)));
          return;
        }
      }
      setApproveViolations([]);
    },
  });

  const bulkApproveMutation = useMutation({
    mutationFn: (ids: number[]) => bulkApproveDrafts(ids),
    onSuccess: (res) => {
      setSelectedIds(new Set());
      notify({
        title: 'Persetujuan massal selesai',
        description: `${res.message} Disetujui: ${res.updated_count}, ditolak linter: ${res.rejected_count}.`,
        tone: res.rejected_count > 0 ? 'warning' : 'success',
      });
      void queryClient.invalidateQueries({ queryKey: ['automation-drafts'] });
      void queryClient.invalidateQueries({ queryKey: ['automation-queue-status'] });
    },
    onError: (err) => {
      notify({
        title: 'Gagal menyetujui draft terpilih',
        description: err instanceof Error ? err.message : 'Terjadi kesalahan.',
        tone: 'danger',
      });
    },
  });

  const sendNowMutation = useMutation({
    mutationFn: triggerSendNow,
    onSuccess: (res) => {
      setSendConfirmOpen(false);
      notify({
        title: 'Antrean pengiriman dipicu',
        description: res.output ? `${res.message} ${res.output}` : res.message,
        tone: 'info',
      });
      void queryClient.invalidateQueries({ queryKey: ['automation-drafts'] });
      void queryClient.invalidateQueries({ queryKey: ['automation-queue-status'] });
    },
    onError: (err) => {
      notify({
        title: 'Gagal memicu pengiriman',
        description: err instanceof Error ? err.message : 'Terjadi kesalahan.',
        tone: 'danger',
      });
    },
  });

  const rows = React.useMemo(
    () => draftsQuery.data?.data ?? [],
    [draftsQuery.data?.data],
  );
  const approvableSelectedIds = React.useMemo(
    () =>
      rows
        .filter((row) => selectedIds.has(row.id) && !LOCKED_FROM_BULK_APPROVE.has(row.status))
        .map((row) => row.id),
    [rows, selectedIds],
  );

  const columns: DataTableColumn<OutreachMessageResource>[] = [
    {
      key: 'company',
      header: 'Perusahaan',
      hideInMobileCard: true,
      render: (row) => (
        <div>
          <p className="font-medium text-[var(--text-primary)]">
            {row.company?.nama || `Perusahaan #${row.company_id}`}
          </p>
          {row.company?.email ? (
            <p className="text-xs text-[var(--text-secondary)]">{row.company.email}</p>
          ) : null}
        </div>
      ),
    },
    {
      key: 'subject',
      header: 'Subjek & Panjang Isi',
      render: (row) => {
        const words = countWords(row.body);
        const wordIssue = words < 80 || words > 180;
        return (
          <div className="space-y-0.5">
            <p className="font-medium text-[var(--text-primary)]">{row.subject}</p>
            <p
              className={`text-xs tabular-nums ${
                wordIssue ? 'text-[var(--status-danger-text)]' : 'text-[var(--text-secondary)]'
              }`}
            >
              {words} kata
            </p>
          </div>
        );
      },
    },
    {
      key: 'status',
      header: 'Status',
      render: (row) => (
        <div className="space-y-1">
          <StatusBadge meta={getOutreachStatusMeta(row.status)} />
          {row.error ? (
            <p className="max-w-xs text-xs leading-4 text-[var(--status-danger-text)]">
              {row.error}
            </p>
          ) : null}
        </div>
      ),
    },
    {
      key: 'actions',
      header: 'Aksi',
      render: (row) => (
        <div className="flex flex-wrap items-center gap-2">
          <Button variant="secondary" size="sm" onClick={() => openEditor(row)}>
            <Edit3 className="h-4 w-4" aria-hidden="true" />
            <span>{READ_ONLY_STATUSES.has(row.status) ? 'Lihat' : 'Sunting'}</span>
          </Button>
          {row.status === 'draft' ? (
            <Button
              size="sm"
              disabled={approveMutation.isPending}
              onClick={() => approveMutation.mutate(row.id)}
            >
              <Check className="h-4 w-4" aria-hidden="true" />
              <span>Setujui</span>
            </Button>
          ) : null}
        </div>
      ),
    },
  ];

  const wordCount = countWords(bodyInput);
  const wordCountValid = wordCount >= 80 && wordCount <= 180;
  const activeDraftReadOnly = activeDraft ? READ_ONLY_STATUSES.has(activeDraft.status) : false;
  const queueStatus = queueQuery.data;

  return (
    <div className="space-y-6">
      <PageHeader
        title="Draft & Antrean Kirim"
        description="Sunting isi surat, setujui draft ke antrean pengiriman, dan pantau status kirim serta log."
        action={
          <Button
            disabled={sendNowCooldown > 0 || sendNowMutation.isPending}
            onClick={() => setSendConfirmOpen(true)}
          >
            <Send className="h-4 w-4" aria-hidden="true" />
            <span>
              {sendNowCooldown > 0 ? `Tunggu ${sendNowCooldown} dtk` : 'Kirim Sekarang'}
            </span>
          </Button>
        }
      />

      {queueStatus ? <ModeBanner queueStatus={queueStatus} /> : null}

      <div className="flex flex-wrap items-end justify-between gap-3 rounded-[var(--radius-md)] border border-[var(--border-default)] bg-[var(--bg-surface)] p-4">
        <div className="w-full sm:w-64 space-y-1">
          <label
            htmlFor="draft-status-filter"
            className="block text-sm font-medium text-[var(--text-primary)]"
          >
            Filter Status Pesan
          </label>
          <Select
            id="draft-status-filter"
            value={statusFilter}
            onValueChange={(val) => {
              setStatusFilter(val);
              setSelectedIds(new Set());
              setPage(1);
            }}
            options={[
              { value: '', label: 'Semua status' },
              { value: 'draft', label: 'Draft' },
              { value: 'invalid', label: 'Tidak valid' },
              { value: 'queued', label: 'Antre' },
              { value: 'sending', label: 'Mengirim' },
              { value: 'sent', label: 'Terkirim' },
              { value: 'simulated', label: 'Simulasi' },
              { value: 'needs_review', label: 'Perlu ditinjau' },
              { value: 'failed', label: 'Gagal' },
            ]}
          />
        </div>

        <Button
          variant="secondary"
          disabled={approvableSelectedIds.length === 0 || bulkApproveMutation.isPending}
          onClick={() => bulkApproveMutation.mutate(approvableSelectedIds)}
        >
          <Check className="h-4 w-4" aria-hidden="true" />
          <span className="tabular-nums">
            Setujui Terpilih ({approvableSelectedIds.length})
          </span>
        </Button>
      </div>

      <DataTable
        rows={rows}
        columns={columns}
        getRowId={(row) => row.id}
        ariaLabel="Daftar draft dan antrean outreach"
        isLoading={draftsQuery.isLoading}
        errorMessage={
          draftsQuery.isError
            ? draftsQuery.error instanceof Error
              ? draftsQuery.error.message
              : 'Gagal memuat daftar draft.'
            : null
        }
        onRetry={() => void draftsQuery.refetch()}
        selectedIds={selectedIds}
        onToggleRow={(id, selected) => {
          setSelectedIds((prev) => {
            const next = new Set(prev);
            if (selected) {
              next.add(id);
            } else {
              next.delete(id);
            }
            return next;
          });
        }}
        onToggleAll={(selected) => {
          if (!selected) {
            setSelectedIds(new Set());
            return;
          }
          setSelectedIds(
            new Set(rows.filter((r) => !LOCKED_FROM_BULK_APPROVE.has(r.status)).map((r) => r.id)),
          );
        }}
        mobileTitle={(row) => row.company?.nama || `Perusahaan #${row.company_id}`}
        emptyTitle="Belum ada draft outreach"
        emptyDescription="Pilih perusahaan di menu Review Kecocokan untuk menghasilkan draft email."
      />

      {draftsQuery.data?.meta ? (
        <Pagination
          currentPage={draftsQuery.data.meta.current_page}
          lastPage={draftsQuery.data.meta.last_page}
          total={draftsQuery.data.meta.total}
          onPageChange={(nextPage) => {
            setSelectedIds(new Set());
            setPage(nextPage);
          }}
        />
      ) : null}

      {queueStatus && queueStatus.recent_logs.length > 0 ? (
        <section aria-label="Log pengiriman terbaru" className="space-y-3">
          <h2 className="text-xl leading-7 font-semibold text-[var(--text-primary)]">
            Log Eksekusi Pengiriman Terbaru
          </h2>
          <DataTable
            rows={queueStatus.recent_logs}
            columns={[
              {
                key: 'company',
                header: 'Perusahaan',
                hideInMobileCard: true,
                render: (log) => (
                  <div>
                    <p className="font-medium text-[var(--text-primary)]">
                      {log.company_nama || `Pesan #${log.outreach_message_id}`}
                    </p>
                    {log.company_email ? (
                      <p className="text-xs text-[var(--text-secondary)]">{log.company_email}</p>
                    ) : null}
                  </div>
                ),
              },
              {
                key: 'result',
                header: 'Hasil',
                render: (log) => <StatusBadge meta={getOutreachStatusMeta(log.result)} />,
              },
              {
                key: 'attempt',
                header: 'Percobaan',
                numeric: true,
                render: (log) => <span className="tabular-nums">Ke-{log.attempt}</span>,
              },
              {
                key: 'error',
                header: 'Keterangan',
                render: (log) => log.error || '-',
              },
              {
                key: 'created_at',
                header: 'Waktu',
                render: (log) => formatDateTimeId(log.created_at),
              },
            ]}
            getRowId={(log) => log.id}
            ariaLabel="Log pengiriman outreach terbaru"
            mobileTitle={(log) => log.company_nama || `Pesan #${log.outreach_message_id}`}
          />
        </section>
      ) : null}

      <Sheet
        open={Boolean(activeDraft)}
        onOpenChange={(open) => {
          if (!open) {
            setActiveDraft(null);
          }
        }}
        mode="side-drawer"
        title={activeDraft?.company?.nama || 'Sunting Draft Outreach'}
        description={activeDraft?.company?.email || undefined}
        footer={
          activeDraft ? (
            <>
              <Button variant="secondary" onClick={() => setActiveDraft(null)}>
                Tutup
              </Button>
              {!activeDraftReadOnly ? (
                <>
                  <Button
                    variant="secondary"
                    disabled={saveDraftMutation.isPending}
                    onClick={() =>
                      saveDraftMutation.mutate({
                        id: activeDraft.id,
                        subject: subjectInput,
                        body: bodyInput,
                      })
                    }
                  >
                    {saveDraftMutation.isPending ? 'Menyimpan...' : 'Simpan Draft'}
                  </Button>
                  <Button
                    disabled={approveMutation.isPending}
                    onClick={() => approveMutation.mutate(activeDraft.id)}
                  >
                    {approveMutation.isPending ? 'Menyetujui...' : 'Setujui ke Antrean'}
                  </Button>
                </>
              ) : null}
            </>
          ) : undefined
        }
      >
        {activeDraft ? (
          <div className="space-y-4">
            <div className="flex flex-wrap items-center justify-between gap-2">
              <StatusBadge meta={getOutreachStatusMeta(activeDraft.status)} />
              {activeDraft.ai_model ? (
                <span className="text-xs text-[var(--text-secondary)]">
                  Model: {activeDraft.ai_model}
                </span>
              ) : null}
            </div>

            {activeDraftReadOnly ? (
              <div
                role="status"
                className="rounded-[var(--radius-md)] border border-[var(--status-info-text)]/25 bg-[var(--status-info-bg)] p-3 text-sm text-[var(--status-info-text)]"
              >
                Pesan berstatus {getOutreachStatusMeta(activeDraft.status).label} dan terkunci agar tidak berubah saat pengiriman berlangsung atau setelah terkirim.
              </div>
            ) : null}

            {activeDraft.error ? (
              <div
                role="alert"
                className="flex items-start gap-2 rounded-[var(--radius-md)] border border-[var(--status-danger-text)]/30 bg-[var(--status-danger-bg)] p-3 text-sm text-[var(--status-danger-text)]"
              >
                <AlertCircle className="mt-0.5 h-4 w-4 shrink-0" aria-hidden="true" />
                <span>{activeDraft.error}</span>
              </div>
            ) : null}

            {approveViolations.length > 0 ? (
              <div
                role="alert"
                className="rounded-[var(--radius-md)] border border-[var(--status-danger-text)]/30 bg-[var(--status-danger-bg)] p-3 text-sm text-[var(--status-danger-text)]"
              >
                <p className="font-semibold">Draft ditolak oleh pemeriksaan kualitas:</p>
                <ul className="mt-1 list-disc pl-5 space-y-1">
                  {approveViolations.map((msg, idx) => (
                    <li key={idx}>{msg}</li>
                  ))}
                </ul>
              </div>
            ) : null}

            <FormField
              id="draft-subject"
              label="Subjek Email"
              required
              error={extractFieldError(editorError, 'subject')}
            >
              <Input
                value={subjectInput}
                disabled={activeDraftReadOnly}
                onChange={(e) => setSubjectInput(e.target.value)}
              />
            </FormField>

            <div className="space-y-1.5">
              <FormField
                id="draft-body"
                label="Isi Surat Lamaran PKL"
                required
                error={extractFieldError(editorError, 'body')}
              >
                <Textarea
                  rows={10}
                  value={bodyInput}
                  disabled={activeDraftReadOnly}
                  onChange={(e) => setBodyInput(e.target.value)}
                />
              </FormField>
              <div className="flex flex-wrap items-center justify-between gap-2 text-xs leading-4">
                <span
                  className={`font-medium tabular-nums ${
                    wordCountValid
                      ? 'text-[var(--status-success-text)]'
                      : 'text-[var(--status-warning-text)]'
                  }`}
                >
                  Jumlah kata: {wordCount} kata{' '}
                  {wordCountValid
                    ? '(memenuhi rentang 80-180 kata)'
                    : '(disarankan 80-180 kata tanpa tautan, email, nomor HP, atau placeholder)'}
                </span>
              </div>
            </div>
          </div>
        ) : null}
      </Sheet>

      <Dialog
        open={sendConfirmOpen}
        onOpenChange={setSendConfirmOpen}
        title="Konfirmasi Jalankan Pengiriman Antrean"
        description="Pastikan mode pengiriman dan daftar antrean sudah sesuai sebelum memicu worker."
        footer={
          <>
            <Button variant="secondary" onClick={() => setSendConfirmOpen(false)}>
              Batal
            </Button>
            <Button
              disabled={sendNowMutation.isPending || sendNowCooldown > 0}
              onClick={() => sendNowMutation.mutate()}
            >
              {sendNowMutation.isPending ? 'Memicu...' : 'Ya, Jalankan Sekarang'}
            </Button>
          </>
        }
      >
        {queueStatus ? (
          <div className="space-y-3 text-sm leading-5 text-[var(--text-primary)]">
            <p>
              Mode terkonfigurasi:{' '}
              <strong>{formatOutreachModeLabel(queueStatus.configured_mode)}</strong>
            </p>
            <p>
              Mode efektif saat ini:{' '}
              <strong>{formatOutreachModeLabel(queueStatus.effective_mode)}</strong>
            </p>
            <p className="tabular-nums">
              Jumlah pesan dalam antrean siap proses: <strong>{queueStatus.queued_count}</strong>
            </p>
            <p className="rounded-[var(--radius-md)] border border-[var(--border-default)] bg-[var(--bg-page)] p-3 text-[var(--text-secondary)]">
              {queueStatus.effective_mode === 'live'
                ? 'Peringatan: pada mode Live, email akan benar-benar dikirim melalui Gmail API ke penerima.'
                : `Pada mode ${queueStatus.effective_mode}, pesan tidak dikirim ke seluruh penerima publik; pesan non-allowlist dicatat berstatus Simulasi.`}
            </p>
          </div>
        ) : (
          <p className="text-sm text-[var(--text-secondary)]">Memuat status antrean...</p>
        )}
      </Dialog>
    </div>
  );
}
