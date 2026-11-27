import { apiClient, callApi, fetchV1Json } from '@/lib/api/client';
import type {
  CompanyResource,
  JobOpeningResource,
  PaginatedResponse,
  PublicListQuery,
} from '@/lib/api/types';

export async function fetchPublicCompanies(
  query: PublicListQuery,
): Promise<PaginatedResponse<CompanyResource>> {
  return fetchV1Json<PaginatedResponse<CompanyResource>>('/companies', {
    query: {
      q: query.q,
      bidang: query.bidang,
      lokasi: query.lokasi,
      skill: query.skill,
      page: query.page,
      per_page: query.per_page ?? 15,
    },
  });
}

export async function fetchPublicJobOpenings(
  query: Omit<PublicListQuery, 'lokasi'>,
): Promise<PaginatedResponse<JobOpeningResource>> {
  return fetchV1Json<PaginatedResponse<JobOpeningResource>>('/job-openings', {
    query: {
      q: query.q,
      bidang: query.bidang,
      skill: query.skill,
      page: query.page,
      per_page: query.per_page ?? 10,
    },
  });
}

export async function fetchPublicCompanyDetail(id: number): Promise<CompanyResource> {
  const data = await callApi(
    apiClient.GET('/v1/companies/{id}', {
      params: { path: { id } },
    }),
  );
  return data.company;
}
