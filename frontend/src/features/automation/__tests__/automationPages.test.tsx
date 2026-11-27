import { fireEvent, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { http, HttpResponse } from 'msw';
import { describe, expect, it } from 'vitest';
import { setAuthToken } from '@/lib/api/authStorage';
import { AppRoutes } from '@/routes/AppRouter';
import { API_V1 } from '@/test/msw/handlers';
import { mswServer } from '@/test/msw/server';
import { renderWithApp } from '@/test/renderWithProviders';

const mockOperator = {
  id: 2,
  name: 'Operator Whitelist',
  email: 'operator@webpkl.local',
  role: 'pelamar',
  can_access_automation: true,
  profile: null,
  company: null,
  created_at: '2026-11-26T00:00:00.000Z',
  updated_at: '2026-11-26T00:00:00.000Z',
};

const VALID_85_WORDS_BODY = [
  'Yth',
  'Tim',
  'Rekrutmen',
  'Perusahaan',
  'Mitra',
  'Saya',
  'mengajukan',
  'permohonan',
  'Praktik',
  'Kerja',
  'Lapangan',
  'di',
  'bidang',
  'pengembangan',
  'perangkat',
  'lunak',
  'Saya',
  'memiliki',
  'ketertarikan',
  'kuat',
  'terhadap',
  'arsitektur',
  'backend',
  'pengujian',
  'otomatis',
  'serta',
  'pembangunan',
  'antarmuka',
  'web',
  'modern',
  'Selama',
  'studi',
  'di',
  'jurusan',
  'Rekayasa',
  'Perangkat',
  'Lunak',
  'saya',
  'aktif',
  'mengerjakan',
  'proyek',
  'basis',
  'data',
  'relasional',
  'integrasi',
  'layanan',
  'REST',
  'API',
  'dan',
  'pengelolaan',
  'kode',
  'secara',
  'kolaboratif',
  'Saya',
  'berharap',
  'dapat',
  'berkontribusi',
  'secara',
  'nyata',
  'selama',
  'periode',
  'magang',
  'serta',
  'mempelajari',
  'praktik',
  'rekayasa',
  'yang',
  'diterapkan',
  'di',
  'tim',
  'Anda',
  'Berkas',
  'riwayat',
  'hidup',
  'saya',
  'terlampir',
  'bersama',
  'surat',
  'ini',
  'Terima',
  'kasih',
  'atas',
  'perhatian',
  'Bapak',
  'Ibu',
].join(' ');

function registerBaseOperatorHandlers(overrides?: {
  queueStatus?: Record<string, unknown>;
}): void {
  mswServer.use(
    http.get(`${API_V1}/me`, () =>
      HttpResponse.json({ user: mockOperator, can_access_automation: true }),
    ),
    http.get(`${API_V1}/automation/google/status`, () =>
      HttpResponse.json({
        connected: true,
        google_email: 'operator.gmail@gmail.com',
        expires_at: '2026-12-01T10:00:00.000Z',
        is_expired: false,
      }),
    ),
    http.get(`${API_V1}/automation/queue-status`, () =>
      HttpResponse.json(
        overrides?.queueStatus ?? {
          configured_mode: 'live',
          effective_mode: 'dry_run_safety_fallback',
          warning: 'Mode live diturunkan ke simulasi karena belum terverifikasi.',
          daily_limit: 20,
          sent_today: 2,
          remaining_today: 18,
          timezone: 'Asia/Jakarta',
          draft_count: 1,
          queued_count: 1,
          sending_count: 0,
          sent_total: 4,
          simulated_total: 3,
          failed_count: 0,
          needs_review_count: 1,
          invalid_count: 1,
          status_counts: {
            draft: 1,
            queued: 1,
            sending: 0,
            sent: 4,
            simulated: 3,
            failed: 0,
            needs_review: 1,
            invalid: 1,
          },
          recent_logs: [
            {
              id: 1,
              outreach_message_id: 11,
              company_nama: 'PT Contoh Simulasi',
              company_email: 'hrd@simulasi.id',
              attempt: 1,
              result: 'dry_run_safety_fallback',
              error: null,
              created_at: '2026-11-26T09:00:00.000Z',
            },
          ],
        },
      ),
    ),
    http.get(`${API_V1}/automation/matches`, () =>
      HttpResponse.json({
        data: [
          {
            id: 501,
            user_id: 2,
            company_id: 90,
            company: {
              id: 90,
              nama: 'PT Awan Digital',
              email: 'hr@awandigital.id',
              bidang: 'Cloud Infrastructure',
              deskripsi: 'Penyedia layanan cloud.',
              alamat: 'Jakarta',
              website: 'https://awandigital.id',
            },
            skor: 88,
            label: 'ragu',
            label_override: null,
            effective_label: 'ragu',
            alasan: 'Kecocokan dasar di bidang rekayasa web.',
            is_selected: false,
            ai_provider: 'gemini',
            ai_model: 'gemini-3.1-flash-lite',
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
          path: `${API_V1}/automation/matches`,
          per_page: 15,
          to: 1,
          total: 1,
        },
      }),
    ),
  );
}

describe('Area Automation (Operator Whitelist)', () => {
  it('menampilkan banner perbedaan mode pengiriman, memisahkan simulated dari Terkirim, dan merender statistik status', async () => {
    setAuthToken('operator-token');
    registerBaseOperatorHandlers();

    renderWithApp(<AppRoutes />, { initialEntries: ['/automation'] });

    expect(
      await screen.findByText('Peringatan mode pengiriman: mode efektif berbeda'),
    ).toBeInTheDocument();
    expect(
      screen.getByText('Mode live diturunkan ke simulasi karena belum terverifikasi.'),
    ).toBeInTheDocument();
    expect(screen.getByText(/Simulasi \(bukan terkirim\): 3/i)).toBeInTheDocument();
    expect(screen.getByText('2 / 20')).toBeInTheDocument();
    expect(screen.getByText('operator.gmail@gmail.com')).toBeInTheDocument();
  });

  it('mewajibkan pratinjau import Excel lalu melakukan polling batch hingga selesai', async () => {
    setAuthToken('operator-token');
    registerBaseOperatorHandlers();

    let batchPollCount = 0;
    let batchesData: Array<Record<string, unknown>> = [];

    mswServer.use(
      http.get(`${API_V1}/automation/imports`, () => {
        batchPollCount += 1;
        if (batchesData.length > 0 && batchPollCount >= 3) {
          batchesData = batchesData.map((b) => ({ ...b, status: 'completed', valid: 2 }));
        }
        return HttpResponse.json({
          data: batchesData,
          links: { first: null, last: null, prev: null, next: null },
          meta: {
            current_page: 1,
            from: batchesData.length ? 1 : null,
            last_page: 1,
            links: [],
            path: `${API_V1}/automation/imports`,
            per_page: 15,
            to: batchesData.length ? batchesData.length : null,
            total: batchesData.length,
          },
        });
      }),
      http.post(`${API_V1}/automation/imports/preview`, () =>
        HttpResponse.json({
          message: 'Preview data import berhasil dianalisis.',
          summary: {
            total: 3,
            valid: 2,
            duplicate: 0,
            invalid: 1,
            samples_valid: [
              { row: 2, data: { nama: 'PT Maju Jaya', email: 'hr@majujaya.id', bidang: 'IT' } },
            ],
            samples_invalid: [
              {
                row: 3,
                data: { nama: 'PT Tanpa Email', email: 'bukan-email' },
                reason: 'Format email tidak valid.',
              },
            ],
          },
        }),
      ),
      http.post(`${API_V1}/automation/imports`, () => {
        batchesData = [
          {
            id: 41,
            user_id: 2,
            filename: 'mitra-pkl.xlsx',
            total: 3,
            valid: 0,
            duplicate: 0,
            invalid: 1,
            status: 'processing',
            created_at: '2026-11-26T10:00:00.000Z',
            updated_at: '2026-11-26T10:00:00.000Z',
          },
        ];
        return HttpResponse.json(
          {
            message: 'File import berhasil diunggah dan sedang diproses di background queue.',
            data: batchesData[0],
          },
          { status: 202 },
        );
      }),
    );

    const user = userEvent.setup();
    renderWithApp(<AppRoutes />, { initialEntries: ['/automation/imports'] });

    const fileInput = await screen.findByLabelText(/Berkas Daftar Perusahaan/i);
    const excelFile = new File(['dummy-xlsx'], 'mitra-pkl.xlsx', {
      type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    });
    await user.upload(fileInput, excelFile);

    const importBtn = screen.getByRole('button', { name: /Proses Import/i });
    expect(importBtn).toBeDisabled();

    await user.click(screen.getByRole('button', { name: /Pratinjau Data/i }));

    expect(await screen.findByText(/Baris 3.*Format email tidak valid\./i)).toBeInTheDocument();
    expect(importBtn).toBeEnabled();

    await user.click(importBtn);

    expect((await screen.findAllByText('mitra-pkl.xlsx')).length).toBeGreaterThan(0);
    await waitFor(
      () => {
        expect(screen.getAllByText('Selesai').length).toBeGreaterThan(0);
      },
      { timeout: 7000 },
    );
  }, 10000);

  it('mendukung review label_override dan bulk select di halaman Review Kecocokan', async () => {
    setAuthToken('operator-token');
    registerBaseOperatorHandlers();

    let matchItem = {
      id: 501,
      user_id: 2,
      company_id: 90,
      company: {
        id: 90,
        nama: 'PT Awan Digital',
        email: 'hr@awandigital.id',
        bidang: 'Cloud Infrastructure',
        deskripsi: 'Penyedia layanan cloud.',
        alamat: 'Jakarta',
        website: 'https://awandigital.id',
      },
      skor: 88,
      label: 'ragu',
      label_override: null as string | null,
      effective_label: 'ragu',
      alasan: 'Kecocokan dasar di bidang rekayasa web.',
      is_selected: false,
      ai_provider: 'gemini',
      ai_model: 'gemini-3.1-flash-lite',
      created_at: '2026-11-26T00:00:00.000Z',
      updated_at: '2026-11-26T00:00:00.000Z',
    };

    mswServer.use(
      http.get(`${API_V1}/automation/matches`, () =>
        HttpResponse.json({
          data: [matchItem],
          links: { first: null, last: null, prev: null, next: null },
          meta: {
            current_page: 1,
            from: 1,
            last_page: 1,
            links: [],
            path: `${API_V1}/automation/matches`,
            per_page: 15,
            to: 1,
            total: 1,
          },
        }),
      ),
      http.patch(`${API_V1}/automation/matches/501`, async ({ request }) => {
        const body = (await request.json()) as {
          label_override?: string | null;
          is_selected?: boolean;
        };
        matchItem = {
          ...matchItem,
          label_override: body.label_override ?? matchItem.label_override,
          effective_label: body.label_override ?? matchItem.label,
          is_selected: body.is_selected ?? matchItem.is_selected,
        };
        return HttpResponse.json({ data: matchItem });
      }),
      http.post(`${API_V1}/automation/matches/bulk-select`, async ({ request }) => {
        const body = (await request.json()) as { match_ids: number[]; is_selected: boolean };
        matchItem = { ...matchItem, is_selected: body.is_selected };
        return HttpResponse.json({
          message: 'Status pilihan berhasil diperbarui.',
          updated_count: body.match_ids.length,
        });
      }),
    );

    const user = userEvent.setup();
    renderWithApp(<AppRoutes />, { initialEntries: ['/automation/matches'] });

    expect((await screen.findAllByText('PT Awan Digital')).length).toBeGreaterThan(0);

    await user.click(screen.getByRole('button', { name: 'Pilih semua di halaman' }));

    await waitFor(() => {
      expect(screen.getByRole('button', { name: /Buat Draft untuk Terpilih \(1\)/i })).toBeEnabled();
    });

    const overrideSelect = screen.getAllByRole('combobox', {
      name: /Sesuaikan label PT Awan Digital/i,
    })[0];
    if (!overrideSelect) {
      throw new Error('Combobox override label tidak ditemukan.');
    }
    await user.click(overrideSelect);
    await user.click(await screen.findByRole('option', { name: 'Cocok' }));

    await waitFor(() => {
      expect(matchItem.effective_label).toBe('cocok');
    });
  });

  it('menampilkan hitung kata, menolak sent untuk disunting, dan menampilkan mode efektif pada dialog Kirim Sekarang', async () => {
    setAuthToken('operator-token');
    registerBaseOperatorHandlers();

    let sendNowCalled = false;
    let draftInvalid = {
      id: 701,
      company_id: 90,
      company: {
        id: 90,
        nama: 'PT Bintang Timur',
        email: 'hrd@bintangtimur.id',
        bidang: 'FinTech',
        deskripsi: null,
      },
      user_id: 2,
      subject: 'Lamaran PKL',
      body: 'Terlalu pendek.',
      status: 'invalid',
      attempts: 0,
      queued_at: null,
      sent_at: null,
      error: 'Panjang isi surat harus antara 80 hingga 180 kata.' as string | null,
      ai_provider: 'gemini',
      ai_model: 'gemini-3.1-flash-lite',
      created_at: '2026-11-26T00:00:00.000Z',
      updated_at: '2026-11-26T00:00:00.000Z',
    };

    const draftSent = {
      ...draftInvalid,
      id: 702,
      company: {
        id: 91,
        nama: 'PT Sudah Terkirim',
        email: 'rekrutmen@terkirim.id',
        bidang: 'SaaS',
        deskripsi: null,
      },
      body: VALID_85_WORDS_BODY,
      status: 'sent',
      error: null as string | null,
      sent_at: '2026-11-26T08:00:00.000Z',
    };

    mswServer.use(
      http.get(`${API_V1}/automation/drafts`, () =>
        HttpResponse.json({
          data: [draftInvalid, draftSent],
          links: { first: null, last: null, prev: null, next: null },
          meta: {
            current_page: 1,
            from: 1,
            last_page: 1,
            links: [],
            path: `${API_V1}/automation/drafts`,
            per_page: 15,
            to: 2,
            total: 2,
          },
        }),
      ),
      http.put(`${API_V1}/automation/drafts/701`, async ({ request }) => {
        const body = (await request.json()) as { subject: string; body: string };
        draftInvalid = {
          ...draftInvalid,
          subject: body.subject,
          body: body.body,
          status: 'draft',
          error: null,
        };
        return HttpResponse.json({
          message: 'Draft berhasil diperbarui.',
          data: draftInvalid,
        });
      }),
      http.post(`${API_V1}/automation/drafts/701/approve`, () => {
        draftInvalid = { ...draftInvalid, status: 'queued' };
        return HttpResponse.json({
          message: 'Draft berhasil disetujui dan dimasukkan ke antrean pengiriman.',
          data: draftInvalid,
        });
      }),
      http.post(`${API_V1}/automation/queue/send-now`, () => {
        sendNowCalled = true;
        return HttpResponse.json({
          message: 'Proses pengiriman pesan antrean telah dipicu.',
          output: 'Diproses dalam mode simulasi.',
        });
      }),
    );

    const user = userEvent.setup();
    renderWithApp(<AppRoutes />, { initialEntries: ['/automation/drafts'] });

    expect((await screen.findAllByText('PT Bintang Timur')).length).toBeGreaterThan(0);

    const firstButton = (name: string): HTMLElement => {
      const btn = screen.getAllByRole('button', { name })[0];
      if (!btn) {
        throw new Error(`Tombol ${name} tidak ditemukan.`);
      }
      return btn;
    };

    await user.click(firstButton('Sunting'));
    expect(await screen.findByText(/Jumlah kata: 2 kata/i)).toBeInTheDocument();

    const bodyArea = screen.getByLabelText(/Isi Surat Lamaran PKL/i);
    fireEvent.change(bodyArea, { target: { value: VALID_85_WORDS_BODY } });
    expect(await screen.findByText(/Jumlah kata: 85 kata \(memenuhi rentang 80-180 kata\)/i)).toBeInTheDocument();

    await user.click(screen.getByRole('button', { name: 'Simpan Draft' }));
    await user.click(screen.getByRole('button', { name: 'Setujui ke Antrean' }));
    await user.click(firstButton('Tutup'));

    await user.click(firstButton('Lihat'));
    expect(
      await screen.findByText(/Pesan berstatus Terkirim dan terkunci/i),
    ).toBeInTheDocument();
    expect(screen.getByLabelText(/Subjek Email/i)).toBeDisabled();
    expect(screen.queryByRole('button', { name: 'Simpan Draft' })).not.toBeInTheDocument();
    await user.click(firstButton('Tutup'));

    await user.click(screen.getByRole('button', { name: /Kirim Sekarang/i }));
    expect(
      await screen.findByText('Konfirmasi Jalankan Pengiriman Antrean'),
    ).toBeInTheDocument();
    expect(screen.getAllByText(/Dry Run Safety Fallback/i).length).toBeGreaterThan(0);

    await user.click(screen.getByRole('button', { name: 'Ya, Jalankan Sekarang' }));
    await waitFor(() => {
      expect(sendNowCalled).toBe(true);
    });
  });

  it('menangani callback OAuth /automation/gmail-connected dan menampilkan catatan token mode Testing', async () => {
    setAuthToken('operator-token');
    registerBaseOperatorHandlers();

    const user = userEvent.setup();
    renderWithApp(<AppRoutes />, { initialEntries: ['/automation/gmail-connected'] });

    expect(await screen.findByText('Akun Gmail berhasil dihubungkan')).toBeInTheDocument();
    expect(screen.getByText(/operator\.gmail@gmail\.com/i)).toBeInTheDocument();

    await user.click(screen.getByRole('button', { name: 'Lihat Status Koneksi' }));
    expect(
      await screen.findByText(/refresh token umumnya kedaluwarsa sekitar 7 hari/i),
    ).toBeInTheDocument();
  });
});
