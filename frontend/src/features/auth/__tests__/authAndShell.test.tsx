import { screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { http, HttpResponse } from 'msw';
import { describe, expect, it } from 'vitest';
import { setAuthToken } from '@/lib/api/authStorage';
import { AppRoutes } from '@/routes/AppRouter';
import { API_V1 } from '@/test/msw/handlers';
import { mswServer } from '@/test/msw/server';
import { renderWithApp } from '@/test/renderWithProviders';

describe('Autentikasi, AppShell, guard rute, dan penanganan error global', () => {
  it('menyimpan access_token Sanctum di sessionStorage saat login dan menampilkan menu sesuai peran', async () => {
    const user = userEvent.setup();
    renderWithApp(<AppRoutes />, { initialEntries: ['/login'] });

    await user.type(screen.getByLabelText(/Email/i), 'siti@pelamar.test');
    await user.type(screen.getByLabelText(/Kata sandi/i), 'secret123');
    await user.click(screen.getByRole('button', { name: 'Masuk' }));

    await waitFor(() => {
      expect(screen.getByRole('heading', { name: 'Dashboard Pelamar' })).toBeInTheDocument();
    });

    expect(window.sessionStorage.getItem('web_pkl_sanctum_token')).toBe('sanctum-token-123');
    expect(screen.queryByRole('link', { name: /Ringkasan/i })).not.toBeInTheDocument();
  });

  it('menampilkan menu Automation hanya jika GET /me mengembalikan can_access_automation = true', async () => {
    setAuthToken('operator-token');
    renderWithApp(<AppRoutes />, { initialEntries: ['/automation'] });

    await waitFor(() => {
      expect(screen.getByRole('heading', { name: 'Ringkasan Automation' })).toBeInTheDocument();
    });
    expect(screen.getByRole('link', { name: /Draft & Antrean/i })).toBeInTheDocument();
  });

  it('mengarahkan non-operator yang membuka /automation ke halaman Akses ditolak (403)', async () => {
    setAuthToken('pelamar-token');
    renderWithApp(<AppRoutes />, { initialEntries: ['/automation'] });

    await waitFor(() => {
      expect(screen.getByRole('heading', { name: 'Akses ditolak' })).toBeInTheDocument();
    });
  });

  it('menampilkan pesan error validasi 422 per kolom dari Laravel', async () => {
    mswServer.use(
      http.post(`${API_V1}/auth/login`, () =>
        HttpResponse.json(
          {
            message: 'Kredensial tidak valid.',
            errors: {
              email: ['Email atau kata sandi salah.'],
            },
          },
          { status: 422 },
        ),
      ),
    );

    const user = userEvent.setup();
    renderWithApp(<AppRoutes />, { initialEntries: ['/login'] });

    await user.type(screen.getByLabelText(/Email/i), 'salah@contoh.test');
    await user.type(screen.getByLabelText(/Kata sandi/i), 'password123');
    await user.click(screen.getByRole('button', { name: 'Masuk' }));

    await waitFor(() => {
      expect(screen.getByText('Email atau kata sandi salah.')).toBeInTheDocument();
    });
  });

  it('menangani 429 dengan toast Retry-After dan menonaktifkan tombol submit selama cooldown', async () => {
    mswServer.use(
      http.post(`${API_V1}/auth/login`, () =>
        HttpResponse.json(
          { message: 'Terlalu banyak percobaan login.' },
          { status: 429, headers: { 'Retry-After': '15' } },
        ),
      ),
    );

    const user = userEvent.setup();
    renderWithApp(<AppRoutes />, { initialEntries: ['/login'] });

    await user.type(screen.getByLabelText(/Email/i), 'siti@pelamar.test');
    await user.type(screen.getByLabelText(/Kata sandi/i), 'secret123');
    await user.click(screen.getByRole('button', { name: 'Masuk' }));

    await waitFor(() => {
      expect(screen.getByText(/Batas permintaan tercapai/i)).toBeInTheDocument();
    });

    const cooldownButton = screen.getByRole('button', { name: /Tunggu \d+ detik/i });
    expect(cooldownButton).toBeDisabled();
  });

  it('menghapus token dan mengarahkan ke sesi berakhir pada respons 401', async () => {
    setAuthToken('expired-token');
    mswServer.use(
      http.get(`${API_V1}/me`, () =>
        HttpResponse.json({ message: 'Unauthenticated.' }, { status: 401 }),
      ),
    );

    renderWithApp(<AppRoutes />, { initialEntries: ['/pelamar'] });

    await waitFor(() => {
      expect(screen.getByRole('heading', { name: 'Sesi berakhir' })).toBeInTheDocument();
    });

    expect(window.sessionStorage.getItem('web_pkl_sanctum_token')).toBeNull();
    expect(screen.getByText('Sesi berakhir, silakan masuk lagi')).toBeInTheDocument();
  });
});
