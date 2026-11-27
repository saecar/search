import * as React from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { zodResolver } from '@hookform/resolvers/zod';
import { Controller, useForm } from 'react-hook-form';
import { Pencil, Plus, Trash2 } from 'lucide-react';
import { z } from 'zod';
import { PageHeader } from '@/components/layout/PageHeader';
import { Badge, StatusBadge } from '@/components/ui/Badge';
import { Button } from '@/components/ui/Button';
import { Checkbox } from '@/components/ui/Checkbox';
import { DataTable, type DataTableColumn } from '@/components/ui/DataTable';
import { Dialog } from '@/components/ui/Dialog';
import { FormField } from '@/components/ui/FormField';
import { Input } from '@/components/ui/Input';
import { Pagination } from '@/components/ui/Pagination';
import { CardListSkeleton } from '@/components/ui/Skeleton';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/Tabs';
import { Textarea } from '@/components/ui/Textarea';
import { useToast } from '@/components/ui/Toast';
import {
  createCompanyJobOpening,
  deleteCompanyJobOpening,
  fetchCompanyJobOpenings,
  fetchCompanyProfile,
  fetchIncomingApplicants,
  updateCompanyJobOpening,
  updateCompanyProfile,
} from '@/features/perusahaan/api';
import { ApiError, extractFieldError } from '@/lib/api/error';
import type { JobApplicationResource, JobOpeningResource } from '@/lib/api/types';
import { getApplicationStatusMeta, getCompanyStatusMeta } from '@/lib/status';
import { formatDateId } from '@/lib/url';

const companyProfileSchema = z.object({
  nama: z.string().trim().min(1, 'Nama perusahaan wajib diisi.').max(255),
  email: z.string().trim().min(1, 'Email wajib diisi.').email('Format email tidak valid.').max(255),
  bidang: z.string().max(255),
  alamat: z.string(),
  website: z
    .string()
    .trim()
    .refine((v) => v === '' || /^https?:\/\//i.test(v), 'URL situs web harus diawali http:// atau https://'),
  deskripsi: z.string(),
});

type CompanyProfileFormValues = z.infer<typeof companyProfileSchema>;

const openingFormSchema = z.object({
  judul: z.string().trim().min(1, 'Judul lowongan wajib diisi.').max(255),
  kuota: z
    .number({ message: 'Kuota wajib berupa angka.' })
    .int('Kuota harus bilangan bulat.')
    .min(1, 'Kuota minimal 1 posisi.'),
  skillsText: z.string(),
  deskripsi: z.string(),
  aktif: z.boolean(),
});

type OpeningFormValues = z.infer<typeof openingFormSchema>;

export function CompanyPortalPage(): React.ReactElement {
  const { notify } = useToast();
  const queryClient = useQueryClient();

  const [activeTab, setActiveTab] = React.useState('profil');
  const [openingsPage, setOpeningsPage] = React.useState(1);
  const [applicantsPage, setApplicantsPage] = React.useState(1);
  const [openingDialogOpen, setOpeningDialogOpen] = React.useState(false);
  const [editingOpening, setEditingOpening] = React.useState<JobOpeningResource | null>(null);
  const [deleteTarget, setDeleteTarget] = React.useState<JobOpeningResource | null>(null);

  const profileQuery = useQuery({
    queryKey: ['company-portal-profile'],
    queryFn: fetchCompanyProfile,
  });

  const openingsQuery = useQuery({
    queryKey: ['company-portal-openings', openingsPage],
    queryFn: () => fetchCompanyJobOpenings(openingsPage),
    enabled: activeTab === 'lowongan',
  });

  const applicantsQuery = useQuery({
    queryKey: ['company-portal-applicants', applicantsPage],
    queryFn: () => fetchIncomingApplicants(applicantsPage),
    enabled: activeTab === 'pelamar',
  });

  const profileForm = useForm<CompanyProfileFormValues>({
    resolver: zodResolver(companyProfileSchema),
    defaultValues: {
      nama: '',
      email: '',
      bidang: '',
      alamat: '',
      website: '',
      deskripsi: '',
    },
  });

  React.useEffect(() => {
    if (profileQuery.data) {
      profileForm.reset({
        nama: profileQuery.data.nama,
        email: profileQuery.data.email ?? '',
        bidang: profileQuery.data.bidang ?? '',
        alamat: profileQuery.data.alamat ?? '',
        website: profileQuery.data.website ?? '',
        deskripsi: profileQuery.data.deskripsi ?? '',
      });
    }
  }, [profileQuery.data, profileForm]);

  const updateProfileMutation = useMutation({
    mutationFn: (values: CompanyProfileFormValues) =>
      updateCompanyProfile({
        nama: values.nama,
        email: values.email,
        bidang: values.bidang.trim() || null,
        alamat: values.alamat.trim() || null,
        website: values.website.trim() || null,
        deskripsi: values.deskripsi.trim() || null,
      }),
    onSuccess: (res) => {
      queryClient.setQueryData(['company-portal-profile'], res.company);
      notify({
        title: 'Profil perusahaan disimpan',
        description: res.message,
        tone: 'success',
      });
    },
    onError: (err) => {
      if (err instanceof ApiError) {
        for (const field of ['nama', 'email', 'bidang', 'alamat', 'website', 'deskripsi'] as const) {
          const msg = extractFieldError(err, field);
          if (msg) profileForm.setError(field, { message: msg });
        }
        notify({ title: 'Gagal memperbarui profil', description: err.message, tone: 'danger' });
      }
    },
  });

  const openingForm = useForm<OpeningFormValues>({
    resolver: zodResolver(openingFormSchema),
    defaultValues: {
      judul: '',
      kuota: 1,
      skillsText: '',
      deskripsi: '',
      aktif: true,
    },
  });

  const openCreateOpening = (): void => {
    setEditingOpening(null);
    openingForm.reset({
      judul: '',
      kuota: 1,
      skillsText: '',
      deskripsi: '',
      aktif: true,
    });
    setOpeningDialogOpen(true);
  };

  const openEditOpening = (row: JobOpeningResource): void => {
    setEditingOpening(row);
    openingForm.reset({
      judul: row.judul,
      kuota: row.kuota,
      skillsText: (row.skills_dicari ?? []).join(', '),
      deskripsi: row.deskripsi ?? '',
      aktif: row.aktif,
    });
    setOpeningDialogOpen(true);
  };

  const saveOpeningMutation = useMutation({
    mutationFn: async (values: OpeningFormValues) => {
      const skills = values.skillsText
        .split(',')
        .map((s) => s.trim())
        .filter((s, i, arr) => s.length > 0 && arr.indexOf(s) === i);
      const payload = {
        judul: values.judul,
        kuota: values.kuota,
        skills_dicari: skills,
        deskripsi: values.deskripsi.trim() || null,
        aktif: values.aktif,
      };
      if (editingOpening) {
        return updateCompanyJobOpening(editingOpening.id, payload);
      }
      return createCompanyJobOpening(payload);
    },
    onSuccess: (res) => {
      setOpeningDialogOpen(false);
      notify({ title: 'Lowongan tersimpan', description: res.message, tone: 'success' });
      void queryClient.invalidateQueries({ queryKey: ['company-portal-openings'] });
    },
    onError: (err) => {
      if (err instanceof ApiError) {
        const judulErr = extractFieldError(err, 'judul');
        const kuotaErr = extractFieldError(err, 'kuota');
        if (judulErr) openingForm.setError('judul', { message: judulErr });
        if (kuotaErr) openingForm.setError('kuota', { message: kuotaErr });
        notify({ title: 'Gagal menyimpan lowongan', description: err.message, tone: 'danger' });
      }
    },
  });

  const deleteOpeningMutation = useMutation({
    mutationFn: (id: number) => deleteCompanyJobOpening(id),
    onSuccess: (res) => {
      setDeleteTarget(null);
      notify({ title: 'Lowongan dihapus', description: res.message, tone: 'success' });
      void queryClient.invalidateQueries({ queryKey: ['company-portal-openings'] });
    },
    onError: (err) => {
      notify({
        title: 'Gagal menghapus lowongan',
        description: err instanceof Error ? err.message : 'Terjadi kesalahan.',
        tone: 'danger',
      });
    },
  });

  const openingColumns: DataTableColumn<JobOpeningResource>[] = [
    {
      key: 'judul',
      header: 'Posisi Lowongan',
      render: (row) => (
        <div>
          <span className="font-medium text-[var(--text-primary)]">{row.judul}</span>
          {row.skills_dicari.length > 0 ? (
            <p className="mt-0.5 text-xs text-[var(--text-secondary)]">
              {row.skills_dicari.join(', ')}
            </p>
          ) : null}
        </div>
      ),
    },
    {
      key: 'kuota',
      header: 'Kuota',
      numeric: true,
      render: (row) => row.kuota,
    },
    {
      key: 'status',
      header: 'Status',
      render: (row) => (
        <Badge tone={row.aktif ? 'success' : 'neutral'}>
          {row.aktif ? 'Aktif' : 'Nonaktif'}
        </Badge>
      ),
    },
    {
      key: 'aksi',
      header: 'Aksi',
      render: (row) => (
        <div className="flex flex-wrap gap-2">
          <Button variant="secondary" size="sm" onClick={() => openEditOpening(row)}>
            <Pencil className="h-3.5 w-3.5" aria-hidden="true" />
            <span>Ubah</span>
          </Button>
          <Button variant="danger" size="sm" onClick={() => setDeleteTarget(row)}>
            <Trash2 className="h-3.5 w-3.5" aria-hidden="true" />
            <span>Hapus</span>
          </Button>
        </div>
      ),
    },
  ];

  const applicantColumns: DataTableColumn<JobApplicationResource>[] = [
    {
      key: 'pelamar',
      header: 'Pelamar',
      render: (row) => (
        <div>
          <span className="font-medium text-[var(--text-primary)]">
            {row.user?.name ?? `Pelamar #${row.user_id}`}
          </span>
          {row.user?.email ? (
            <p className="text-xs text-[var(--text-secondary)]">{row.user.email}</p>
          ) : null}
        </div>
      ),
    },
    {
      key: 'lowongan',
      header: 'Lowongan',
      render: (row) => row.job_opening?.judul ?? `Lowongan #${row.job_opening_id}`,
    },
    {
      key: 'cv',
      header: 'Berkas CV',
      render: (row) => (
        <span className="text-xs text-[var(--text-secondary)] break-all">{row.cv_path}</span>
      ),
    },
    {
      key: 'tanggal',
      header: 'Dikirim',
      numeric: true,
      render: (row) => formatDateId(row.created_at),
    },
    {
      key: 'status',
      header: 'Status',
      render: (row) => <StatusBadge meta={getApplicationStatusMeta(row.status)} />,
    },
  ];

  if (profileQuery.isLoading) {
    return <CardListSkeleton rows={3} />;
  }

  const company = profileQuery.data;
  const companyStatus = company?.status ?? 'pending';

  return (
    <div className="flex flex-col gap-6">
      <PageHeader
        title="Portal Perusahaan"
        description="Kelola profil perusahaan, buka lowongan PKL, dan pantau pelamar masuk."
        action={
          activeTab === 'lowongan' ? (
            <Button variant="primary" onClick={openCreateOpening}>
              <Plus className="h-4 w-4" aria-hidden="true" />
              <span>Tambah lowongan</span>
            </Button>
          ) : undefined
        }
      />

      {/* Banner status verifikasi perusahaan */}
      <section
        aria-label="Status verifikasi perusahaan"
        className="flex flex-col gap-2 rounded-[var(--radius-md)] border border-[var(--border-default)] bg-[var(--bg-surface)] p-4 sm:flex-row sm:items-center sm:justify-between"
      >
        <div>
          <h2 className="text-base font-semibold">Status Verifikasi Perusahaan</h2>
          <p className="mt-0.5 text-sm text-[var(--text-secondary)]">
            {companyStatus === 'verified'
              ? 'Profil dan lowongan aktif Anda tampil pada pencarian publik Web PKL.'
              : companyStatus === 'rejected'
                ? 'Pengajuan verifikasi ditolak. Perbarui profil perusahaan Anda dan hubungi admin bila diperlukan.'
                : 'Akun perusahaan Anda sedang menunggu persetujuan admin sebelum tampil di pencarian publik.'}
          </p>
        </div>
        <StatusBadge meta={getCompanyStatusMeta(companyStatus)} />
      </section>

      <Tabs value={activeTab} onValueChange={setActiveTab}>
        <TabsList>
          <TabsTrigger value="profil">Profil Perusahaan</TabsTrigger>
          <TabsTrigger value="lowongan">Lowongan PKL</TabsTrigger>
          <TabsTrigger value="pelamar">Pelamar Masuk</TabsTrigger>
        </TabsList>

        <TabsContent value="profil">
          <form
            onSubmit={profileForm.handleSubmit((vals) => updateProfileMutation.mutate(vals))}
            className="flex flex-col gap-4 rounded-[var(--radius-md)] border border-[var(--border-default)] bg-[var(--bg-surface)] p-6 max-w-2xl"
          >
            <FormField
              id="company-nama"
              label="Nama Perusahaan"
              required
              error={profileForm.formState.errors.nama?.message}
            >
              <Input {...profileForm.register('nama')} />
            </FormField>

            <FormField
              id="company-email"
              label="Email Kontak Perusahaan"
              required
              error={profileForm.formState.errors.email?.message}
            >
              <Input type="email" {...profileForm.register('email')} />
            </FormField>

            <FormField
              id="company-bidang"
              label="Bidang Usaha"
              error={profileForm.formState.errors.bidang?.message}
            >
              <Input placeholder="Contoh: Rekayasa Perangkat Lunak" {...profileForm.register('bidang')} />
            </FormField>

            <FormField
              id="company-alamat"
              label="Alamat / Kota"
              error={profileForm.formState.errors.alamat?.message}
            >
              <Input placeholder="Contoh: Jl. Asia Afrika No. 10, Bandung" {...profileForm.register('alamat')} />
            </FormField>

            <FormField
              id="company-website"
              label="Situs Web"
              error={profileForm.formState.errors.website?.message}
            >
              <Input placeholder="https://contoh-perusahaan.id" {...profileForm.register('website')} />
            </FormField>

            <FormField
              id="company-deskripsi"
              label="Deskripsi Perusahaan"
              error={profileForm.formState.errors.deskripsi?.message}
            >
              <Textarea rows={4} {...profileForm.register('deskripsi')} />
            </FormField>

            <div className="flex justify-end pt-2 border-t border-[var(--border-default)]">
              <Button
                type="submit"
                variant="primary"
                isLoading={updateProfileMutation.isPending}
                loadingText="Menyimpan..."
              >
                Simpan profil perusahaan
              </Button>
            </div>
          </form>
        </TabsContent>

        <TabsContent value="lowongan">
          <div className="mb-3 flex justify-end md:hidden">
            <Button variant="primary" onClick={openCreateOpening}>
              <Plus className="h-4 w-4" aria-hidden="true" />
              <span>Tambah lowongan</span>
            </Button>
          </div>

          <DataTable
            ariaLabel="Daftar lowongan perusahaan"
            rows={openingsQuery.data?.data ?? []}
            columns={openingColumns}
            getRowId={(r) => r.id}
            mobileTitle={(r) => r.judul}
            isLoading={openingsQuery.isLoading}
            errorMessage={
              openingsQuery.isError
                ? openingsQuery.error instanceof Error
                  ? openingsQuery.error.message
                  : 'Gagal memuat lowongan.'
                : null
            }
            onRetry={() => void openingsQuery.refetch()}
            emptyTitle="Belum ada lowongan PKL"
            emptyDescription="Tambahkan lowongan pertama Anda agar pelamar dapat mendaftar."
            emptyAction={
              <Button variant="primary" onClick={openCreateOpening}>
                Tambah lowongan
              </Button>
            }
          />
          {openingsQuery.data?.meta ? (
            <Pagination
              className="mt-4"
              currentPage={openingsQuery.data.meta.current_page}
              lastPage={openingsQuery.data.meta.last_page}
              total={openingsQuery.data.meta.total}
              onPageChange={setOpeningsPage}
            />
          ) : null}
        </TabsContent>

        <TabsContent value="pelamar">
          <DataTable
            ariaLabel="Daftar pelamar masuk"
            rows={applicantsQuery.data?.data ?? []}
            columns={applicantColumns}
            getRowId={(r) => r.id}
            mobileTitle={(r) => r.user?.name ?? `Pelamar #${r.user_id}`}
            isLoading={applicantsQuery.isLoading}
            errorMessage={
              applicantsQuery.isError
                ? applicantsQuery.error instanceof Error
                  ? applicantsQuery.error.message
                  : 'Gagal memuat daftar pelamar masuk.'
                : null
            }
            onRetry={() => void applicantsQuery.refetch()}
            emptyTitle="Belum ada pelamar masuk"
            emptyDescription="Lamaran yang dikirim pelamar ke lowongan perusahaan Anda akan muncul di sini."
          />
          {applicantsQuery.data?.meta ? (
            <Pagination
              className="mt-4"
              currentPage={applicantsQuery.data.meta.current_page}
              lastPage={applicantsQuery.data.meta.last_page}
              total={applicantsQuery.data.meta.total}
              onPageChange={setApplicantsPage}
            />
          ) : null}
        </TabsContent>
      </Tabs>

      {/* Dialog tambah / edit lowongan */}
      <Dialog
        open={openingDialogOpen}
        onOpenChange={setOpeningDialogOpen}
        title={editingOpening ? 'Ubah Lowongan PKL' : 'Tambah Lowongan PKL'}
        footer={
          <>
            <Button variant="secondary" onClick={() => setOpeningDialogOpen(false)}>
              Batal
            </Button>
            <Button
              variant="primary"
              isLoading={saveOpeningMutation.isPending}
              loadingText="Menyimpan..."
              onClick={openingForm.handleSubmit((vals) => saveOpeningMutation.mutate(vals))}
            >
              Simpan lowongan
            </Button>
          </>
        }
      >
        <form className="flex flex-col gap-4">
          <FormField
            id="opening-judul"
            label="Judul Posisi"
            required
            error={openingForm.formState.errors.judul?.message}
          >
            <Input placeholder="Contoh: Backend Engineer Intern" {...openingForm.register('judul')} />
          </FormField>

          <FormField
            id="opening-kuota"
            label="Kuota Penerimaan"
            required
            error={openingForm.formState.errors.kuota?.message}
          >
            <Input type="number" min={1} {...openingForm.register('kuota', { valueAsNumber: true })} />
          </FormField>

          <FormField
            id="opening-skills"
            label="Skill Dicari"
            hint="Pisahkan dengan koma."
            error={openingForm.formState.errors.skillsText?.message}
          >
            <Input placeholder="Laravel, PostgreSQL, Git" {...openingForm.register('skillsText')} />
          </FormField>

          <FormField
            id="opening-deskripsi"
            label="Deskripsi Tugas"
            error={openingForm.formState.errors.deskripsi?.message}
          >
            <Textarea rows={3} {...openingForm.register('deskripsi')} />
          </FormField>

          <Controller
            control={openingForm.control}
            name="aktif"
            render={({ field }) => (
              <Checkbox
                id="opening-aktif"
                checked={field.value}
                onCheckedChange={field.onChange}
                label="Aktifkan lowongan agar dapat dilamar"
              />
            )}
          />
        </form>
      </Dialog>

      {/* Dialog konfirmasi hapus lowongan */}
      <Dialog
        open={Boolean(deleteTarget)}
        onOpenChange={(open) => {
          if (!open) setDeleteTarget(null);
        }}
        title="Hapus Lowongan PKL"
        description={deleteTarget ? `Lowongan "${deleteTarget.judul}" akan dihapus permanen.` : undefined}
        footer={
          <>
            <Button variant="secondary" onClick={() => setDeleteTarget(null)}>
              Batal
            </Button>
            <Button
              variant="danger"
              isLoading={deleteOpeningMutation.isPending}
              loadingText="Menghapus..."
              onClick={() => {
                if (deleteTarget) deleteOpeningMutation.mutate(deleteTarget.id);
              }}
            >
              Ya, hapus
            </Button>
          </>
        }
      >
        <p className="text-sm text-[var(--text-secondary)]">
          Pastikan Anda tidak lagi menerima pelamar untuk posisi ini sebelum menghapus.
        </p>
      </Dialog>
    </div>
  );
}
