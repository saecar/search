import { expect, test, type Page } from '@playwright/test';

interface MockState {
  role: 'guest' | 'pelamar' | 'admin' | 'operator';
  canAccessAutomation: boolean;
  cvStatus: 'idle' | 'pending' | 'completed';
  cvPollCount: number;
  companyStatus: 'pending' | 'verified';
}

async function setupApiMocks(page: Page, initialState?: Partial<MockState>): Promise<MockState> {
  const state: MockState = {
    role: 'guest',
    canAccessAutomation: false,
    cvStatus: 'idle',
    cvPollCount: 0,
    companyStatus: 'pending',
    ...initialState,
  };

  await page.route('**/api/v1/**', async (route) => {
    const req = route.request();
    const url = new URL(req.url());
    const path = url.pathname.replace(/^\/api\/v1/, '');
    const method = req.method();

    const json = (body: unknown, status = 200) =>
      route.fulfill({
        status,
        contentType: 'application/json',
        body: JSON.stringify(body),
      });

    if (path === '/auth/login' && method === 'POST') {
      const body = (await req.postDataJSON()) as { email?: string };
      if (body.email === 'admin@webpkl.local') {
        state.role = 'admin';
        state.canAccessAutomation = false;
      } else if (body.email === 'operator@webpkl.local') {
        state.role = 'operator';
        state.canAccessAutomation = true;
      } else {
        state.role = 'pelamar';
        state.canAccessAutomation = false;
      }

      const roleValue = state.role === 'operator' ? 'pelamar' : state.role;
      return json({
        message: 'Login berhasil.',
        access_token: `token-${state.role}`,
        token_type: 'Bearer',
        user: {
          id: state.role === 'operator' ? 2 : state.role === 'admin' ? 10 : 1,
          name:
            state.role === 'admin'
              ? 'Admin Web PKL'
              : state.role === 'operator'
                ? 'Operator Whitelist'
                : 'Siti Rahma',
          email: body.email ?? 'user@webpkl.local',
          role: roleValue,
          can_access_automation: state.canAccessAutomation,
          profile: null,
          company: null,
          created_at: '2026-11-26T00:00:00.000Z',
          updated_at: '2026-11-26T00:00:00.000Z',
        },
      });
    }

    if (path === '/auth/logout' && method === 'POST') {
      state.role = 'guest';
      state.canAccessAutomation = false;
      return json({ message: 'Logout berhasil.' });
    }

    if (path === '/me' && method === 'GET') {
      if (state.role === 'guest') {
        return json({ message: 'Unauthenticated.' }, 401);
      }
      const roleValue = state.role === 'operator' ? 'pelamar' : state.role;
      return json({
        user: {
          id: state.role === 'operator' ? 2 : state.role === 'admin' ? 10 : 1,
          name:
            state.role === 'admin'
              ? 'Admin Web PKL'
              : state.role === 'operator'
                ? 'Operator Whitelist'
                : 'Siti Rahma',
          email:
            state.role === 'admin'
              ? 'admin@webpkl.local'
              : state.role === 'operator'
                ? 'operator@webpkl.local'
                : 'siti@pelamar.test',
          role: roleValue,
          can_access_automation: state.canAccessAutomation,
          profile: null,
          company: null,
          created_at: '2026-11-26T00:00:00.000Z',
          updated_at: '2026-11-26T00:00:00.000Z',
        },
        can_access_automation: state.canAccessAutomation,
      });
    }

    if (path === '/companies' && method === 'GET') {
      return json({
        data: [
          {
            id: 1,
            nama: 'PT Teknologi Publik',
            bidang: 'Perangkat Lunak',
            deskripsi: 'Pengembang platform edukasi.',
            alamat: 'Bandung',
            website: 'https://teknologipublik.id',
            source: 'portal',
            status: 'verified',
            owner_user_id: 21,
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
          path: '/api/v1/companies',
          per_page: 15,
          to: 1,
          total: 1,
        },
      });
    }

    if (path === '/companies/1' && method === 'GET') {
      return json({
        company: {
          id: 1,
          nama: 'PT Teknologi Publik',
          bidang: 'Perangkat Lunak',
          deskripsi: 'Pengembang platform edukasi.',
          alamat: 'Bandung',
          website: 'https://teknologipublik.id',
          source: 'portal',
          status: 'verified',
          owner_user_id: 21,
          job_openings: [
            {
              id: 55,
              company_id: 1,
              judul: 'Frontend PKL',
              deskripsi: 'Belajar React TypeScript.',
              kuota: 2,
              skills_dicari: ['React', 'TypeScript'],
              aktif: true,
              created_at: '2026-11-26T00:00:00.000Z',
              updated_at: '2026-11-26T00:00:00.000Z',
            },
          ],
          created_at: '2026-11-26T00:00:00.000Z',
          updated_at: '2026-11-26T00:00:00.000Z',
        },
      });
    }

    if (path === '/job-openings' && method === 'GET') {
      return json({
        data: [
          {
            id: 55,
            company_id: 1,
            judul: 'Frontend PKL',
            deskripsi: 'Belajar React TypeScript.',
            kuota: 2,
            skills_dicari: ['React', 'TypeScript'],
            aktif: true,
            company: {
              id: 1,
              nama: 'PT Teknologi Publik',
              bidang: 'Perangkat Lunak',
              alamat: 'Bandung',
            },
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
          path: '/api/v1/job-openings',
          per_page: 15,
          to: 1,
          total: 1,
        },
      });
    }

    if (path === '/profile' && method === 'GET') {
      return json({
        data: {
          id: 1,
          user_id: 1,
          jurusan: state.cvStatus === 'completed' ? 'Rekayasa Perangkat Lunak' : null,
          skills: state.cvStatus === 'completed' ? ['Laravel', 'React'] : [],
          ringkasan: state.cvStatus === 'completed' ? 'Pengalaman proyek web PKL.' : null,
          cv_path: state.cvStatus === 'idle' ? null : 'cv/siti.pdf',
          cv_scan_status: state.cvStatus,
          cv_scan_result:
            state.cvStatus === 'completed'
              ? { jurusan: 'Rekayasa Perangkat Lunak', skills: ['Laravel', 'React'] }
              : null,
          ai_provider: state.cvStatus === 'completed' ? 'gemini' : null,
          ai_model: state.cvStatus === 'completed' ? 'gemini-3.1-flash-lite' : null,
          created_at: '2026-11-26T00:00:00.000Z',
          updated_at: '2026-11-26T00:00:00.000Z',
        },
      });
    }

    if (path === '/cv/scan' && method === 'POST') {
      state.cvStatus = 'pending';
      state.cvPollCount = 0;
      return json(
        {
          message: 'CV berhasil diunggah dan sedang dipindai AI.',
          status: 'pending',
          cv_path: 'cv/siti.pdf',
          profile_id: 1,
        },
        202,
      );
    }

    if (path === '/cv/status' && method === 'GET') {
      if (state.cvStatus === 'pending') {
        state.cvPollCount += 1;
        if (state.cvPollCount >= 2) {
          state.cvStatus = 'completed';
        }
      }
      return json({
        status: state.cvStatus,
        cv_path: state.cvStatus === 'idle' ? null : 'cv/siti.pdf',
        result:
          state.cvStatus === 'completed'
            ? {
                jurusan: 'Rekayasa Perangkat Lunak',
                skills: ['Laravel', 'React'],
                ringkasan: 'Pengalaman proyek web PKL.',
              }
            : null,
        jurusan: state.cvStatus === 'completed' ? 'Rekayasa Perangkat Lunak' : null,
        skills: state.cvStatus === 'completed' ? ['Laravel', 'React'] : [],
        ringkasan: state.cvStatus === 'completed' ? 'Pengalaman proyek web PKL.' : null,
        ai_provider: state.cvStatus === 'completed' ? 'gemini' : null,
        ai_model: state.cvStatus === 'completed' ? 'gemini-3.1-flash-lite' : null,
      });
    }

    if (path === '/cv' && method === 'DELETE') {
      return json(
        {
          message:
            'CV tidak dapat dihapus karena masih terdapat pesan outreach berstatus queued atau sending yang menggunakan CV ini.',
        },
        409,
      );
    }

    if (path === '/admin/companies' && method === 'GET') {
      const statusParam = url.searchParams.get('status') || '';
      const allRows = [
        {
          id: 101,
          nama: 'PT Solusi Nusantara',
          email: 'rekrutmen@solusinusantara.id',
          bidang: 'Perangkat Lunak',
          deskripsi: null,
          alamat: 'Bandung',
          website: null,
          source: 'portal',
          status: state.companyStatus,
          owner_user_id: 41,
          created_at: '2026-11-26T00:00:00.000Z',
          updated_at: '2026-11-26T00:00:00.000Z',
        },
      ];
      const filtered = statusParam ? allRows.filter((row) => row.status === statusParam) : allRows;
      return json({
        data: filtered,
        links: { first: null, last: null, prev: null, next: null },
        meta: {
          current_page: 1,
          from: filtered.length ? 1 : null,
          last_page: 1,
          links: [],
          path: '/api/v1/admin/companies',
          per_page: 15,
          to: filtered.length ? filtered.length : null,
          total: filtered.length,
        },
      });
    }

    if (path === '/admin/companies/101/verify' && method === 'POST') {
      const body = (await req.postDataJSON()) as { status: 'verified' | 'rejected' };
      if (body.status === 'verified') {
        state.companyStatus = 'verified';
      }
      return json({
        message: 'Status perusahaan berhasil diperbarui.',
        company: {
          id: 101,
          nama: 'PT Solusi Nusantara',
          email: 'rekrutmen@solusinusantara.id',
          bidang: 'Perangkat Lunak',
          deskripsi: null,
          alamat: 'Bandung',
          website: null,
          source: 'portal',
          status: state.companyStatus,
          owner_user_id: 41,
          created_at: '2026-11-26T00:00:00.000Z',
          updated_at: '2026-11-26T00:00:00.000Z',
        },
      });
    }

    if (path === '/automation/queue-status' && method === 'GET') {
      return json({
        configured_mode: 'live',
        effective_mode: 'dry_run_safety_fallback',
        warning: 'Mode live diturunkan ke simulasi untuk keamanan.',
        daily_limit: 20,
        sent_today: 1,
        remaining_today: 19,
        timezone: 'Asia/Jakarta',
        draft_count: 1,
        queued_count: 1,
        sending_count: 0,
        sent_total: 2,
        simulated_total: 4,
        failed_count: 0,
        needs_review_count: 0,
        invalid_count: 0,
        status_counts: {
          draft: 1,
          queued: 1,
          sending: 0,
          sent: 2,
          simulated: 4,
          failed: 0,
          needs_review: 0,
          invalid: 0,
        },
        recent_logs: [
          {
            id: 1,
            outreach_message_id: 11,
            company_nama: 'PT Awan Nusantara',
            company_email: 'hr@awannusantara.id',
            attempt: 1,
            result: 'dry_run_safety_fallback',
            error: null,
            created_at: '2026-11-26T09:00:00.000Z',
          },
        ],
      });
    }

    if (path === '/automation/google/status' && method === 'GET') {
      return json({
        connected: true,
        google_email: 'operator.gmail@gmail.com',
        expires_at: '2026-12-01T10:00:00.000Z',
        is_expired: false,
      });
    }

    if (path === '/automation/matches' && method === 'GET') {
      return json({
        data: [],
        links: { first: null, last: null, prev: null, next: null },
        meta: {
          current_page: 1,
          from: null,
          last_page: 1,
          links: [],
          path: '/api/v1/automation/matches',
          per_page: 50,
          to: null,
          total: 0,
        },
      });
    }

    if (path === '/automation/drafts' && method === 'GET') {
      return json({
        data: [
          {
            id: 701,
            company_id: 91,
            company: {
              id: 91,
              nama: 'PT Awan Nusantara',
              email: 'hr@awannusantara.id',
              bidang: 'Cloud',
              deskripsi: null,
            },
            user_id: 2,
            subject: 'Lamaran PKL',
            body: 'Kata '.repeat(85).trim(),
            status: 'draft',
            attempts: 0,
            queued_at: null,
            sent_at: null,
            error: null,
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
          path: '/api/v1/automation/drafts',
          per_page: 15,
          to: 1,
          total: 1,
        },
      });
    }

    return json({ data: [] });
  });
  return state;
}

test.describe('Alur Kritis Web PKL', () => {
  test('publik cari PKL tanpa ekspos email dan tanpa scroll horizontal di lebar 360px', async ({
    page,
  }) => {
    await page.setViewportSize({ width: 360, height: 780 });
    await setupApiMocks(page);

    await page.goto('/cari-pkl');
    await expect(
      page.getByRole('heading', { name: 'Cari Lowongan & Perusahaan PKL' }),
    ).toBeVisible();
    await expect(
      page.locator('a:visible', { hasText: 'PT Teknologi Publik' }).first(),
    ).toBeVisible();

    const bodyText = await page.locator('body').innerText();
    expect(bodyText).not.toContain('@');

    const overflow = await page.evaluate(() => ({
      innerWidth: window.innerWidth,
      scrollWidth: document.documentElement.scrollWidth,
    }));
    expect(overflow.scrollWidth).toBeLessThanOrEqual(overflow.innerWidth);

    await page.goto('/perusahaan/1');
    await expect(page.getByRole('heading', { name: 'PT Teknologi Publik' })).toBeVisible();
  });

  test('pelamar mengunggah CV dengan consent, polling scan CV, mendapat 409 saat hapus CV, dan diblokir dari automation', async ({
    page,
  }) => {
    await setupApiMocks(page);
    await page.goto('/login');

    await page.getByLabel('Email').fill('siti@pelamar.test');
    await page.getByLabel('Kata sandi').fill('Password123!');
    await page.getByRole('button', { name: 'Masuk' }).click();

    await expect(page.getByRole('heading', { name: 'Dashboard Pelamar' })).toBeVisible();

    await page.getByRole('checkbox').click();
    await page.getByLabel('Pilih berkas CV (PDF)').setInputFiles({
      name: 'cv-siti.pdf',
      mimeType: 'application/pdf',
      buffer: Buffer.from('%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF'),
    });

    await page.getByRole('button', { name: 'Unggah & Pindai CV' }).click();
    await expect(page.getByText('Rekayasa Perangkat Lunak').first()).toBeVisible({ timeout: 10000 });

    await page.getByRole('button', { name: 'Hapus CV' }).click();
    await page.getByRole('button', { name: 'Ya, hapus CV' }).click();
    await expect(page.getByText(/masih terdapat pesan outreach/i).first()).toBeVisible();

    await page.goto('/automation');
    await expect(page.getByRole('heading', { name: 'Akses ditolak' })).toBeVisible();
  });

  test('admin memverifikasi perusahaan menunggu hingga berstatus Terverifikasi', async ({
    page,
  }) => {
    await setupApiMocks(page);
    await page.goto('/login');

    await page.getByLabel('Email').fill('admin@webpkl.local');
    await page.getByLabel('Kata sandi').fill('Password123!');
    await page.getByRole('button', { name: 'Masuk' }).click();

    await expect(
      page.getByRole('heading', { name: 'Antrean Verifikasi Perusahaan' }),
    ).toBeVisible();

    await page.getByRole('button', { name: 'Setujui' }).first().click();
    await expect(page.getByText('Status perusahaan berhasil diperbarui.').first()).toBeVisible();

    await page.getByLabel('Status verifikasi').click();
    await page.getByRole('option', { name: 'Terverifikasi' }).click();
    await expect(page.getByText('PT Solusi Nusantara').first()).toBeVisible();
  });

  test('operator whitelist melihat banner perbedaan mode, menutup dialog dengan Esc, dan memicu konfirmasi mode efektif', async ({
    page,
  }) => {
    await setupApiMocks(page);
    await page.goto('/login');

    await page.getByLabel('Email').fill('operator@webpkl.local');
    await page.getByLabel('Kata sandi').fill('Password123!');
    await page.getByRole('button', { name: 'Masuk' }).click();

    await page.goto('/automation');
    await expect(
      page.getByText('Peringatan mode pengiriman: mode efektif berbeda'),
    ).toBeVisible();
    await expect(page.getByText(/Simulasi \(bukan terkirim\): 4/i)).toBeVisible();

    await page.goto('/automation/drafts');
    await expect(page.getByRole('heading', { name: 'Draft & Antrean Kirim' })).toBeVisible();

    await page.getByRole('button', { name: 'Kirim Sekarang' }).click();
    await expect(
      page.getByRole('heading', { name: 'Konfirmasi Jalankan Pengiriman Antrean' }),
    ).toBeVisible();
    await expect(page.getByText(/Dry Run Safety Fallback/i).first()).toBeVisible();

    await page.keyboard.press('Escape');
    await expect(
      page.getByRole('heading', { name: 'Konfirmasi Jalankan Pengiriman Antrean' }),
    ).toHaveCount(0);
  });
});
