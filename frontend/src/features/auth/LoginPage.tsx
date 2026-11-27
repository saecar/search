import * as React from 'react';
import { Link, useLocation, useNavigate } from 'react-router-dom';
import { zodResolver } from '@hookform/resolvers/zod';
import { useForm } from 'react-hook-form';
import { z } from 'zod';
import { PageHeader } from '@/components/layout/PageHeader';
import { Button } from '@/components/ui/Button';
import { FormField } from '@/components/ui/FormField';
import { Input } from '@/components/ui/Input';
import { useAuth } from '@/features/auth/AuthContext';
import { consumeSessionExpiredNotice } from '@/lib/api/authStorage';
import { ApiError, extractFieldError } from '@/lib/api/error';
import { useRateLimitCooldown } from '@/lib/api/rateLimitStore';

const loginSchema = z.object({
  email: z.string().trim().min(1, 'Email wajib diisi.').email('Format email tidak valid.'),
  password: z.string().min(1, 'Kata sandi wajib diisi.'),
});

type LoginFormValues = z.infer<typeof loginSchema>;

export function LoginPage(): React.ReactElement {
  const { login, clearSessionExpiredFlag } = useAuth();
  const navigate = useNavigate();
  const location = useLocation();
  const [serverError, setServerError] = React.useState<string | null>(null);
  const [expiredNotice] = React.useState<string | null>(() => consumeSessionExpiredNotice());
  const cooldownSeconds = useRateLimitCooldown('auth.login');

  React.useEffect(() => {
    clearSessionExpiredFlag();
  }, [clearSessionExpiredFlag]);

  const {
    register,
    handleSubmit,
    setError,
    formState: { errors, isSubmitting },
  } = useForm<LoginFormValues>({
    resolver: zodResolver(loginSchema),
    defaultValues: { email: '', password: '' },
  });

  const onSubmit = async (values: LoginFormValues): Promise<void> => {
    setServerError(null);
    try {
      const auth = await login(values);
      const fromPath = (location.state as { from?: { pathname?: string } } | null)?.from?.pathname;
      if (fromPath && fromPath !== '/login' && fromPath !== '/sesi-berakhir') {
        navigate(fromPath, { replace: true });
        return;
      }
      if (auth.user.role === 'admin') {
        navigate('/admin/perusahaan', { replace: true });
      } else if (auth.user.role === 'perusahaan') {
        navigate('/perusahaan', { replace: true });
      } else {
        navigate('/pelamar', { replace: true });
      }
    } catch (err) {
      if (err instanceof ApiError) {
        const emailErr = extractFieldError(err, 'email');
        const passwordErr = extractFieldError(err, 'password');
        if (emailErr) {
          setError('email', { message: emailErr });
        }
        if (passwordErr) {
          setError('password', { message: passwordErr });
        }
        setServerError(err.message);
      } else {
        setServerError('Tidak dapat terhubung ke server. Periksa koneksi Anda lalu coba lagi.');
      }
    }
  };

  return (
    <div className="mx-auto max-w-md">
      <PageHeader
        title="Masuk"
        description="Gunakan akun Web PKL Anda untuk melamar atau mengelola portal."
      />

      {expiredNotice ? (
        <div
          role="status"
          className="mb-4 rounded-[var(--radius-md)] border border-[var(--status-warning-text)]/30 bg-[var(--status-warning-bg)] p-3 text-sm leading-5 text-[var(--status-warning-text)]"
        >
          {expiredNotice}
        </div>
      ) : null}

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

        <FormField id="login-email" label="Email" required error={errors.email?.message}>
          <Input
            type="email"
            autoComplete="email"
            placeholder="nama@contoh.sch.id"
            {...register('email')}
          />
        </FormField>

        <FormField id="login-password" label="Kata sandi" required error={errors.password?.message}>
          <Input
            type="password"
            autoComplete="current-password"
            {...register('password')}
          />
        </FormField>

        <Button
          type="submit"
          variant="primary"
          isLoading={isSubmitting}
          loadingText="Memeriksa akun..."
          disabled={cooldownSeconds > 0}
        >
          {cooldownSeconds > 0 ? `Tunggu ${cooldownSeconds} detik` : 'Masuk'}
        </Button>

        <p className="text-sm leading-5 text-[var(--text-secondary)]">
          Belum punya akun?{' '}
          <Link to="/register" className="font-medium text-[var(--accent-primary)] underline">
            Daftar di sini
          </Link>
        </p>
      </form>
    </div>
  );
}
