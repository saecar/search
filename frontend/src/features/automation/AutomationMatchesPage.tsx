import * as React from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { FilePlus2, Filter, Sparkles } from 'lucide-react';
import { useNavigate } from 'react-router-dom';
import { PageHeader } from '@/components/layout/PageHeader';
import { StatusBadge } from '@/components/ui/Badge';
import { Button } from '@/components/ui/Button';
import { DataTable, type DataTableColumn } from '@/components/ui/DataTable';
import { Pagination } from '@/components/ui/Pagination';
import { Select } from '@/components/ui/Select';
import { Sheet } from '@/components/ui/Sheet';
import { useToast } from '@/components/ui/Toast';
import {
  bulkSelectMatches,
  fetchMatches,
  generateDrafts,
  reviewMatch,
  triggerAiMatches,
} from '@/features/automation/api';
import { useRateLimitCooldown } from '@/lib/api/rateLimitStore';
import type { CompanyMatchResource } from '@/lib/api/types';
import { getMatchLabelMeta } from '@/lib/status';

export function AutomationMatchesPage(): React.ReactElement {
  const { notify } = useToast();
  const navigate = useNavigate();
  const queryClient = useQueryClient();
  const aiCooldown = useRateLimitCooldown('automation.ai');

  const [page, setPage] = React.useState(1);
  const [labelFilter, setLabelFilter] = React.useState('');
  const [selectedFilter, setSelectedFilter] = React.useState('');
  const [filterOpen, setFilterOpen] = React.useState(false);

  const isSelectedQuery =
    selectedFilter === 'true' ? true : selectedFilter === 'false' ? false : undefined;

  const matchesQuery = useQuery({
    queryKey: ['automation-matches', { page, label: labelFilter, is_selected: isSelectedQuery }],
    queryFn: () =>
      fetchMatches({
        page,
        per_page: 15,
        label: labelFilter || undefined,
        is_selected: isSelectedQuery,
      }),
  });

  const triggerMatchMutation = useMutation({
    mutationFn: () => triggerAiMatches(null),
    onSuccess: (res) => {
      notify({
        title: 'Pencocokan AI dijadwalkan',
        description: res.message,
        tone: 'info',
      });
      void queryClient.invalidateQueries({ queryKey: ['automation-matches'] });
    },
    onError: (err) => {
      notify({
        title: 'Gagal memulai pencocokan AI',
        description: err instanceof Error ? err.message : 'Terjadi kesalahan.',
        tone: 'danger',
      });
    },
  });

  const reviewMutation = useMutation({
    mutationFn: ({
      id,
      payload,
    }: {
      id: number;
      payload: { label_override?: 'cocok' | 'ragu' | 'tidak_cocok' | null; is_selected?: boolean };
    }) => reviewMatch(id, payload),
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: ['automation-matches'] });
      void queryClient.invalidateQueries({ queryKey: ['automation-matches-summary'] });
    },
    onError: (err) => {
      notify({
        title: 'Gagal memperbarui kecocokan',
        description: err instanceof Error ? err.message : 'Terjadi kesalahan.',
        tone: 'danger',
      });
    },
  });

  const bulkSelectMutation = useMutation({
    mutationFn: bulkSelectMatches,
    onSuccess: (res) => {
      notify({
        title: 'Pilihan diperbarui',
        description: res.message,
        tone: 'success',
      });
      void queryClient.invalidateQueries({ queryKey: ['automation-matches'] });
    },
    onError: (err) => {
      notify({
        title: 'Gagal memperbarui pilihan massal',
        description: err instanceof Error ? err.message : 'Terjadi kesalahan.',
        tone: 'danger',
      });
    },
  });

  const generateDraftsMutation = useMutation({
    mutationFn: (matchIds: number[] | null) => generateDrafts(matchIds),
    onSuccess: (res) => {
      notify({
        title: 'Pembuatan draft dijadwalkan',
        description: res.message,
        tone: 'success',
      });
      void queryClient.invalidateQueries({ queryKey: ['automation-drafts'] });
      void queryClient.invalidateQueries({ queryKey: ['automation-queue-status'] });
      navigate('/automation/drafts');
    },
    onError: (err) => {
      notify({
        title: 'Gagal membuat draft',
        description: err instanceof Error ? err.message : 'Terjadi kesalahan.',
        tone: 'danger',
      });
    },
  });

  const rows = React.useMemo(
    () => matchesQuery.data?.data ?? [],
    [matchesQuery.data?.data],
  );
  const selectedIdsOnPage = React.useMemo(
    () => new Set<string | number>(rows.filter((r) => r.is_selected).map((r) => r.id)),
    [rows],
  );
  const selectedMatchIdsOnPage = React.useMemo(
    () => rows.filter((r) => r.is_selected).map((r) => r.id),
    [rows],
  );

  const columns: DataTableColumn<CompanyMatchResource>[] = [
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
          {row.company?.bidang ? (
            <p className="text-xs text-[var(--text-secondary)]">{row.company.bidang}</p>
          ) : null}
        </div>
      ),
    },
    {
      key: 'skor',
      header: 'Skor',
      numeric: true,
      render: (row) => (
        <span className="font-semibold text-[var(--text-primary)] tabular-nums">
          {row.skor}%
        </span>
      ),
    },
    {
      key: 'effective_label',
      header: 'Status Kecocokan',
      render: (row) => <StatusBadge meta={getMatchLabelMeta(row.effective_label)} />,
    },
    {
      key: 'label_override',
      header: 'Penyesuaian Label',
      render: (row) => (
        <Select
          aria-label={`Sesuaikan label ${row.company?.nama || row.id}`}
          value={row.label_override ?? ''}
          onValueChange={(nextVal) =>
            reviewMutation.mutate({
              id: row.id,
              payload: {
                label_override:
                  nextVal === '' ? null : (nextVal as 'cocok' | 'ragu' | 'tidak_cocok'),
              },
            })
          }
          options={[
            { value: '', label: `Otomatis (${getMatchLabelMeta(row.label).label})` },
            { value: 'cocok', label: 'Cocok' },
            { value: 'ragu', label: 'Ragu' },
            { value: 'tidak_cocok', label: 'Tidak cocok' },
          ]}
          className="min-w-44"
        />
      ),
    },
    {
      key: 'alasan',
      header: 'Alasan AI',
      render: (row) => (
        <p className="max-w-md text-sm leading-5 text-[var(--text-secondary)]">{row.alasan}</p>
      ),
    },
  ];

  return (
    <div className="space-y-6">
      <PageHeader
        title="Review Kecocokan AI"
        description="Tinjau skor kecocokan CV dengan profil perusahaan, ubah label bila perlu, lalu buat draft untuk perusahaan terpilih."
        action={
          <Button
            disabled={aiCooldown > 0 || triggerMatchMutation.isPending}
            onClick={() => triggerMatchMutation.mutate()}
          >
            <Sparkles className="h-4 w-4" aria-hidden="true" />
            <span>
              {triggerMatchMutation.isPending
                ? 'Menjalankan...'
                : aiCooldown > 0
                  ? `Tunggu ${aiCooldown} dtk`
                  : 'Jalankan Pencocokan AI'}
            </span>
          </Button>
        }
      />

      <div className="hidden md:flex flex-wrap items-end justify-between gap-3 rounded-[var(--radius-md)] border border-[var(--border-default)] bg-[var(--bg-surface)] p-4">
        <div className="flex flex-wrap items-end gap-3">
          <div className="w-52 space-y-1">
            <label
              htmlFor="match-filter-label"
              className="block text-sm font-medium text-[var(--text-primary)]"
            >
              Label Efektif
            </label>
            <Select
              id="match-filter-label"
              value={labelFilter}
              onValueChange={(val) => {
                setLabelFilter(val);
                setPage(1);
              }}
              options={[
                { value: '', label: 'Semua label' },
                { value: 'cocok', label: 'Cocok' },
                { value: 'ragu', label: 'Ragu' },
                { value: 'tidak_cocok', label: 'Tidak cocok' },
              ]}
            />
          </div>

          <div className="w-52 space-y-1">
            <label
              htmlFor="match-filter-selected"
              className="block text-sm font-medium text-[var(--text-primary)]"
            >
              Status Pilihan Draft
            </label>
            <Select
              id="match-filter-selected"
              value={selectedFilter}
              onValueChange={(val) => {
                setSelectedFilter(val);
                setPage(1);
              }}
              options={[
                { value: '', label: 'Semua' },
                { value: 'true', label: 'Sudah dipilih' },
                { value: 'false', label: 'Belum dipilih' },
              ]}
            />
          </div>
        </div>

        <div className="flex flex-wrap items-center gap-2">
          <Button
            variant="secondary"
            disabled={rows.length === 0 || bulkSelectMutation.isPending}
            onClick={() =>
              bulkSelectMutation.mutate({
                match_ids: rows.map((r) => r.id),
                is_selected: true,
              })
            }
          >
            Pilih semua di halaman
          </Button>
          <Button
            disabled={
              aiCooldown > 0 ||
              generateDraftsMutation.isPending ||
              selectedMatchIdsOnPage.length === 0
            }
            onClick={() =>
              generateDraftsMutation.mutate(
                selectedMatchIdsOnPage.length > 0 ? selectedMatchIdsOnPage : null,
              )
            }
          >
            <FilePlus2 className="h-4 w-4" aria-hidden="true" />
            <span>
              {generateDraftsMutation.isPending
                ? 'Menyusun draft...'
                : aiCooldown > 0
                  ? `Tunggu ${aiCooldown} dtk`
                  : `Buat Draft untuk Terpilih (${selectedMatchIdsOnPage.length})`}
            </span>
          </Button>
        </div>
      </div>

      <div className="flex flex-wrap items-center justify-between gap-2 md:hidden">
        <Button variant="secondary" onClick={() => setFilterOpen(true)}>
          <Filter className="h-4 w-4" aria-hidden="true" />
          <span>Filter</span>
        </Button>

        <Button
          disabled={
            aiCooldown > 0 ||
            generateDraftsMutation.isPending ||
            selectedMatchIdsOnPage.length === 0
          }
          onClick={() =>
            generateDraftsMutation.mutate(
              selectedMatchIdsOnPage.length > 0 ? selectedMatchIdsOnPage : null,
            )
          }
        >
          <FilePlus2 className="h-4 w-4" aria-hidden="true" />
          <span>Buat Draft ({selectedMatchIdsOnPage.length})</span>
        </Button>
      </div>

      <Sheet
        open={filterOpen}
        onOpenChange={setFilterOpen}
        mode="bottom-filter"
        title="Filter Kecocokan"
      >
        <div className="space-y-4">
          <div className="space-y-1">
            <label
              htmlFor="match-mobile-label"
              className="block text-sm font-medium text-[var(--text-primary)]"
            >
              Label Efektif
            </label>
            <Select
              id="match-mobile-label"
              value={labelFilter}
              onValueChange={(val) => {
                setLabelFilter(val);
                setPage(1);
              }}
              options={[
                { value: '', label: 'Semua label' },
                { value: 'cocok', label: 'Cocok' },
                { value: 'ragu', label: 'Ragu' },
                { value: 'tidak_cocok', label: 'Tidak cocok' },
              ]}
            />
          </div>
          <div className="space-y-1">
            <label
              htmlFor="match-mobile-selected"
              className="block text-sm font-medium text-[var(--text-primary)]"
            >
              Status Pilihan Draft
            </label>
            <Select
              id="match-mobile-selected"
              value={selectedFilter}
              onValueChange={(val) => {
                setSelectedFilter(val);
                setPage(1);
              }}
              options={[
                { value: '', label: 'Semua' },
                { value: 'true', label: 'Sudah dipilih' },
                { value: 'false', label: 'Belum dipilih' },
              ]}
            />
          </div>
        </div>
      </Sheet>

      <DataTable
        rows={rows}
        columns={columns}
        getRowId={(row) => row.id}
        ariaLabel="Daftar kecocokan perusahaan"
        isLoading={matchesQuery.isLoading}
        errorMessage={
          matchesQuery.isError
            ? matchesQuery.error instanceof Error
              ? matchesQuery.error.message
              : 'Gagal memuat hasil pencocokan.'
            : null
        }
        onRetry={() => void matchesQuery.refetch()}
        selectedIds={selectedIdsOnPage}
        onToggleRow={(id, selected) =>
          reviewMutation.mutate({ id: Number(id), payload: { is_selected: selected } })
        }
        onToggleAll={(selected) => {
          if (rows.length === 0) {
            return;
          }
          bulkSelectMutation.mutate({
            match_ids: rows.map((r) => r.id),
            is_selected: selected,
          });
        }}
        mobileTitle={(row) => row.company?.nama || `Perusahaan #${row.company_id}`}
        emptyTitle="Belum ada data kecocokan"
        emptyDescription="Import daftar perusahaan terlebih dahulu lalu jalankan pencocokan AI."
      />

      {matchesQuery.data?.meta ? (
        <Pagination
          currentPage={matchesQuery.data.meta.current_page}
          lastPage={matchesQuery.data.meta.last_page}
          total={matchesQuery.data.meta.total}
          onPageChange={setPage}
        />
      ) : null}
    </div>
  );
}
