import type { components, paths } from '@/lib/api/schema';

export type ApiPaths = paths;
export type UserResource = components['schemas']['UserResource'];
export type ProfileResource = components['schemas']['ProfileResource'];
export type CompanyResource = components['schemas']['CompanyResource'];
export type JobOpeningResource = components['schemas']['JobOpeningResource'];
export type JobApplicationResource = components['schemas']['JobApplicationResource'];
export type ImportBatchResource = components['schemas']['ImportBatchResource'];
export type CompanyMatchResource = components['schemas']['CompanyMatchResource'];
export type OutreachMessageResource = components['schemas']['OutreachMessageResource'];

export type MeResponse = paths['/v1/me']['get']['responses']['200']['content']['application/json'];
export type LoginResponse = paths['/v1/auth/login']['post']['responses']['200']['content']['application/json'];
export type RegisterResponse = paths['/v1/auth/register']['post']['responses']['201']['content']['application/json'];
export type AuthResponse = LoginResponse | RegisterResponse;
export type CvStatusResponse = paths['/v1/cv/status']['get']['responses']['200']['content']['application/json'];
export type QueueStatusResponse =
  paths['/v1/automation/queue-status']['get']['responses']['200']['content']['application/json'];
export type GoogleStatusResponse =
  paths['/v1/automation/google/status']['get']['responses']['200']['content']['application/json'];
export type ImportPreviewResponse =
  paths['/v1/automation/imports/preview']['post']['responses']['200']['content']['application/json'];

export interface PaginationMeta {
  current_page: number;
  from: number | null;
  last_page: number;
  per_page: number;
  to: number | null;
  total: number;
}

export interface PaginatedResponse<T> {
  data: T[];
  links: {
    first: string | null;
    last: string | null;
    prev: string | null;
    next: string | null;
  };
  meta: PaginationMeta;
}

export interface PublicListQuery {
  q?: string;
  bidang?: string;
  lokasi?: string;
  skill?: string;
  page?: number;
  per_page?: number;
}

export interface AdminCompaniesQuery {
  status?: string;
  source?: string;
  q?: string;
  page?: number;
  per_page?: number;
}

export interface MatchesQuery {
  label?: string;
  is_selected?: boolean;
  page?: number;
  per_page?: number;
}

export interface DraftsQuery {
  status?: string;
  page?: number;
  per_page?: number;
}
