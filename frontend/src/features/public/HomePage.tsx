import * as React from 'react';
import { useQuery } from '@tanstack/react-query';
import { Link, useNavigate } from 'react-router-dom';
import { ArrowRight, MapPin, Search } from 'lucide-react';
import { PageHeader } from '@/components/layout/PageHeader';
import { Button } from '@/components/ui/Button';
import { EmptyState } from '@/components/ui/EmptyState';
import { Input } from '@/components/ui/Input';
import { CardListSkeleton } from '@/components/ui/Skeleton';
import { fetchPublicJobOpenings } from '@/features/public/api';

export function HomePage(): React.ReactElement {
  const navigate = useNavigate();
  const [keyword, setKeyword] = React.useState('');
  const [bidang, setBidang] = React.useState('');
  const [skill, setSkill] = React.useState('');

  const {
    data,
    isLoading,
    isError,
    error,
    refetch,
  } = useQuery({
    queryKey: ['public-home-openings'],
    queryFn: () => fetchPublicJobOpenings({ per_page: 10 }),
  });

  const handleSearch = (event: React.FormEvent): void => {
    event.preventDefault();
    const params = new URLSearchParams();
    if (keyword.trim()) params.set('q', keyword.trim());
    if (bidang.trim()) params.set('bidang', bidang.trim());
    if (skill.trim()) params.set('skill', skill.trim());
    const qs = params.toString();
    navigate(qs ? `/cari-pkl?${qs}` : '/cari-pkl');
  };

  const openings = data?.data ?? [];

  return (
    <div className="flex flex-col gap-6">
      <PageHeader
        title="Cari Tempat PKL"
        description="Telusuri perusahaan terverifikasi dan lowongan praktik kerja lapangan yang aktif."
        action={
          <Button asChild variant="secondary">
            <Link to="/cari-pkl">Semua lowongan</Link>
          </Button>
        }
      />

      {/* Kotak pencarian utama */}
      <section aria-labelledby="search-heading">
        <h2 id="search-heading" className="sr-only">
          Pencarian PKL
        </h2>
        <form
          onSubmit={handleSearch}
          className="rounded-[var(--radius-md)] border border-[var(--border-default)] bg-[var(--bg-surface)] p-4 md:p-5"
        >
          <div className="grid grid-cols-1 gap-3 md:grid-cols-4 md:items-end">
            <div className="md:col-span-2 flex flex-col gap-1.5">
              <label htmlFor="home-q" className="text-sm leading-5 font-medium text-[var(--text-primary)]">
                Kata kunci
              </label>
              <Input
                id="home-q"
                value={keyword}
                onChange={(e) => setKeyword(e.target.value)}
                placeholder="Posisi, bidang, atau nama perusahaan"
              />
            </div>

            <div className="flex flex-col gap-1.5">
              <label htmlFor="home-bidang" className="text-sm leading-5 font-medium text-[var(--text-primary)]">
                Bidang
              </label>
              <Input
                id="home-bidang"
                value={bidang}
                onChange={(e) => setBidang(e.target.value)}
                placeholder="Contoh: Teknologi Informasi"
              />
            </div>

            <div className="flex flex-col gap-1.5">
              <label htmlFor="home-skill" className="text-sm leading-5 font-medium text-[var(--text-primary)]">
                Keahlian (Skill)
              </label>
              <Input
                id="home-skill"
                value={skill}
                onChange={(e) => setSkill(e.target.value)}
                placeholder="Contoh: Laravel, Figma"
              />
            </div>
          </div>

          <div className="mt-4 flex flex-wrap items-center justify-end gap-2">
            <Button type="submit" variant="primary">
              <Search className="h-4 w-4" aria-hidden="true" />
              <span>Cari PKL</span>
            </Button>
          </div>
        </form>
      </section>

      {/* Daftar lowongan terbaru dari API */}
      <section aria-labelledby="latest-openings-heading" className="flex flex-col gap-3">
        <div className="flex items-center justify-between gap-2">
          <h2 id="latest-openings-heading">Lowongan Terbaru</h2>
          <Link
            to="/cari-pkl?tab=lowongan"
            className="inline-flex items-center gap-1 text-sm font-medium text-[var(--accent-primary)] hover:underline"
          >
            <span>Lihat daftar lengkap</span>
            <ArrowRight className="h-4 w-4" aria-hidden="true" />
          </Link>
        </div>

        {isLoading ? <CardListSkeleton rows={4} /> : null}

        {isError ? (
          <div
            role="alert"
            className="flex flex-col items-start justify-between gap-3 rounded-[var(--radius-md)] border border-[var(--status-danger-text)]/30 bg-[var(--status-danger-bg)] p-4 sm:flex-row sm:items-center"
          >
            <p className="text-sm leading-5 text-[var(--status-danger-text)]">
              {error instanceof Error ? error.message : 'Gagal memuat daftar lowongan terbaru.'}
            </p>
            <Button variant="secondary" size="sm" onClick={() => void refetch()}>
              Coba lagi
            </Button>
          </div>
        ) : null}

        {!isLoading && !isError && openings.length === 0 ? (
          <EmptyState
            title="Belum ada lowongan aktif"
            description="Saat ini belum ada lowongan PKL yang dipublikasikan."
          />
        ) : null}

        {!isLoading && !isError && openings.length > 0 ? (
          <ul className="divide-y divide-[var(--border-default)] rounded-[var(--radius-md)] border border-[var(--border-default)] bg-[var(--bg-surface)]">
            {openings.map((opening) => (
              <li key={opening.id} className="p-4">
                <div className="flex flex-col gap-2 md:flex-row md:items-center md:justify-between">
                  <div className="min-w-0 flex-1">
                    <Link
                      to={`/perusahaan/${opening.company_id}`}
                      className="text-base leading-6 font-semibold text-[var(--text-primary)] hover:text-[var(--accent-primary)] hover:underline"
                    >
                      {opening.judul}
                    </Link>
                    <div className="mt-0.5 flex flex-wrap items-center gap-x-3 gap-y-1 text-sm leading-5 text-[var(--text-secondary)]">
                      <span>{opening.company?.nama ?? 'Perusahaan terverifikasi'}</span>
                      {opening.company?.bidang ? <span>{opening.company.bidang}</span> : null}
                      {opening.company?.alamat ? (
                        <span className="inline-flex items-center gap-1">
                          <MapPin className="h-3.5 w-3.5 shrink-0" aria-hidden="true" />
                          <span>{opening.company.alamat}</span>
                        </span>
                      ) : null}
                    </div>
                    {opening.skills_dicari.length > 0 ? (
                      <div className="mt-2 flex flex-wrap gap-1.5">
                        {opening.skills_dicari.map((item) => (
                          <span
                            key={item}
                            className="rounded-[var(--radius-sm)] border border-[var(--border-default)] bg-[var(--bg-subtle)] px-2 py-0.5 text-xs leading-4 text-[var(--text-primary)]"
                          >
                            {item}
                          </span>
                        ))}
                      </div>
                    ) : null}
                  </div>

                  <div className="flex items-center justify-between gap-3 md:flex-col md:items-end">
                    <span className="text-sm leading-5 font-medium text-[var(--text-primary)] tabular-nums">
                      Kuota: {opening.kuota}
                    </span>
                    <Button asChild variant="secondary" size="sm">
                      <Link to={`/perusahaan/${opening.company_id}`}>Lihat detail</Link>
                    </Button>
                  </div>
                </div>
              </li>
            ))}
          </ul>
        ) : null}
      </section>
    </div>
  );
}
