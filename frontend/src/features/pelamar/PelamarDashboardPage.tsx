import * as React from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { zodResolver } from '@hookform/resolvers/zod';
import { useForm } from 'react-hook-form';
import { FileUp, Trash2 } from 'lucide-react';
import { z } from 'zod';
import { PageHeader } from '@/components/layout/PageHeader';
import { StatusBadge } from '@/components/ui/Badge';
import { Button } from '@/components/ui/Button';
import { Checkbox } from '@/components/ui/Checkbox';
import { Dialog } from '@/components/ui/Dialog';
import { FormField } from '@/components/ui/FormField';
import { Input } from '@/components/ui/Input';
import { CardListSkeleton } from '@/components/ui/Skeleton';
import { Textarea } from '@/components/ui/Textarea';
import { useToast } from '@/components/ui/Toast';
import {
  deleteCv,
  fetchCvStatus,
  fetchProfile,
  scanCv,
  updateProfile,
} from '@/features/pelamar/api';
import { ApiError, extractFieldError } from '@/lib/api/error';
import { useRateLimitCooldown } from '@/lib/api/rateLimitStore';
import { getCvScanStatusMeta } from '@/lib/status';

const MAX_CV_BYTES = 5 * 1024 * 1024;

const profileFormSchema = z.object({
  jurusan: z.string().max(255, 'Maksimal 255 karakter.'),
  skillsText: z.string(),
  ringkasan: z.string().max(2000, 'Maksimal 2000 karakter.'),
});

type ProfileFormValues = z.infer<typeof profileFormSchema>;

export function PelamarDashboardPage(): React.ReactElement {
  const { notify } = useToast();
  const queryClient = useQueryClient();

  const [selectedFile, setSelectedFile] = React.useState<File | null>(null);
  const [consentChecked, setConsentChecked] = React.useState(false);
  const [cvActionError, setCvActionError] = React.useState<string | null>(null);
  const [deleteDialogOpen, setDeleteDialogOpen] = React.useState(false);
  const [deleteError, setDeleteError] = React.useState<string | null>(null);

  const scanCooldown = useRateLimitCooldown('cv.scan');

  const profileQuery = useQuery({
    queryKey: ['pelamar-profile'],
    queryFn: fetchProfile,
  });

  const cvStatusQuery = useQuery({
    queryKey: ['cv-status'],
    queryFn: fetchCvStatus,
    refetchIntervalInBackground: false,
    refetchInterval: (query) => {
      const status = query.state.data?.status;
      return status === 'pending' || status === 'processing' ? 2000 : false;
    },
  });

  const cvStatus = cvStatusQuery.data?.status ?? 'idle';
  const isScanning = cvStatus === 'pending' || cvStatus === 'processing';

  const prevStatusRef = React.useRef<string | null>(null);
  React.useEffect(() => {
    if (
      (prevStatusRef.current === 'pending' || prevStatusRef.current === 'processing') &&
      (cvStatus === 'completed' || cvStatus === 'failed')
    ) {
      void queryClient.invalidateQueries({ queryKey: ['pelamar-profile'] });
      if (cvStatus === 'completed') {
        notify({
          title: 'Pemindaian CV selesai',
          description: 'Silakan periksa dan sesuaikan jurusan, skill, serta ringkasan profil Anda.',
          tone: 'success',
        });
      }
    }
    prevStatusRef.current = cvStatus;
  }, [cvStatus, queryClient, notify]);

  const {
    register,
    handleSubmit,
    reset,
    setError,
    formState: { errors, isSubmitting },
  } = useForm<ProfileFormValues>({
    resolver: zodResolver(profileFormSchema),
    defaultValues: {
      jurusan: '',
      skillsText: '',
      ringkasan: '',
    },
  });

  React.useEffect(() => {
    if (profileQuery.data) {
      reset({
        jurusan: profileQuery.data.jurusan ?? '',
        skillsText: (profileQuery.data.skills ?? []).join(', '),
        ringkasan: profileQuery.data.ringkasan ?? '',
      });
    }
  }, [profileQuery.data, reset]);

  const saveProfileMutation = useMutation({
    mutationFn: async (values: ProfileFormValues) => {
      const parsedSkills = values.skillsText
        .split(',')
        .map((s) => s.trim())
        .filter((s, index, arr) => s.length > 0 && arr.indexOf(s) === index);

      return updateProfile({
        jurusan: values.jurusan.trim() || null,
        skills: parsedSkills,
        ringkasan: values.ringkasan.trim() || null,
      });
    },
    onSuccess: (updated) => {
      queryClient.setQueryData(['pelamar-profile'], updated);
      notify({
        title: 'Profil disimpan',
        description: 'Perubahan jurusan, skill, dan ringkasan berhasil disimpan.',
        tone: 'success',
      });
    },
    onError: (err) => {
      if (err instanceof ApiError) {
        const jurusanErr = extractFieldError(err, 'jurusan');
        const skillsErr = extractFieldError(err, 'skills');
        const ringkasanErr = extractFieldError(err, 'ringkasan');
        if (jurusanErr) setError('jurusan', { message: jurusanErr });
        if (skillsErr) setError('skillsText', { message: skillsErr });
        if (ringkasanErr) setError('ringkasan', { message: ringkasanErr });
        notify({
          title: 'Gagal menyimpan profil',
          description: err.message,
          tone: 'danger',
        });
      }
    },
  });

  const scanMutation = useMutation({
    mutationFn: async () => {
      if (!selectedFile) {
        throw new Error('Pilih file CV PDF terlebih dahulu.');
      }
      if (!consentChecked) {
        throw new Error('Centang persetujuan pemrosesan AI sebelum memindai CV.');
      }
      return scanCv(selectedFile, true);
    },
    onSuccess: () => {
      setCvActionError(null);
      setSelectedFile(null);
      notify({
        title: 'CV dikirim ke antrean',
        description: 'Sistem sedang memindai isi CV Anda.',
        tone: 'info',
      });
      void queryClient.invalidateQueries({ queryKey: ['cv-status'] });
    },
    onError: (err) => {
      if (err instanceof ApiError) {
        setCvActionError(err.message);
      } else if (err instanceof Error) {
        setCvActionError(err.message);
      }
    },
  });

  const deleteMutation = useMutation({
    mutationFn: deleteCv,
    onSuccess: (res) => {
      setDeleteError(null);
      setDeleteDialogOpen(false);
      notify({
        title: 'CV dihapus',
        description: res.message,
        tone: 'success',
      });
      void queryClient.invalidateQueries({ queryKey: ['cv-status'] });
      void queryClient.invalidateQueries({ queryKey: ['pelamar-profile'] });
    },
    onError: (err) => {
      if (err instanceof ApiError) {
        setDeleteError(err.message);
      } else {
        setDeleteError('Gagal menghapus berkas CV.');
      }
    },
  });

  const handleCvFileChange = (event: React.ChangeEvent<HTMLInputElement>): void => {
    setCvActionError(null);
    const file = event.target.files?.[0] ?? null;
    if (!file) {
      setSelectedFile(null);
      return;
    }
    if (file.type !== 'application/pdf' && !file.name.toLowerCase().endsWith('.pdf')) {
      setCvActionError('Berkas CV wajib berformat PDF.');
      setSelectedFile(null);
      return;
    }
    if (file.size > MAX_CV_BYTES) {
      setCvActionError('Ukuran file CV maksimal 5 MB.');
      setSelectedFile(null);
      return;
    }
    setSelectedFile(file);
  };

  if (profileQuery.isLoading || cvStatusQuery.isLoading) {
    return <CardListSkeleton rows={3} />;
  }

  const profile = profileQuery.data;
  const completedSteps = [
    Boolean(profile?.jurusan),
    Boolean(profile?.skills && profile.skills.length > 0),
    Boolean(profile?.ringkasan),
    Boolean(cvStatusQuery.data?.cv_path),
  ].filter(Boolean).length;

  return (
    <div className="flex flex-col gap-6">
      <PageHeader
        title="Dashboard Pelamar"
        description="Unggah CV PDF untuk mengisi profil secara cepat, lalu koreksi hasil ekstraksi sebelum melamar."
      />

      {/* Kelengkapan profil */}
      <section className="rounded-[var(--radius-md)] border border-[var(--border-default)] bg-[var(--bg-surface)] p-5">
        <div className="flex flex-wrap items-center justify-between gap-2">
          <div>
            <h2>Kelengkapan Profil</h2>
            <p className="mt-0.5 text-sm text-[var(--text-secondary)]">
              Lengkapi jurusan, skill, ringkasan, dan berkas CV sebelum mengirim lamaran.
            </p>
          </div>
          <span className="text-sm font-semibold text-[var(--text-primary)] tabular-nums">
            {completedSteps} / 4 bagian terisi
          </span>
        </div>
      </section>

      <div className="grid grid-cols-1 gap-6 lg:grid-cols-2">
        {/* Kartu CV 4 Keadaan */}
        <section
          aria-labelledby="cv-card-title"
          className="flex flex-col gap-4 rounded-[var(--radius-md)] border border-[var(--border-default)] bg-[var(--bg-surface)] p-5"
        >
          <div className="flex items-start justify-between gap-3">
            <div>
              <h2 id="cv-card-title">Berkas & Pemindaian CV</h2>
              <p className="mt-0.5 text-sm text-[var(--text-secondary)]">
                Format PDF, maksimal 5 MB.
              </p>
            </div>
            <StatusBadge meta={getCvScanStatusMeta(cvStatus)} />
          </div>

          {isScanning ? (
            <div
              role="status"
              className="rounded-[var(--radius-md)] border border-[var(--accent-primary)]/30 bg-[var(--accent-tint)] p-4 text-sm text-[var(--status-info-text)]"
            >
              <p className="font-medium">CV sedang dipindai oleh sistem...</p>
              <p className="mt-1">
                Halaman memeriksa status otomatis setiap 2 detik sampai hasil ekstraksi siap.
              </p>
            </div>
          ) : null}

          {cvStatus === 'completed' && cvStatusQuery.data && 'jurusan' in cvStatusQuery.data ? (
            <div className="rounded-[var(--radius-md)] border border-[var(--status-success-text)]/30 bg-[var(--status-success-bg)] p-4 text-sm">
              <p className="font-medium text-[var(--status-success-text)]">Hasil ekstraksi CV tersedia</p>
              <p className="mt-1 text-[var(--text-primary)]">
                Jurusan terdeteksi: {cvStatusQuery.data.jurusan || '-'}
              </p>
              <p className="mt-0.5 text-[var(--text-primary)]">
                Skill terdeteksi:{' '}
                {cvStatusQuery.data.skills.length > 0 ? cvStatusQuery.data.skills.join(', ') : '-'}
              </p>
            </div>
          ) : null}

          {cvStatus === 'failed' ? (
            <div
              role="alert"
              className="rounded-[var(--radius-md)] border border-[var(--status-danger-text)]/30 bg-[var(--status-danger-bg)] p-4 text-sm text-[var(--status-danger-text)]"
            >
              Pemindaian CV sebelumnya gagal diproses. Anda dapat mengunggah ulang CV atau mengisi profil secara manual.
            </div>
          ) : null}

          {cvActionError ? (
            <div
              role="alert"
              className="rounded-[var(--radius-md)] border border-[var(--status-danger-text)]/30 bg-[var(--status-danger-bg)] p-3 text-sm text-[var(--status-danger-text)]"
            >
              {cvActionError}
            </div>
          ) : null}

          <div className="flex flex-col gap-1.5">
            <label htmlFor="cv-upload-input" className="text-sm font-medium text-[var(--text-primary)]">
              Pilih berkas CV (PDF)
            </label>
            <input
              id="cv-upload-input"
              type="file"
              accept=".pdf,application/pdf"
              disabled={isScanning}
              onChange={handleCvFileChange}
              className="block w-full min-h-11 rounded-[var(--radius-md)] border border-[var(--border-default)] bg-[var(--bg-surface)] px-3 py-2 text-sm file:mr-3 file:rounded-[var(--radius-sm)] file:border file:border-[var(--border-default)] file:bg-[var(--bg-subtle)] file:px-3 file:py-1 file:text-sm file:font-medium"
            />
            {selectedFile ? (
              <p className="text-xs text-[var(--text-secondary)]">
                Siap diunggah: {selectedFile.name} ({Math.ceil(selectedFile.size / 1024)} KB)
              </p>
            ) : null}
          </div>

          <Checkbox
            id="cv-consent-checkbox"
            checked={consentChecked}
            onCheckedChange={setConsentChecked}
            disabled={isScanning}
            label="Saya setuju CV saya diproses oleh layanan AI untuk mengekstrak skill"
          />

          <div className="flex flex-wrap items-center justify-between gap-2 pt-2 border-t border-[var(--border-default)]">
            {cvStatusQuery.data?.cv_path ? (
              <Button
                variant="danger"
                size="sm"
                onClick={() => {
                  setDeleteError(null);
                  setDeleteDialogOpen(true);
                }}
              >
                <Trash2 className="h-4 w-4" aria-hidden="true" />
                <span>Hapus CV</span>
              </Button>
            ) : (
              <span className="text-xs text-[var(--text-secondary)]">Belum ada CV tersimpan</span>
            )}

            <Button
              variant="primary"
              disabled={!selectedFile || !consentChecked || isScanning || scanCooldown > 0}
              isLoading={scanMutation.isPending}
              loadingText="Mengunggah CV..."
              onClick={() => scanMutation.mutate()}
            >
              <FileUp className="h-4 w-4" aria-hidden="true" />
              <span>{scanCooldown > 0 ? `Tunggu ${scanCooldown} detik` : 'Unggah & Pindai CV'}</span>
            </Button>
          </div>
        </section>

        {/* Form Profil Pelamar */}
        <section
          aria-labelledby="profile-form-title"
          className="rounded-[var(--radius-md)] border border-[var(--border-default)] bg-[var(--bg-surface)] p-5"
        >
          <h2 id="profile-form-title">Data Profil Pelamar</h2>
          <p className="mt-0.5 text-sm text-[var(--text-secondary)]">
            Perbaiki hasil ekstraksi atau lengkapi profil secara manual.
          </p>

          <form
            onSubmit={handleSubmit((values) => saveProfileMutation.mutate(values))}
            className="mt-4 flex flex-col gap-4"
          >
            <FormField id="profile-jurusan" label="Jurusan / Program Studi" error={errors.jurusan?.message}>
              <Input placeholder="Contoh: Rekayasa Perangkat Lunak" {...register('jurusan')} />
            </FormField>

            <FormField
              id="profile-skills"
              label="Keahlian (Skills)"
              hint="Pisahkan setiap skill dengan tanda koma."
              error={errors.skillsText?.message}
            >
              <Input placeholder="Contoh: Laravel, PostgreSQL, React" {...register('skillsText')} />
            </FormField>

            <FormField id="profile-ringkasan" label="Ringkasan Diri" error={errors.ringkasan?.message}>
              <Textarea
                rows={4}
                placeholder="Ceritakan minat bidang PKL dan pengalaman proyek yang pernah dikerjakan."
                {...register('ringkasan')}
              />
            </FormField>

            <div className="flex justify-end pt-2 border-t border-[var(--border-default)]">
              <Button
                type="submit"
                variant="primary"
                isLoading={isSubmitting || saveProfileMutation.isPending}
                loadingText="Menyimpan..."
              >
                Simpan profil
              </Button>
            </div>
          </form>
        </section>
      </div>

      {/* Dialog konfirmasi hapus CV */}
      <Dialog
        open={deleteDialogOpen}
        onOpenChange={setDeleteDialogOpen}
        title="Hapus CV dan riwayat scan"
        description="Berkas PDF CV serta hasil ekstraksi profil dari scan akan dihapus dari server."
        footer={
          <>
            <Button variant="secondary" onClick={() => setDeleteDialogOpen(false)}>
              Batal
            </Button>
            <Button
              variant="danger"
              isLoading={deleteMutation.isPending}
              loadingText="Menghapus..."
              onClick={() => deleteMutation.mutate()}
            >
              Ya, hapus CV
            </Button>
          </>
        }
      >
        {deleteError ? (
          <div
            role="alert"
            className="rounded-[var(--radius-md)] border border-[var(--status-danger-text)]/30 bg-[var(--status-danger-bg)] p-3 text-sm leading-5 text-[var(--status-danger-text)]"
          >
            {deleteError}
          </div>
        ) : (
          <p className="text-sm leading-5 text-[var(--text-secondary)]">
            Jika CV masih terikat ke antrean outreach aktif, penghapusan akan ditolak demi mencegah pengiriman tanpa lampiran.
          </p>
        )}
      </Dialog>
    </div>
  );
}
