import { screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { http, HttpResponse } from 'msw';
import { describe, expect, it } from 'vitest';
import { setAuthToken } from '@/lib/api/authStorage';
import { AppRoutes } from '@/routes/AppRouter';
import { API_V1 } from '@/test/msw/handlers';
import { mswServer } from '@/test/msw/server';
import { renderWithApp } from '@/test/renderWithProviders';

const mockAdminUser = {
  id: 99,
  name: 'Admin Web PKL',
  email: 'admin@webpkl.test',
  role: 'admin',
  can_access_automation: false,
  profile: null,
  company: null,
  created_at: '2026-11-26T00:00:00.000Z',
  updated_at: '2026-11-26T00:00:00.000Z',
};

describe('Admin Verifikasi Perusahaan', () => {
  it('menyetujui perusahaan menunggu verifikasi dan memperbarui daftar', async () => {
    setAuthToken('admin-token');

    let currentStatus = 'pending';
    mswServer.use(
      http.get(`${API_V1}/me`, () =>
        HttpResponse.json({ user: mockAdminUser, can_access_automation: false }),
      ),
      http.get(`${API_V1}/admin/companies`, () =>
        HttpResponse.json({
          data: [
            {
              id: 55,
              nama: 'PT Karya Excel',
              email: 'rekrutmen@karyaexcel.co.id',
              bidang: 'Manufaktur',
              deskripsi: null,
              alamat: 'Surabaya',
              website: null,
              source: 'excel',
              status: currentStatus,
              owner_user_id: null,
              created_at: '2026-11-26T00:00:00.000Z',
              updated_at: '2026-11-26T00:00:00.000Z',
            },
          ],
          links: { first: null, last: null, prev: null, next: null },
          meta: {
            current_page: 1,
            from: 1,
            last_page: 1,
            links: [],
            path: `${API_V1}/admin/companies`,
            per_page: 15,
            to: 1,
            total: 1,
          },
        }),
      ),
      http.post(`${API_V1}/admin/companies/55/verify`, async ({ request }) => {
        const body = (await request.json()) as { status: 'verified' | 'rejected' };
        currentStatus = body.status;
        return HttpResponse.json({
          message: `Status perusahaan berhasil diperbarui menjadi ${currentStatus}.`,
          company: {
            id: 55,
            nama: 'PT Karya Excel',
            email: 'rekrutmen@karyaexcel.co.id',
            bidang: 'Manufaktur',
            deskripsi: null,
            alamat: 'Surabaya',
            website: null,
            source: 'excel',
            status: currentStatus,
            owner_user_id: null,
            created_at: '2026-11-26T00:00:00.000Z',
            updated_at: '2026-11-26T00:00:00.000Z',
          },
        });
      }),
    );

    const user = userEvent.setup();
    renderWithApp(<AppRoutes />, { initialEntries: ['/admin/perusahaan'] });

    await waitFor(() => {
      expect(screen.getAllByText('PT Karya Excel').length).toBeGreaterThan(0);
    });
    expect(screen.getAllByText('rekrutmen@karyaexcel.co.id').length).toBeGreaterThan(0);

    await user.click(screen.getAllByRole('button', { name: /Setujui/i })[0]!);

    await waitFor(() => {
      expect(screen.getAllByText('Terverifikasi').length).toBeGreaterThan(0);
    });
  });
});
