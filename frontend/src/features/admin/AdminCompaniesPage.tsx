import * as React from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Check, Filter, Search, XCircle } from 'lucide-react';
import { PageHeader } from '@/components/layout/PageHeader';
import { StatusBadge } from '@/components/ui/Badge';
import { Button } from '@/components/ui/Button';
import { DataTable, type DataTableColumn } from '@/components/ui/DataTable';
import { Input } from '@/components/ui/Input';
import { Pagination } from '@/components/ui/Pagination';
import { Select } from '@/components/ui/Select';
import { Sheet } from '@/components/ui/Sheet';
import { useToast } from '@/components/ui/Toast';
import { fetchAdminCompanies, verifyAdminCompany } from '@/features/admin/api';
import type { CompanyResource } from '@/lib/api/types';
import { getCompanyStatusMeta } from '@/lib/status';

export function AdminCompaniesPage(): React.ReactElement {
  const { notify } = useToast();
  const queryClient = useQueryClient();

  const [page, setPage] = React.useState(1);
  const [statusFilter, setStatusFilter] = React.useState('pending');
  const [sourceFilter, setSourceFilter] = React.useState('');
  const [qInput, setQInput] = React.useState('');
  const [appliedQ, setAppliedQ] = React.useState('');
  const [filterOpen, setFilterOpen] = React.useState(false);

  const companiesQuery = useQuery({
    queryKey: ['admin-companies', { page, status: statusFilter, source: sourceFilter, q: appliedQ }],
    queryFn: () =>
      fetchAdminCompanies({
        page,
        status: statusFilter || undefined,
        source: sourceFilter || undefined,
        q: appliedQ || undefined,
        per_page: 15,
      }),
  });

  const verifyMutation = useMutation({
    mutationFn: ({ id, status }: { id: number; status: 'verified' | 'rejected' }) =>
      verifyAdminCompany(id, status),
    onSuccess: (res) => {
      notify({
        title: 'Status diperbarui',
        description: res.message,
        tone: 'success',
      });
      void queryClient.invalidateQueries({ queryKey: ['admin-companies'] });
    },
    onError: (err) => {
      notify({
        title: 'Gagal memproses verifikasi',
        description: err instanceof Error ? err.message : 'Terjadi kesalahan.',
        tone: 'danger',
      });
    },
  });

  const handleApplySearch = (event?: React.FormEvent): void => {
    event?.preventDefault();
    setPage(1);
    setAppliedQ(qInput.trim());
    setFilterOpen(false);
  };

  const columns: DataTableColumn<CompanyResource>[] = [
    {
      key: 'nama',
      header: 'Perusahaan',
      render: (row) => (
        <div>
          <span className="font-medium text-[var(--text-primary)]">{row.nama}</span>
          {row.email ? (
            <p className="text-xs text-[var(--text-secondary)]">{row.email}</p>
          ) : null}
        </div>
      ),
    },
    {
      key: 'source',
      header: 'Sumber',
      render: (row) => (row.source === 'excel' ? 'Excel' : 'Portal'),
    },
    {
      key: 'bidang',
      header: 'Bidang',
      render: (row) => row.bidang || '-',
    },
    {
      key: 'status',
      header: 'Status',
      render: (row) => <StatusBadge meta={getCompanyStatusMeta(row.status)} />,
    },
    {
      key: 'aksi',
      header: 'Aksi',
      render: (row) => (
        <div className="flex flex-wrap gap-2">
          <Button
            variant="primary"
            size="sm"
            disabled={verifyMutation.isPending || row.status === 'verified'}
            onClick={() => verifyMutation.mutate({ id: row.id, status: 'verified' })}
          >
            <Check className="h-3.5 w-3.5" aria-hidden="true" />
            <span>Setujui</span>
          </Button>
          <Button
            variant="danger"
            size="sm"
            disabled={verifyMutation.isPending || row.status === 'rejected'}
            onClick={() => verifyMutation.mutate({ id: row.id, status: 'rejected' })}
          >
            <XCircle className="h-3.5 w-3.5" aria-hidden="true" />
            <span>Tolak</span>
          </Button>
        </div>
      ),
    },
  ];

  return (
    <div className="flex flex-col gap-4">
      <PageHeader
        title="Antrean Verifikasi Perusahaan"
        description="Periksa perusahaan dari portal maupun import Excel sebelum tampil ke publik."
        action={
          <Button
            variant="secondary"
            className="md:hidden"
            onClick={() => setFilterOpen(true)}
          >
            <Filter className="h-4 w-4" aria-hidden="true" />
            <span>Filter</span>
          </Button>
        }
      />

      {/* Filter Desktop */}
      <form
        onSubmit={handleApplySearch}
        className="hidden md:grid md:grid-cols-4 md:items-end md:gap-3 rounded-[var(--radius-md)] border border-[var(--border-default)] bg-[var(--bg-surface)] p-4"
      >
        <div className="flex flex-col gap-1.5">
          <label htmlFor="admin-q" className="text-sm font-medium text-[var(--text-primary)]">
            Cari nama atau email PT
          </label>
          <Input
            id="admin-q"
            value={qInput}
            onChange={(e) => setQInput(e.target.value)}
            placeholder="Kata kunci..."
          />
        </div>

        <div className="flex flex-col gap-1.5">
          <label htmlFor="admin-status" className="text-sm font-medium text-[var(--text-primary)]">
            Status verifikasi
          </label>
          <Select
            id="admin-status"
            value={statusFilter}
            onValueChange={(val) => {
              setPage(1);
              setStatusFilter(val);
            }}
            options={[
              { value: '', label: 'Semua status' },
              { value: 'pending', label: 'Menunggu' },
              { value: 'verified', label: 'Terverifikasi' },
              { value: 'rejected', label: 'Ditolak' },
            ]}
          />
        </div>

        <div className="flex flex-col gap-1.5">
          <label htmlFor="admin-source" className="text-sm font-medium text-[var(--text-primary)]">
            Sumber data
          </label>
          <Select
            id="admin-source"
            value={sourceFilter}
            onValueChange={(val) => {
              setPage(1);
              setSourceFilter(val);
            }}
            options={[
              { value: '', label: 'Semua sumber' },
              { value: 'portal', label: 'Portal perusahaan' },
              { value: 'excel', label: 'Import Excel' },
            ]}
          />
        </div>

        <Button type="submit" variant="primary">
          <Search className="h-4 w-4" aria-hidden="true" />
          <span>Terapkan</span>
        </Button>
      </form>

      {/* Bottom sheet filter mobile */}
      <Sheet
        open={filterOpen}
        onOpenChange={setFilterOpen}
        title="Filter Antrean Perusahaan"
        mode="bottom-filter"
        footer={
          <Button variant="primary" onClick={() => handleApplySearch()}>
            Terapkan filter
          </Button>
        }
      >
        <div className="flex flex-col gap-4">
          <div className="flex flex-col gap-1.5">
            <label htmlFor="admin-mobile-q" className="text-sm font-medium text-[var(--text-primary)]">
              Cari nama atau email PT
            </label>
            <Input
              id="admin-mobile-q"
              value={qInput}
              onChange={(e) => setQInput(e.target.value)}
            />
          </div>

          <div className="flex flex-col gap-1.5">
            <label htmlFor="admin-mobile-status" className="text-sm font-medium text-[var(--text-primary)]">
              Status
            </label>
            <Select
              id="admin-mobile-status"
              value={statusFilter}
              onValueChange={(val) => {
                setPage(1);
                setStatusFilter(val);
              }}
              options={[
                { value: '', label: 'Semua status' },
                { value: 'pending', label: 'Menunggu' },
                { value: 'verified', label: 'Terverifikasi' },
                { value: 'rejected', label: 'Ditolak' },
              ]}
            />
          </div>

          <div className="flex flex-col gap-1.5">
            <label htmlFor="admin-mobile-source" className="text-sm font-medium text-[var(--text-primary)]">
              Sumber
            </label>
            <Select
              id="admin-mobile-source"
              value={sourceFilter}
              onValueChange={(val) => {
                setPage(1);
                setSourceFilter(val);
              }}
              options={[
                { value: '', label: 'Semua sumber' },
                { value: 'portal', label: 'Portal perusahaan' },
                { value: 'excel', label: 'Import Excel' },
              ]}
            />
          </div>
        </div>
      </Sheet>

      <DataTable
        ariaLabel="Daftar antrean verifikasi perusahaan"
        rows={companiesQuery.data?.data ?? []}
        columns={columns}
        getRowId={(r) => r.id}
        mobileTitle={(r) => r.nama}
        isLoading={companiesQuery.isLoading}
        errorMessage={
          companiesQuery.isError
            ? companiesQuery.error instanceof Error
              ? companiesQuery.error.message
              : 'Gagal memuat antrean perusahaan.'
            : null
        }
        onRetry={() => void companiesQuery.refetch()}
        emptyTitle="Tidak ada perusahaan dalam antrean"
        emptyDescription="Tidak ditemukan data perusahaan yang sesuai dengan filter saat ini."
      />

      {companiesQuery.data?.meta ? (
        <Pagination
          currentPage={companiesQuery.data.meta.current_page}
          lastPage={companiesQuery.data.meta.last_page}
          total={companiesQuery.data.meta.total}
          onPageChange={setPage}
        />
      ) : null}
    </div>
  );
}
