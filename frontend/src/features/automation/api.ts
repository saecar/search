import { apiClient, callApi, fetchV1Json } from '@/lib/api/client';
import type {
  CompanyMatchResource,
  DraftsQuery,
  GoogleStatusResponse,
  ImportBatchResource,
  ImportPreviewResponse,
  MatchesQuery,
  OutreachMessageResource,
  PaginatedResponse,
  QueueStatusResponse,
} from '@/lib/api/types';

export async function fetchQueueStatus(): Promise<QueueStatusResponse> {
  return callApi(apiClient.GET('/v1/automation/queue-status'));
}

export async function triggerSendNow(): Promise<{ message: string; output: string }> {
  return callApi(apiClient.POST('/v1/automation/queue/send-now'), 'POST');
}

export async function previewCompanyImport(file: File): Promise<ImportPreviewResponse> {
  const formData = new FormData();
  formData.append('file', file);
  return fetchV1Json<ImportPreviewResponse>('/automation/imports/preview', {
    method: 'POST',
    body: formData,
  });
}

export async function startCompanyImport(
  file: File,
): Promise<{ message: string; data: ImportBatchResource }> {
  const formData = new FormData();
  formData.append('file', file);
  return fetchV1Json<{ message: string; data: ImportBatchResource }>('/automation/imports', {
    method: 'POST',
    body: formData,
  });
}

export async function fetchImportBatches(
  page = 1,
  perPage = 15,
): Promise<PaginatedResponse<ImportBatchResource>> {
  return fetchV1Json<PaginatedResponse<ImportBatchResource>>('/automation/imports', {
    query: { page, per_page: perPage },
  });
}

export async function fetchImportBatch(id: number): Promise<ImportBatchResource> {
  const res = await callApi(
    apiClient.GET('/v1/automation/imports/{id}', {
      params: { path: { id } },
    }),
  );
  return res.data;
}

export async function triggerAiMatches(
  companyIds?: number[] | null,
): Promise<{ message: string; user_id: number }> {
  return callApi(
    apiClient.POST('/v1/automation/matches', {
      body: { company_ids: companyIds ?? null },
    }),
    'POST',
  );
}

export async function fetchMatches(
  query: MatchesQuery = {},
): Promise<PaginatedResponse<CompanyMatchResource>> {
  return fetchV1Json<PaginatedResponse<CompanyMatchResource>>('/automation/matches', {
    query: {
      label: query.label,
      is_selected: query.is_selected === undefined ? undefined : query.is_selected ? '1' : '0',
      page: query.page ?? 1,
      per_page: query.per_page ?? 15,
    },
  });
}

export async function reviewMatch(
  id: number,
  payload: {
    label_override?: 'cocok' | 'ragu' | 'tidak_cocok' | null;
    is_selected?: boolean | null;
  },
): Promise<CompanyMatchResource> {
  const res = await callApi(
    apiClient.PATCH('/v1/automation/matches/{id}', {
      params: { path: { id } },
      body: payload,
    }),
    'PATCH',
  );
  return res.data;
}

export async function bulkSelectMatches(payload: {
  match_ids: number[];
  is_selected: boolean;
}): Promise<{ message: string; updated_count: number }> {
  return callApi(
    apiClient.POST('/v1/automation/matches/bulk-select', {
      body: payload,
    }),
    'POST',
  );
}

export async function generateDrafts(
  matchIds?: number[] | null,
): Promise<{ message: string; user_id: number }> {
  return callApi(
    apiClient.POST('/v1/automation/drafts/generate', {
      body: { match_ids: matchIds ?? null },
    }),
    'POST',
  );
}

export async function fetchDrafts(
  query: DraftsQuery = {},
): Promise<PaginatedResponse<OutreachMessageResource>> {
  return fetchV1Json<PaginatedResponse<OutreachMessageResource>>('/automation/drafts', {
    query: {
      status: query.status,
      page: query.page ?? 1,
      per_page: query.per_page ?? 15,
    },
  });
}

export async function fetchDraft(id: number): Promise<OutreachMessageResource> {
  const res = await callApi(
    apiClient.GET('/v1/automation/drafts/{id}', {
      params: { path: { id } },
    }),
  );
  return res.data;
}

export async function updateDraft(
  id: number,
  payload: { subject: string; body: string },
): Promise<{ message: string; data: OutreachMessageResource }> {
  return callApi(
    apiClient.PUT('/v1/automation/drafts/{id}', {
      params: { path: { id } },
      body: payload,
    }),
    'PUT',
  );
}

export async function approveDraft(
  id: number,
): Promise<{ message: string; data: OutreachMessageResource }> {
  return callApi(
    apiClient.POST('/v1/automation/drafts/{id}/approve', {
      params: { path: { id } },
    }),
    'POST',
  );
}

export async function bulkApproveDrafts(
  ids: number[],
): Promise<{ message: string; updated_count: number; rejected_count: number }> {
  return callApi(
    apiClient.POST('/v1/automation/drafts/bulk-approve', {
      body: { ids },
    }),
    'POST',
  );
}

export async function fetchGoogleStatus(): Promise<GoogleStatusResponse> {
  return callApi(apiClient.GET('/v1/automation/google/status'));
}

export async function fetchGoogleRedirectUrl(): Promise<{ url: string }> {
  return callApi(apiClient.GET('/v1/automation/google/redirect'));
}

export async function disconnectGoogle(): Promise<{ message: string }> {
  return callApi(apiClient.DELETE('/v1/automation/google/disconnect'), 'DELETE');
}
