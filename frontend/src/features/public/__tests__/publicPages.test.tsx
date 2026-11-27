import { screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { http, HttpResponse } from 'msw';
import { describe, expect, it } from 'vitest';
import { setAuthToken } from '@/lib/api/authStorage';
import { AppRoutes } from '@/routes/AppRouter';
import { API_V1 } from '@/test/msw/handlers';
import { mswServer } from '@/test/msw/server';
import { renderWithApp } from '@/test/renderWithProviders';

const samplePublicCompanies = {
  data: [
    {
      id: 10,
      nama: 'PT Nusantara Cloud',
      bidang: 'Cloud Computing',
      deskripsi: 'Penyedia layanan infrastruktur cloud di Bandung.',
      alamat: 'Bandung, Jawa Barat',
      website: 'https://nusantaracloud.example.id',
      source: 'portal',
      status: 'verified',
      owner_user_id: 99,
      created_at: '2026-11-20T00:00:00.000Z',
      updated_at: '2026-11-20T00:00:00.000Z',
      job_openings: [
        {
          id: 100,
          company_id: 10,
          judul: 'Magang Backend Laravel',
          deskripsi: 'Membangun REST API skala produksi.',
          kuota: 3,
          skills_dicari: ['Laravel', 'PostgreSQL'],
          aktif: true,
          created_at: '2026-11-20T00:00:00.000Z',
          updated_at: '2026-11-20T00:00:00.000Z',
        },
      ],
    },
  ],
  links: { first: null, last: null, prev: null, next: null },
  meta: {
    current_page: 1,
    from: 1,
    last_page: 1,
    links: [],
    path: `${API_V1}/companies`,
    per_page: 15,
    to: 1,
    total: 1,
  },
};

const samplePublicOpenings = {
  data: [
    {
      id: 100,
      company_id: 10,
      judul: 'Magang Backend Laravel',
      deskripsi: 'Membangun REST API skala produksi.',
      kuota: 3,
      skills_dicari: ['Laravel', 'PostgreSQL'],
      aktif: true,
      company: {
        id: 10,
        nama: 'PT Nusantara Cloud',
        bidang: 'Cloud Computing',
        deskripsi: 'Penyedia layanan infrastruktur cloud di Bandung.',
        alamat: 'Bandung, Jawa Barat',
        website: 'https://nusantaracloud.example.id',
        source: 'portal',
        status: 'verified',
        owner_user_id: 99,
        created_at: '2026-11-20T00:00:00.000Z',
        updated_at: '2026-11-20T00:00:00.000Z',
      },
      created_at: '2026-11-20T00:00:00.000Z',
      updated_at: '2026-11-20T00:00:00.000Z',
    },
  ],
  links: { first: null, last: null, prev: null, next: null },
  meta: {
    current_page: 1,
    from: 1,
    last_page: 1,
    links: [],
    path: `${API_V1}/job-openings`,
    per_page: 10,
    to: 1,
    total: 1,
  },
};

describe('Area publik: Beranda, Cari PKL, dan Detail Perusahaan', () => {
  it('merender Beranda tanpa statistik palsu dan tanpa email perusahaan di halaman publik', async () => {
    mswServer.use(http.get(`${API_V1}/job-openings`, () => HttpResponse.json(samplePublicOpenings)));

    renderWithApp(<AppRoutes />, { initialEntries: ['/'] });

    await waitFor(() => {
      expect(screen.getByText('Magang Backend Laravel')).toBeInTheDocument();
    });

    expect(screen.getByText('PT Nusantara Cloud')).toBeInTheDocument();
    expect(document.body.textContent).not.toContain('@');
  });

  it('menyaring perusahaan di Cari PKL dan menampilkan daftar kartu mobile pada DataTable', async () => {
    let lastUrl = '';
    mswServer.use(
      http.get(`${API_V1}/companies`, ({ request }) => {
        lastUrl = request.url;
        return HttpResponse.json(samplePublicCompanies);
      }),
      http.get(`${API_V1}/job-openings`, () => HttpResponse.json(samplePublicOpenings)),
    );

    const user = userEvent.setup();
    renderWithApp(<AppRoutes />, { initialEntries: ['/cari-pkl'] });

    await waitFor(() => {
      expect(screen.getAllByText('PT Nusantara Cloud').length).toBeGreaterThan(0);
    });

    expect(screen.getByTestId('datatable-mobile-cards')).toHaveClass('md:hidden');

    await user.type(screen.getByLabelText('Bidang'), 'Cloud');
    await user.click(screen.getByRole('button', { name: 'Terapkan' }));

    await waitFor(() => {
      expect(lastUrl).toContain('bidang=Cloud');
    });
  });

  it('menangani error 409 saat melamar ganda di halaman Detail Perusahaan', async () => {
    setAuthToken('pelamar-token');
    mswServer.use(
      http.get(`${API_V1}/companies/10`, () =>
        HttpResponse.json({
          company: {
            ...samplePublicCompanies.data[0],
            email: 'rahasia@perusahaan.internal',
          },
        }),
      ),
      http.get(`${API_V1}/cv/status`, () =>
        HttpResponse.json({
          status: 'completed',
          result: null,
          cv_path: 'cv/siti.pdf',
          jurusan: 'RPL',
          skills: ['Laravel'],
          ringkasan: 'Siap PKL',
          ai_provider: 'gemini',
          ai_model: 'gemini-3.5-flash-lite',
        }),
      ),
      http.post(`${API_V1}/job-openings/100/apply`, () =>
        HttpResponse.json(
          { message: 'Anda sudah melamar ke lowongan ini sebelumnya.' },
          { status: 409 },
        ),
      ),
    );

    const user = userEvent.setup();
    renderWithApp(<AppRoutes />, { initialEntries: ['/perusahaan/10'] });

    await waitFor(() => {
      expect(screen.getByRole('heading', { name: 'PT Nusantara Cloud' })).toBeInTheDocument();
    });

    // Pastikan email PT tidak pernah dirender pada halaman detail publik
    expect(document.body.textContent).not.toContain('rahasia@perusahaan.internal');

    await user.click(screen.getByRole('button', { name: 'Lamar posisi ini' }));
    await user.click(screen.getByRole('button', { name: 'Kirim lamaran' }));

    await waitFor(() => {
      expect(screen.getByText('Anda sudah melamar ke lowongan ini sebelumnya.')).toBeInTheDocument();
    });
  });
});
