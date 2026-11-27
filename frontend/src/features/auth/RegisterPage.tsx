import * as React from 'react';
import { Link, useNavigate } from 'react-router-dom';
import { zodResolver } from '@hookform/resolvers/zod';
import { Controller, useForm } from 'react-hook-form';
import { z } from 'zod';
import { PageHeader } from '@/components/layout/PageHeader';
import { Button } from '@/components/ui/Button';
import { FormField } from '@/components/ui/FormField';
import { Input } from '@/components/ui/Input';
import { Select } from '@/components/ui/Select';
import { useAuth } from '@/features/auth/AuthContext';
import { ApiError, extractFieldError } from '@/lib/api/error';
import { useRateLimitCooldown } from '@/lib/api/rateLimitStore';

const registerSchema = z
  .object({
    name: z.string().trim().min(1, 'Nama lengkap wajib diisi.').max(255, 'Maksimal 255 karakter.'),
    email: z.string().trim().min(1, 'Email wajib diisi.').email('Format email tidak valid.'),
    role: z.enum(['pelamar', 'perusahaan'], {
      message: 'Pilih peran akun.',
    }),
    password: z.string().min(8, 'Kata sandi minimal 8 karakter.'),
    password_confirmation: z.string().min(8, 'Konfirmasi kata sandi minimal 8 karakter.'),
  })
  .refine((data) => data.password === data.password_confirmation, {
    path: ['password_confirmation'],
    message: 'Konfirmasi kata sandi tidak cocok.',
  });

type RegisterFormValues = z.infer<typeof registerSchema>;

export function RegisterPage(): React.ReactElement {
  const { register: registerAccount } = useAuth();
  const navigate = useNavigate();
  const [serverError, setServerError] = React.useState<string | null>(null);
  const cooldownSeconds = useRateLimitCooldown('auth.register');

  const {
    register,
    control,
    handleSubmit,
    setError,
    formState: { errors, isSubmitting },
  } = useForm<RegisterFormValues>({
    resolver: zodResolver(registerSchema),
    defaultValues: {
      name: '',
      email: '',
      role: 'pelamar',
      password: '',
      password_confirmation: '',
    },
  });

  const onSubmit = async (values: RegisterFormValues): Promise<void> => {
    setServerError(null);
    try {
      const res = await registerAccount(values);
      if (res.user.role === 'perusahaan') {
        navigate('/perusahaan', { replace: true });
      } else {
        navigate('/pelamar', { replace: true });
      }
    } catch (err) {
      if (err instanceof ApiError) {
        for (const field of ['name', 'email', 'role', 'password', 'password_confirmation'] as const) {
          const msg = extractFieldError(err, field);
          if (msg) {
            setError(field, { message: msg });
          }
        }
        setServerError(err.message);
      } else {
        setServerError('Gagal mendaftarkan akun. Periksa koneksi Anda lalu coba lagi.');
      }
    }
  };

  return (
    <div className="mx-auto max-w-md">
      <PageHeader
        title="Daftar Akun"
        description="Buat akun baru sebagai pelamar PKL atau perwakilan perusahaan."
      />

      <form
        onSubmit={handleSubmit(onSubmit)}
        noValidate
        className="flex flex-col gap-4 rounded-[var(--radius-md)] border border-[var(--border-default)] bg-[var(--bg-surface)] p-6"
      >
        {serverError ? (
          <div
            role="alert"
            className="rounded-[var(--radius-md)] border border-[var(--status-danger-text)]/30 bg-[var(--status-danger-bg)] p-3 text-sm leading-5 text-[var(--status-danger-text)]"
          >
            {serverError}
          </div>
        ) : null}

        <FormField id="register-name" label="Nama lengkap / Nama perusahaan" required error={errors.name?.message}>
          <Input type="text" autoComplete="name" {...register('name')} />
        </FormField>

        <FormField id="register-email" label="Email" required error={errors.email?.message}>
          <Input type="email" autoComplete="email" {...register('email')} />
        </FormField>

        <FormField id="register-role" label="Peran akun" required error={errors.role?.message}>
          <Controller
            control={control}
            name="role"
            render={({ field }) => (
              <Select
                value={field.value}
                onValueChange={field.onChange}
                options={[
                  { value: 'pelamar', label: 'Pelamar (Siswa / Mahasiswa PKL)' },
                  { value: 'perusahaan', label: 'Perusahaan (Penyedia Tempat PKL)' },
                ]}
              />
            )}
          />
        </FormField>

        <FormField
          id="register-password"
          label="Kata sandi"
          required
          hint="Minimal 8 karakter."
          error={errors.password?.message}
        >
          <Input type="password" autoComplete="new-password" {...register('password')} />
        </FormField>

        <FormField
          id="register-password-confirmation"
          label="Konfirmasi kata sandi"
          required
          error={errors.password_confirmation?.message}
        >
          <Input type="password" autoComplete="new-password" {...register('password_confirmation')} />
        </FormField>

        <Button
          type="submit"
          variant="primary"
          isLoading={isSubmitting}
          loadingText="Mendaftarkan akun..."
          disabled={cooldownSeconds > 0}
        >
          {cooldownSeconds > 0 ? `Tunggu ${cooldownSeconds} detik` : 'Buat akun'}
        </Button>

        <p className="text-sm leading-5 text-[var(--text-secondary)]">
          Sudah punya akun?{' '}
          <Link to="/login" className="font-medium text-[var(--accent-primary)] underline">
            Masuk
          </Link>
        </p>
      </form>
    </div>
  );
}
