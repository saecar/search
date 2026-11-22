<?php

namespace App\Services\Ai\Contracts;

interface AiProvider
{
    /**
     * Scan CV PDF and extract profile data.
     *
     * @return array{nama: string, jurusan: string, skills: array<string>, ringkasan: string, provider: string, model: string, tokens?: int}
     */
    public function scanCv(string $pdfPath): array;

    /**
     * Evaluate suitability of companies for candidate profile.
     *
     * @param  array{nama?: string, jurusan?: string, skills: array<string>, ringkasan?: string}  $profile
     * @param  array<int, array{id: int, nama_pt: string, bidang?: string, deskripsi?: string}>  $companies
     * @return array<int, array{id: int, skor: int, label: string, alasan: string, provider: string, model: string}>
     */
    public function matchCompanies(array $profile, array $companies): array;

    /**
     * Generate personalized outreach draft for a company.
     *
     * @param  array{nama?: string, jurusan?: string, skills: array<string>, ringkasan?: string}  $profile
     * @param  array{id: int, nama_pt: string, bidang?: string, deskripsi?: string, catatan_revisi?: string}  $company
     * @return array{subjek: string, isi: string, provider: string, model: string}
     */
    public function generateDraft(array $profile, array $company): array;

    public function getName(): string;

    public function getModel(): string;
}
