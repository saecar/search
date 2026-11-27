import { apiClient, callApi, fetchV1Json } from '@/lib/api/client';
import type {
  CompanyResource,
  JobApplicationResource,
  JobOpeningResource,
  PaginatedResponse,
} from '@/lib/api/types';

export interface UpdateCompanyProfilePayload {
  nama: string;
  email: string;
  bidang?: string | null;
  deskripsi?: string | null;
  alamat?: string | null;
  website?: string | null;
}

export interface StoreJobOpeningPayload {
  judul: string;
  deskripsi?: string | null;
  kuota: number;
  skills_dicari?: string[] | null;
  aktif?: boolean | null;
}

export async function fetchCompanyProfile(): Promise<CompanyResource> {
  const res = await callApi(apiClient.GET('/v1/company/profile'));
  return res.company;
}

export async function updateCompanyProfile(
  payload: UpdateCompanyProfilePayload,
): Promise<{ message: string; company: CompanyResource }> {
  return callApi(
    apiClient.PUT('/v1/company/profile', {
      body: payload,
    }),
    'PUT',
  );
}

export async function fetchCompanyJobOpenings(
  page = 1,
): Promise<PaginatedResponse<JobOpeningResource>> {
  return fetchV1Json<PaginatedResponse<JobOpeningResource>>('/company/job-openings', {
    query: { page, per_page: 15 },
  });
}

export async function createCompanyJobOpening(
  payload: StoreJobOpeningPayload,
): Promise<{ message: string; job_opening: JobOpeningResource }> {
  return callApi(
    apiClient.POST('/v1/company/job-openings', {
      body: payload,
    }),
    'POST',
  );
}

export async function updateCompanyJobOpening(
  id: number,
  payload: StoreJobOpeningPayload,
): Promise<{ message: string; job_opening: JobOpeningResource }> {
  return callApi(
    apiClient.PUT('/v1/company/job-openings/{id}', {
      params: { path: { id } },
      body: payload,
    }),
    'PUT',
  );
}

export async function deleteCompanyJobOpening(id: number): Promise<{ message: string }> {
  return callApi(
    apiClient.DELETE('/v1/company/job-openings/{id}', {
      params: { path: { id } },
    }),
    'DELETE',
  );
}

export async function fetchIncomingApplicants(
  page = 1,
): Promise<PaginatedResponse<JobApplicationResource>> {
  return fetchV1Json<PaginatedResponse<JobApplicationResource>>('/job-applications', {
    query: { page, per_page: 15 },
  });
}
