import * as React from 'react';
import { useQuery } from '@tanstack/react-query';
import { Link, useSearchParams } from 'react-router-dom';
import { Filter, MapPin, Search } from 'lucide-react';
import { PageHeader } from '@/components/layout/PageHeader';
import { Button } from '@/components/ui/Button';
import { DataTable, type DataTableColumn } from '@/components/ui/DataTable';
import { Input } from '@/components/ui/Input';
import { Pagination } from '@/components/ui/Pagination';
import { Sheet } from '@/components/ui/Sheet';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/Tabs';
import { fetchPublicCompanies, fetchPublicJobOpenings } from '@/features/public/api';
import type { CompanyResource, JobOpeningResource } from '@/lib/api/types';

export function SearchPklPage(): React.ReactElement {
  const [searchParams, setSearchParams] = useSearchParams();
  const activeTab = searchParams.get('tab') === 'lowongan' ? 'lowongan' : 'perusahaan';
  const currentPage = Math.max(1, Number.parseInt(searchParams.get('page') || '1', 10) || 1);

  const [qInput, setQInput] = React.useState(searchParams.get('q') || '');
  const [bidangInput, setBidangInput] = React.useState(searchParams.get('bidang') || '');
  const [lokasiInput, setLokasiInput] = React.useState(searchParams.get('lokasi') || '');
  const [skillInput, setSkillInput] = React.useState(searchParams.get('skill') || '');
  const [filterSheetOpen, setFilterSheetOpen] = React.useState(false);

  const q = searchParams.get('q') || '';
  const bidang = searchParams.get('bidang') || '';
  const lokasi = searchParams.get('lokasi') || '';
  const skill = searchParams.get('skill') || '';

  const companiesQuery = useQuery({
    queryKey: ['public-companies', { q, bidang, lokasi, skill, page: currentPage }],
    queryFn: () =>
      fetchPublicCompanies({
        q,
        bidang,
        lokasi,
        skill,
        page: currentPage,
        per_page: 15,
      }),
    enabled: activeTab === 'perusahaan',
  });

  const openingsQuery = useQuery({
    queryKey: ['public-openings', { q, bidang, skill, page: currentPage }],
    queryFn: () =>
      fetchPublicJobOpenings({
        q,
        bidang,
        skill,
        page: currentPage,
        per_page: 15,
      }),
    enabled: activeTab === 'lowongan',
  });

  const applyFilters = (event?: React.FormEvent): void => {
    event?.preventDefault();
    const next = new URLSearchParams();
    if (activeTab === 'lowongan') next.set('tab', 'lowongan');
    if (qInput.trim()) next.set('q', qInput.trim());
    if (bidangInput.trim()) next.set('bidang', bidangInput.trim());
    if (activeTab === 'perusahaan' && lokasiInput.trim()) next.set('lokasi', lokasiInput.trim());
    if (skillInput.trim()) next.set('skill', skillInput.trim());
    setSearchParams(next);
    setFilterSheetOpen(false);
  };

  const resetFilters = (): void => {
    setQInput('');
    setBidangInput('');
    setLokasiInput('');
    setSkillInput('');
    const next = new URLSearchParams();
    if (activeTab === 'lowongan') next.set('tab', 'lowongan');
    setSearchParams(next);
    setFilterSheetOpen(false);
  };

  const changeTab = (tabValue: string): void => {
    const next = new URLSearchParams(searchParams);
    if (tabValue === 'lowongan') {
      next.set('tab', 'lowongan');
      next.delete('lokasi');
    } else {
      next.delete('tab');
    }
    next.delete('page');
    setSearchParams(next);
  };

  const handlePageChange = (page: number): void => {
    const next = new URLSearchParams(searchParams);
    next.set('page', String(page));
    setSearchParams(next);
  };

  const companyColumns: DataTableColumn<CompanyResource>[] = [
    {
      key: 'nama',
      header: 'Perusahaan',
      render: (row) => (
        <div>
          <Link
            to={`/perusahaan/${row.id}`}
            className="font-medium text-[var(--text-primary)] hover:text-[var(--accent-primary)] hover:underline"
          >
            {row.nama}
          </Link>
          {row.deskripsi ? (
            <p className="mt-0.5 line-clamp-1 text-xs leading-4 text-[var(--text-secondary)]">
              {row.deskripsi}
            </p>
          ) : null}
        </div>
      ),
    },
    {
      key: 'bidang',
      header: 'Bidang',
      render: (row) => row.bidang || '-',
    },
    {
      key: 'lokasi',
      header: 'Lokasi',
      render: (row) =>
        row.alamat ? (
          <span className="inline-flex items-center gap-1">
            <MapPin className="h-3.5 w-3.5 shrink-0 text-[var(--text-secondary)]" aria-hidden="true" />
            <span>{row.alamat}</span>
          </span>
        ) : (
          '-'
        ),
    },
    {
      key: 'lowongan',
      header: 'Lowongan Aktif',
      numeric: true,
      render: (row) => `${row.job_openings?.length ?? 0} posisi`,
    },
    {
      key: 'aksi',
      header: 'Aksi',
      hideInMobileCard: false,
      render: (row) => (
        <Button asChild variant="secondary" size="sm">
          <Link to={`/perusahaan/${row.id}`}>Lihat profil</Link>
        </Button>
      ),
    },
  ];

  const openingColumns: DataTableColumn<JobOpeningResource>[] = [
    {
      key: 'judul',
      header: 'Lowongan',
      render: (row) => (
        <div>
          <Link
            to={`/perusahaan/${row.company_id}`}
            className="font-medium text-[var(--text-primary)] hover:text-[var(--accent-primary)] hover:underline"
          >
            {row.judul}
          </Link>
          <p className="mt-0.5 text-xs leading-4 text-[var(--text-secondary)]">
            {row.company?.nama ?? 'Perusahaan terverifikasi'}
            {row.company?.bidang ? ` - ${row.company.bidang}` : ''}
          </p>
        </div>
      ),
    },
    {
      key: 'lokasi',
      header: 'Lokasi',
      render: (row) => row.company?.alamat || '-',
    },
    {
      key: 'skills',
      header: 'Skill Dicari',
      render: (row) => (row.skills_dicari.length > 0 ? row.skills_dicari.join(', ') : '-'),
    },
    {
      key: 'kuota',
      header: 'Kuota',
      numeric: true,
      render: (row) => row.kuota,
    },
    {
      key: 'aksi',
      header: 'Aksi',
      render: (row) => (
        <Button asChild variant="secondary" size="sm">
          <Link to={`/perusahaan/${row.company_id}`}>Lamar / Detail</Link>
        </Button>
      ),
    },
  ];

  return (
    <div className="flex flex-col gap-4">
      <PageHeader
        title="Cari Lowongan & Perusahaan PKL"
        description="Saring perusahaan terverifikasi dan posisi magang aktif berdasarkan bidang, lokasi, dan skill."
        action={
          <Button
            variant="secondary"
            className="md:hidden"
            onClick={() => setFilterSheetOpen(true)}
          >
            <Filter className="h-4 w-4" aria-hidden="true" />
            <span>Filter</span>
          </Button>
        }
      />

      {/* Filter Desktop */}
      <form
        onSubmit={applyFilters}
        className="hidden md:grid md:grid-cols-5 md:items-end md:gap-3 rounded-[var(--radius-md)] border border-[var(--border-default)] bg-[var(--bg-surface)] p-4"
      >
        <div className="flex flex-col gap-1.5">
          <label htmlFor="search-q" className="text-sm font-medium text-[var(--text-primary)]">
            Kata kunci
          </label>
          <Input
            id="search-q"
            value={qInput}
            onChange={(e) => setQInput(e.target.value)}
            placeholder="Nama PT atau posisi"
          />
        </div>

        <div className="flex flex-col gap-1.5">
          <label htmlFor="search-bidang" className="text-sm font-medium text-[var(--text-primary)]">
            Bidang
          </label>
          <Input
            id="search-bidang"
            value={bidangInput}
            onChange={(e) => setBidangInput(e.target.value)}
            placeholder="Contoh: Software"
          />
        </div>

        {activeTab === 'perusahaan' ? (
          <div className="flex flex-col gap-1.5">
            <label htmlFor="search-lokasi" className="text-sm font-medium text-[var(--text-primary)]">
              Lokasi
            </label>
            <Input
              id="search-lokasi"
              value={lokasiInput}
              onChange={(e) => setLokasiInput(e.target.value)}
              placeholder="Contoh: Bandung"
            />
          </div>
        ) : (
          <div className="flex flex-col gap-1.5">
            <span className="text-sm font-medium text-[var(--text-secondary)]">Lokasi</span>
            <p className="min-h-11 flex items-center text-xs text-[var(--text-secondary)]">
              Filter lokasi tersedia di tab Perusahaan
            </p>
          </div>
        )}

        <div className="flex flex-col gap-1.5">
          <label htmlFor="search-skill" className="text-sm font-medium text-[var(--text-primary)]">
            Skill
          </label>
          <Input
            id="search-skill"
            value={skillInput}
            onChange={(e) => setSkillInput(e.target.value)}
            placeholder="Contoh: React, PHP"
          />
        </div>

        <div className="flex items-center gap-2">
          <Button type="submit" variant="primary" className="flex-1">
            <Search className="h-4 w-4" aria-hidden="true" />
            <span>Terapkan</span>
          </Button>
          <Button type="button" variant="secondary" onClick={resetFilters}>
            Reset
          </Button>
        </div>
      </form>

      {/* Bar cari cepat mobile */}
      <form onSubmit={applyFilters} className="flex gap-2 md:hidden">
        <Input
          aria-label="Cari perusahaan atau lowongan"
          value={qInput}
          onChange={(e) => setQInput(e.target.value)}
          placeholder="Cari nama PT, bidang, atau skill..."
          className="flex-1"
        />
        <Button type="submit" variant="primary">
          Cari
        </Button>
      </form>

      {/* Sheet filter mobile */}
      <Sheet
        open={filterSheetOpen}
        onOpenChange={setFilterSheetOpen}
        title="Filter Pencarian"
        mode="bottom-filter"
        footer={
          <>
            <Button type="button" variant="secondary" onClick={resetFilters}>
              Reset
            </Button>
            <Button type="button" variant="primary" onClick={() => applyFilters()}>
              Terapkan filter
            </Button>
          </>
        }
      >
        <div className="flex flex-col gap-4">
          <div className="flex flex-col gap-1.5">
            <label htmlFor="mobile-q" className="text-sm font-medium text-[var(--text-primary)]">
              Kata kunci
            </label>
            <Input
              id="mobile-q"
              value={qInput}
              onChange={(e) => setQInput(e.target.value)}
              placeholder="Nama PT atau lowongan"
            />
          </div>

          <div className="flex flex-col gap-1.5">
            <label htmlFor="mobile-bidang" className="text-sm font-medium text-[var(--text-primary)]">
              Bidang
            </label>
            <Input
              id="mobile-bidang"
              value={bidangInput}
              onChange={(e) => setBidangInput(e.target.value)}
              placeholder="Contoh: Teknologi Informasi"
            />
          </div>

          {activeTab === 'perusahaan' ? (
            <div className="flex flex-col gap-1.5">
              <label htmlFor="mobile-lokasi" className="text-sm font-medium text-[var(--text-primary)]">
                Lokasi
              </label>
              <Input
                id="mobile-lokasi"
                value={lokasiInput}
                onChange={(e) => setLokasiInput(e.target.value)}
                placeholder="Contoh: Jakarta"
              />
            </div>
          ) : null}

          <div className="flex flex-col gap-1.5">
            <label htmlFor="mobile-skill" className="text-sm font-medium text-[var(--text-primary)]">
              Skill
            </label>
            <Input
              id="mobile-skill"
              value={skillInput}
              onChange={(e) => setSkillInput(e.target.value)}
              placeholder="Contoh: Laravel, Figma"
            />
          </div>
        </div>
      </Sheet>

      <Tabs value={activeTab} onValueChange={changeTab}>
        <TabsList>
          <TabsTrigger value="perusahaan">Perusahaan</TabsTrigger>
          <TabsTrigger value="lowongan">Lowongan Aktif</TabsTrigger>
        </TabsList>

        <TabsContent value="perusahaan">
          <DataTable
            ariaLabel="Daftar perusahaan terverifikasi"
            rows={companiesQuery.data?.data ?? []}
            columns={companyColumns}
            getRowId={(r) => r.id}
            mobileTitle={(r) => r.nama}
            isLoading={companiesQuery.isLoading}
            errorMessage={
              companiesQuery.isError
                ? companiesQuery.error instanceof Error
                  ? companiesQuery.error.message
                  : 'Gagal memuat daftar perusahaan.'
                : null
            }
            onRetry={() => void companiesQuery.refetch()}
            emptyTitle="Tidak ada perusahaan ditemukan"
            emptyDescription="Coba ubah atau reset kata kunci filter Anda."
            emptyAction={
              <Button variant="secondary" onClick={resetFilters}>
                Reset filter
              </Button>
            }
          />
          {companiesQuery.data?.meta ? (
            <Pagination
              className="mt-4"
              currentPage={companiesQuery.data.meta.current_page}
              lastPage={companiesQuery.data.meta.last_page}
              total={companiesQuery.data.meta.total}
              onPageChange={handlePageChange}
            />
          ) : null}
        </TabsContent>

        <TabsContent value="lowongan">
          <DataTable
            ariaLabel="Daftar lowongan aktif"
            rows={openingsQuery.data?.data ?? []}
            columns={openingColumns}
            getRowId={(r) => r.id}
            mobileTitle={(r) => r.judul}
            isLoading={openingsQuery.isLoading}
            errorMessage={
              openingsQuery.isError
                ? openingsQuery.error instanceof Error
                  ? openingsQuery.error.message
                  : 'Gagal memuat daftar lowongan.'
                : null
            }
            onRetry={() => void openingsQuery.refetch()}
            emptyTitle="Tidak ada lowongan ditemukan"
            emptyDescription="Coba ubah kata kunci atau bidang pencarian."
          />
          {openingsQuery.data?.meta ? (
            <Pagination
              className="mt-4"
              currentPage={openingsQuery.data.meta.current_page}
              lastPage={openingsQuery.data.meta.last_page}
              total={openingsQuery.data.meta.total}
              onPageChange={handlePageChange}
            />
          ) : null}
        </TabsContent>
      </Tabs>
    </div>
  );
}
