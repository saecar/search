import { http, HttpResponse } from 'msw';

export const API_V1 = 'http://localhost:8000/api/v1';

export const mockPelamarUser = {
  id: 1,
  name: 'Siti Rahma',
  email: 'siti@pelamar.test',
  role: 'pelamar',
  can_access_automation: false,
  profile: null,
  company: null,
  created_at: '2026-11-26T00:00:00.000Z',
  updated_at: '2026-11-26T00:00:00.000Z',
};

export const mockOperatorUser = {
  id: 2,
  name: 'Operator Whitelist',
  email: 'whitelist1@example.com',
  role: 'pelamar',
  can_access_automation: true,
  profile: null,
  company: null,
  created_at: '2026-11-26T00:00:00.000Z',
  updated_at: '2026-11-26T00:00:00.000Z',
};

export const defaultHandlers = [
  http.post(`${API_V1}/auth/login`, async ({ request }) => {
    const body = (await request.json()) as { email?: string };
    const isOperator = body.email === mockOperatorUser.email;
    const user = isOperator ? mockOperatorUser : mockPelamarUser;
    return HttpResponse.json({
      message: 'Login berhasil.',
      access_token: 'sanctum-token-123',
      token_type: 'Bearer',
      user,
    });
  }),

  http.post(`${API_V1}/auth/register`, async ({ request }) => {
    const body = (await request.json()) as { name: string; email: string; role: string };
    return HttpResponse.json(
      {
        message: 'Registrasi berhasil.',
        access_token: 'sanctum-reg-123',
        token_type: 'Bearer',
        user: {
          ...mockPelamarUser,
          name: body.name,
          email: body.email,
          role: body.role,
        },
      },
      { status: 201 },
    );
  }),

  http.post(`${API_V1}/auth/logout`, () => {
    return HttpResponse.json({ message: 'Logout berhasil.' });
  }),

  http.get(`${API_V1}/me`, ({ request }) => {
    const auth = request.headers.get('authorization');
    if (auth === 'Bearer operator-token') {
      return HttpResponse.json({ user: mockOperatorUser, can_access_automation: true });
    }
    return HttpResponse.json({ user: mockPelamarUser, can_access_automation: false });
  }),

  http.get(`${API_V1}/profile`, () => {
    return HttpResponse.json({
      data: {
        id: 1,
        user_id: 1,
        jurusan: null,
        skills: [],
        ringkasan: null,
        cv_path: null,
        cv_scan_status: 'idle',
        cv_scan_result: null,
        ai_provider: null,
        ai_model: null,
        created_at: '2026-11-26T00:00:00.000Z',
        updated_at: '2026-11-26T00:00:00.000Z',
      },
    });
  }),

  http.get(`${API_V1}/cv/status`, () => {
    return HttpResponse.json({ status: 'idle', result: null, cv_path: null });
  }),

  http.get(`${API_V1}/automation/queue-status`, () => {
    return HttpResponse.json({
      configured_mode: 'dry_run',
      effective_mode: 'dry_run',
      warning: null,
      daily_limit: 20,
      sent_today: 0,
      remaining_today: 20,
      timezone: 'Asia/Jakarta',
      draft_count: 0,
      queued_count: 0,
      sending_count: 0,
      sent_total: 0,
      simulated_total: 0,
      failed_count: 0,
      needs_review_count: 0,
      invalid_count: 0,
      status_counts: {
        draft: 0,
        queued: 0,
        sending: 0,
        sent: 0,
        simulated: 0,
        failed: 0,
        needs_review: 0,
        invalid: 0,
      },
      recent_logs: [],
    });
  }),

  http.get(`${API_V1}/automation/google/status`, () => {
    return HttpResponse.json({
      connected: false,
      google_email: null,
      expires_at: null,
      is_expired: null,
    });
  }),

  http.get(`${API_V1}/automation/matches`, () => {
    return HttpResponse.json({
      data: [],
      links: { first: null, last: null, prev: null, next: null },
      meta: {
        current_page: 1,
        from: null,
        last_page: 1,
        links: [],
        path: `${API_V1}/automation/matches`,
        per_page: 50,
        to: null,
        total: 0,
      },
    });
  }),
];
