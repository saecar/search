import { apiClient, callApi, fetchV1Json } from '@/lib/api/client';
import type {
  CvStatusResponse,
  JobApplicationResource,
  PaginatedResponse,
  ProfileResource,
} from '@/lib/api/types';

export interface UpdateProfilePayload {
  jurusan?: string | null;
  skills?: string[] | null;
  ringkasan?: string | null;
}

export interface ScanCvResponse {
  message: string;
  status: string;
  cv_path: string;
  profile_id: number;
}

export interface ApplyJobResponse {
  message: string;
  data: JobApplicationResource;
}

export async function fetchProfile(): Promise<ProfileResource> {
  const res = await callApi(apiClient.GET('/v1/profile'));
  return res.data;
}

export async function updateProfile(payload: UpdateProfilePayload): Promise<ProfileResource> {
  const res = await callApi(
    apiClient.PUT('/v1/profile', {
      body: payload,
    }),
    'PUT',
  );
  return res.data;
}

export async function fetchCvStatus(): Promise<CvStatusResponse> {
  return callApi(apiClient.GET('/v1/cv/status'));
}

export async function scanCv(file: File, consent: boolean): Promise<ScanCvResponse> {
  const formData = new FormData();
  formData.append('cv', file);
  formData.append('consent', consent ? 'true' : 'false');
  return fetchV1Json<ScanCvResponse>('/cv/scan', {
    method: 'POST',
    body: formData,
  });
}

export async function deleteCv(): Promise<{ message: string }> {
  return callApi(apiClient.DELETE('/v1/cv'), 'DELETE');
}

export async function fetchMyJobApplications(
  page = 1,
): Promise<PaginatedResponse<JobApplicationResource>> {
  return fetchV1Json<PaginatedResponse<JobApplicationResource>>('/job-applications', {
    query: { page, per_page: 15 },
  });
}

export async function applyToJobOpening(
  jobOpeningId: number,
  options: { file?: File; cvPath?: string },
): Promise<ApplyJobResponse> {
  const formData = new FormData();
  if (options.file) {
    formData.append('cv', options.file);
  } else if (options.cvPath) {
    formData.append('cv_path', options.cvPath);
  }
  return fetchV1Json<ApplyJobResponse>(`/job-openings/${jobOpeningId}/apply`, {
    method: 'POST',
    body: formData,
  });
}
