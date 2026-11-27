import { apiClient, callApi, fetchV1Json } from '@/lib/api/client';
import type { AdminCompaniesQuery, CompanyResource, PaginatedResponse } from '@/lib/api/types';

export async function fetchAdminCompanies(
  query: AdminCompaniesQuery,
): Promise<PaginatedResponse<CompanyResource>> {
  return fetchV1Json<PaginatedResponse<CompanyResource>>('/admin/companies', {
    query: {
      status: query.status,
      source: query.source,
      q: query.q,
      page: query.page,
      per_page: query.per_page ?? 15,
    },
  });
}

export async function verifyAdminCompany(
  id: number,
  status: 'verified' | 'rejected',
): Promise<{ message: string; company: CompanyResource }> {
  return callApi(
    apiClient.POST('/v1/admin/companies/{id}/verify', {
      params: { path: { id } },
      body: { status },
    }),
    'POST',
  );
}
