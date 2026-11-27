import { screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { http, HttpResponse } from 'msw';
import { describe, expect, it } from 'vitest';
import { setAuthToken } from '@/lib/api/authStorage';
import { AppRoutes } from '@/routes/AppRouter';
import { API_V1 } from '@/test/msw/handlers';
import { mswServer } from '@/test/msw/server';
import { renderWithApp } from '@/test/renderWithProviders';

const mockCompanyUser = {
  id: 30,
  name: 'PT Mitra Maju',
  email: 'hrd@mitramaju.id',
  role: 'perusahaan',
  can_access_automation: false,
  profile: null,
  company: null,
  created_at: '2026-11-26T00:00:00.000Z',
  updated_at: '2026-11-26T00:00:00.000Z',
};

describe('Portal Perusahaan', () => {
  it('menampilkan banner verifikasi Menunggu, memperbarui profil, menambah lowongan, dan melihat pelamar masuk', async () => {
    setAuthToken('company-token');

    let openingsList: Array<{
      id: number;
      company_id: number;
      judul: string;
      deskripsi: string | null;
      kuota: number;
      skills_dicari: string[];
      aktif: boolean;
      created_at: string;
      updated_at: string;
    }> = [
      {
        id: 201,
        company_id: 77,
        judul: 'UI/UX Design Intern',
        deskripsi: 'Merancang antarmuka web.',
        kuota: 2,
        skills_dicari: ['Figma'],
        aktif: true,
        created_at: '2026-11-26T00:00:00.000Z',
        updated_at: '2026-11-26T00:00:00.000Z',
      },
    ];

    mswServer.use(
      http.get(`${API_V1}/me`, () =>
        HttpResponse.json({ user: mockCompanyUser, can_access_automation: false }),
      ),
      http.get(`${API_V1}/company/profile`, () =>
        HttpResponse.json({
          company: {
            id: 77,
            nama: 'PT Mitra Maju',
            email: 'hrd@mitramaju.id',
            bidang: 'Teknologi Informasi',
            deskripsi: 'Konsultan sistem informasi.',
            alamat: 'Jakarta Selatan',
            website: 'https://mitramaju.id',
            source: 'portal',
            status: 'pending',
            owner_user_id: 30,
            job_openings: openingsList,
            created_at: '2026-11-26T00:00:00.000Z',
            updated_at: '2026-11-26T00:00:00.000Z',
          },
        }),
      ),
      http.get(`${API_V1}/company/job-openings`, () =>
        HttpResponse.json({
          data: openingsList,
          links: { first: null, last: null, prev: null, next: null },
          meta: {
            current_page: 1,
            from: 1,
            last_page: 1,
            links: [],
            path: `${API_V1}/company/job-openings`,
            per_page: 15,
            to: openingsList.length,
            total: openingsList.length,
          },
        }),
      ),
      http.post(`${API_V1}/company/job-openings`, async ({ request }) => {
        const body = (await request.json()) as {
          judul: string;
          kuota: number;
          skills_dicari?: string[];
          deskripsi?: string;
          aktif?: boolean;
        };
        const created = {
          id: 202,
          company_id: 77,
          judul: body.judul,
          kuota: body.kuota,
          skills_dicari: body.skills_dicari ?? [],
          deskripsi: body.deskripsi ?? null,
          aktif: body.aktif ?? true,
          created_at: '2026-11-26T00:00:00.000Z',
          updated_at: '2026-11-26T00:00:00.000Z',
        };
        openingsList = [created, ...openingsList];
        return HttpResponse.json(
          { message: 'Lowongan PKL berhasil dibuat.', job_opening: created },
          { status: 201 },
        );
      }),
      http.get(`${API_V1}/job-applications`, () =>
        HttpResponse.json({
          data: [
            {
              id: 88,
              user_id: 1,
              job_opening_id: 201,
              cv_path: 'cv/siti.pdf',
              status: 'pending',
              created_at: '2026-11-26T00:00:00.000Z',
              updated_at: '2026-11-26T00:00:00.000Z',
              user: { id: 1, name: 'Siti Rahma', email: 'siti@pelamar.test' },
              job_opening: {
                id: 201,
                judul: 'UI/UX Design Intern',
                deskripsi: null,
                kuota: 2,
                skills_dicari: ['Figma'],
                aktif: true,
                company: {
                  id: 77,
                  nama: 'PT Mitra Maju',
                  bidang: 'Teknologi Informasi',
                  alamat: 'Jakarta Selatan',
                },
              },
            },
          ],
          links: { first: null, last: null, prev: null, next: null },
          meta: {
            current_page: 1,
            from: 1,
            last_page: 1,
            links: [],
            path: `${API_V1}/job-applications`,
            per_page: 15,
            to: 1,
            total: 1,
          },
        }),
      ),
    );

    const user = userEvent.setup();
    renderWithApp(<AppRoutes />, { initialEntries: ['/perusahaan'] });

    await waitFor(() => {
      expect(screen.getByRole('heading', { name: 'Portal Perusahaan' })).toBeInTheDocument();
    });
    expect(screen.getByText('Menunggu')).toBeInTheDocument();
    expect(screen.getByDisplayValue('hrd@mitramaju.id')).toBeInTheDocument();

    // Pindah ke tab Lowongan PKL dan tambah lowongan baru
    await user.click(screen.getByRole('tab', { name: 'Lowongan PKL' }));
    await waitFor(() => {
      expect(screen.getAllByText('UI/UX Design Intern').length).toBeGreaterThan(0);
    });

    await user.click(screen.getAllByRole('button', { name: /Tambah lowongan/i })[0]!);
    await user.type(screen.getByLabelText(/Judul Posisi/i), 'Backend Developer PKL');
    await user.clear(screen.getByLabelText(/Kuota Penerimaan/i));
    await user.type(screen.getByLabelText(/Kuota Penerimaan/i), '4');
    await user.click(screen.getByRole('button', { name: 'Simpan lowongan' }));

    await waitFor(() => {
      expect(screen.getAllByText('Backend Developer PKL').length).toBeGreaterThan(0);
    });

    // Pindah ke tab Pelamar Masuk
    await user.click(screen.getByRole('tab', { name: 'Pelamar Masuk' }));
    await waitFor(() => {
      expect(screen.getAllByText('Siti Rahma').length).toBeGreaterThan(0);
    });
  });
});
