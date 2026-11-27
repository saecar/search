import { screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { http, HttpResponse } from 'msw';
import { describe, expect, it } from 'vitest';
import { setAuthToken } from '@/lib/api/authStorage';
import { AppRoutes } from '@/routes/AppRouter';
import { API_V1 } from '@/test/msw/handlers';
import { mswServer } from '@/test/msw/server';
import { renderWithApp } from '@/test/renderWithProviders';

describe('Area pelamar: Dashboard CV polling, persetujuan, hapus 409, dan Lamaran Saya', () => {
  it('mewajibkan consent sebelum scan CV dan melakukan polling status hingga selesai', async () => {
    setAuthToken('pelamar-token');

    let statusCallCount = 0;
    mswServer.use(
      http.get(`${API_V1}/profile`, () =>
        HttpResponse.json({
          data: {
            id: 1,
            user_id: 1,
            jurusan: statusCallCount >= 2 ? 'Teknik Informatika' : null,
            skills: statusCallCount >= 2 ? ['Laravel', 'PostgreSQL'] : [],
            ringkasan: statusCallCount >= 2 ? 'Pengembang backend Laravel.' : null,
            cv_path: statusCallCount >= 1 ? 'cv/demo.pdf' : null,
            cv_scan_status: statusCallCount >= 2 ? 'completed' : 'idle',
            cv_scan_result: null,
            ai_provider: 'gemini',
            ai_model: 'gemini-3.5-flash-lite',
            created_at: '2026-11-26T00:00:00.000Z',
            updated_at: '2026-11-26T00:00:00.000Z',
          },
        }),
      ),
      http.get(`${API_V1}/cv/status`, () => {
        statusCallCount += 1;
        if (statusCallCount === 1) {
          return HttpResponse.json({ status: 'idle', result: null, cv_path: null });
        }
        if (statusCallCount === 2) {
          return HttpResponse.json({
            status: 'processing',
            result: null,
            cv_path: 'cv/demo.pdf',
            jurusan: null,
            skills: [],
            ringkasan: null,
            ai_provider: null,
            ai_model: null,
          });
        }
        return HttpResponse.json({
          status: 'completed',
          result: { jurusan: 'Teknik Informatika' },
          cv_path: 'cv/demo.pdf',
          jurusan: 'Teknik Informatika',
          skills: ['Laravel', 'PostgreSQL'],
          ringkasan: 'Pengembang backend Laravel.',
          ai_provider: 'gemini',
          ai_model: 'gemini-3.5-flash-lite',
        });
      }),
      http.post(`${API_V1}/cv/scan`, () => {
        return HttpResponse.json(
          {
            message: 'CV berhasil diunggah dan sedang diproses oleh AI.',
            status: 'pending',
            cv_path: 'cv/demo.pdf',
            profile_id: 1,
          },
          { status: 202 },
        );
      }),
    );

    const user = userEvent.setup();
    renderWithApp(<AppRoutes />, { initialEntries: ['/pelamar'] });

    await waitFor(() => {
      expect(screen.getByRole('heading', { name: 'Dashboard Pelamar' })).toBeInTheDocument();
    });

    const scanBtn = screen.getByRole('button', { name: /Unggah & Pindai CV/i });
    expect(scanBtn).toBeDisabled();

    const pdfFile = new File(['%PDF-1.4 sample'], 'cv-siti.pdf', { type: 'application/pdf' });
    await user.upload(screen.getByLabelText(/Pilih berkas CV/i), pdfFile);

    // Tetap nonaktif bila consent belum dicentang
    expect(scanBtn).toBeDisabled();

    await user.click(screen.getByRole('checkbox'));
    expect(scanBtn).toBeEnabled();

    await user.click(scanBtn);

    await waitFor(
      () => {
        expect(screen.getByText('Hasil ekstraksi CV tersedia')).toBeInTheDocument();
      },
      { timeout: 6000 },
    );

    expect(screen.getByDisplayValue('Teknik Informatika')).toBeInTheDocument();
  });

  it('menampilkan pesan server 409 apa adanya saat hapus CV gagal karena masih ada antrean outreach', async () => {
    setAuthToken('pelamar-token');

    mswServer.use(
      http.get(`${API_V1}/profile`, () =>
        HttpResponse.json({
          data: {
            id: 1,
            user_id: 1,
            jurusan: 'RPL',
            skills: ['Laravel'],
            ringkasan: 'Siap PKL',
            cv_path: 'cv/demo.pdf',
            cv_scan_status: 'completed',
            cv_scan_result: null,
            ai_provider: 'gemini',
            ai_model: 'gemini-3.5-flash-lite',
            created_at: '2026-11-26T00:00:00.000Z',
            updated_at: '2026-11-26T00:00:00.000Z',
          },
        }),
      ),
      http.get(`${API_V1}/cv/status`, () =>
        HttpResponse.json({
          status: 'completed',
          result: null,
          cv_path: 'cv/demo.pdf',
          jurusan: 'RPL',
          skills: ['Laravel'],
          ringkasan: 'Siap PKL',
          ai_provider: 'gemini',
          ai_model: 'gemini-3.5-flash-lite',
        }),
      ),
      http.delete(`${API_V1}/cv`, () =>
        HttpResponse.json(
          {
            message:
              'CV tidak dapat dihapus karena masih terdapat pesan outreach berstatus queued atau sending yang menggunakan CV ini.',
          },
          { status: 409 },
        ),
      ),
    );

    const user = userEvent.setup();
    renderWithApp(<AppRoutes />, { initialEntries: ['/pelamar'] });

    await waitFor(() => {
      expect(screen.getByRole('button', { name: /Hapus CV/i })).toBeInTheDocument();
    });

    await user.click(screen.getByRole('button', { name: /Hapus CV/i }));
    await user.click(screen.getByRole('button', { name: /Ya, hapus CV/i }));

    await waitFor(() => {
      expect(
        screen.getByText(
          'CV tidak dapat dihapus karena masih terdapat pesan outreach berstatus queued atau sending yang menggunakan CV ini.',
        ),
      ).toBeInTheDocument();
    });
  });

  it('menampilkan riwayat lamaran pada halaman Lamaran Saya', async () => {
    setAuthToken('pelamar-token');
    mswServer.use(
      http.get(`${API_V1}/job-applications`, () =>
        HttpResponse.json({
          data: [
            {
              id: 51,
              user_id: 1,
              job_opening_id: 100,
              cv_path: 'cv/demo.pdf',
              status: 'pending',
              created_at: '2026-11-26T00:00:00.000Z',
              updated_at: '2026-11-26T00:00:00.000Z',
              user: { id: 1, name: 'Siti Rahma', email: 'siti@pelamar.test' },
              job_opening: {
                id: 100,
                judul: 'Magang Backend Laravel',
                deskripsi: 'REST API',
                kuota: 2,
                skills_dicari: ['Laravel'],
                aktif: true,
                company: {
                  id: 10,
                  nama: 'PT Nusantara Cloud',
                  bidang: 'Cloud',
                  alamat: 'Bandung',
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

    renderWithApp(<AppRoutes />, { initialEntries: ['/pelamar/lamaran'] });

    await waitFor(() => {
      expect(screen.getAllByText('Magang Backend Laravel').length).toBeGreaterThan(0);
    });
    expect(screen.getAllByText('Menunggu').length).toBeGreaterThan(0);
  });
});
