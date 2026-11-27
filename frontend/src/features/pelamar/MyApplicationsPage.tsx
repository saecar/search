import * as React from 'react';
import { useQuery } from '@tanstack/react-query';
import { Link } from 'react-router-dom';
import { PageHeader } from '@/components/layout/PageHeader';
import { StatusBadge } from '@/components/ui/Badge';
import { Button } from '@/components/ui/Button';
import { DataTable, type DataTableColumn } from '@/components/ui/DataTable';
import { Pagination } from '@/components/ui/Pagination';
import { fetchMyJobApplications } from '@/features/pelamar/api';
import type { JobApplicationResource } from '@/lib/api/types';
import { getApplicationStatusMeta } from '@/lib/status';
import { formatDateId } from '@/lib/url';

export function MyApplicationsPage(): React.ReactElement {
  const [page, setPage] = React.useState(1);

  const query = useQuery({
    queryKey: ['my-job-applications', page],
    queryFn: () => fetchMyJobApplications(page),
  });

  const columns: DataTableColumn<JobApplicationResource>[] = [
    {
      key: 'lowongan',
      header: 'Lowongan',
      render: (row) => (
        <span className="font-medium text-[var(--text-primary)]">
          {row.job_opening?.judul ?? `Lowongan #${row.job_opening_id}`}
        </span>
      ),
    },
    {
      key: 'perusahaan',
      header: 'Perusahaan',
      render: (row) => row.job_opening?.company?.nama ?? '-',
    },
    {
      key: 'tanggal',
      header: 'Tanggal Lamar',
      numeric: true,
      render: (row) => formatDateId(row.created_at),
    },
    {
      key: 'status',
      header: 'Status',
      render: (row) => <StatusBadge meta={getApplicationStatusMeta(row.status)} />,
    },
  ];

  return (
    <div className="flex flex-col gap-4">
      <PageHeader
        title="Lamaran Saya"
        description="Daftar seluruh lamaran PKL yang telah Anda kirim."
        action={
          <Button asChild variant="primary">
            <Link to="/cari-pkl">Cari lowongan baru</Link>
          </Button>
        }
      />

      <DataTable
        ariaLabel="Daftar lamaran saya"
        rows={query.data?.data ?? []}
        columns={columns}
        getRowId={(row) => row.id}
        mobileTitle={(row) => row.job_opening?.judul ?? `Lowongan #${row.job_opening_id}`}
        isLoading={query.isLoading}
        errorMessage={
          query.isError
            ? query.error instanceof Error
              ? query.error.message
              : 'Gagal memuat riwayat lamaran.'
            : null
        }
        onRetry={() => void query.refetch()}
        emptyTitle="Belum ada lamaran"
        emptyDescription="Anda belum mengirim lamaran ke lowongan PKL mana pun."
        emptyAction={
          <Button asChild variant="primary">
            <Link to="/cari-pkl">Cari PKL sekarang</Link>
          </Button>
        }
      />

      {query.data?.meta ? (
        <Pagination
          currentPage={query.data.meta.current_page}
          lastPage={query.data.meta.last_page}
          total={query.data.meta.total}
          onPageChange={setPage}
        />
      ) : null}
    </div>
  );
}
