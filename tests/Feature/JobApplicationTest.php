<?php

use App\Models\Company;
use App\Models\JobApplication;
use App\Models\JobOpening;
use App\Models\Profile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

test('public can view active job openings with search and filter', function () {
    $verifiedCompany = Company::factory()->create([
        'nama' => 'PT Teknologi Unggul',
        'bidang' => 'Teknologi Informasi',
        'status' => Company::STATUS_VERIFIED,
    ]);

    $rejectedCompany = Company::factory()->create([
        'status' => Company::STATUS_REJECTED,
    ]);

    JobOpening::create([
        'company_id' => $verifiedCompany->id,
        'judul' => 'Backend Laravel Intern',
        'deskripsi' => 'Dicari mahasiswa PKL untuk tim backend',
        'kuota' => 2,
        'skills_dicari' => ['Laravel', 'PHP', 'PostgreSQL'],
        'aktif' => true,
    ]);

    JobOpening::create([
        'company_id' => $rejectedCompany->id,
        'judul' => 'Frontend Intern Unverified',
        'kuota' => 1,
        'skills_dicari' => ['React'],
        'aktif' => true,
    ]);

    $response = $this->getJson('/api/v1/job-openings?q=Backend');

    $response->assertStatus(200)
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.judul', 'Backend Laravel Intern');
});

test('pelamar can apply to active job opening with uploaded cv', function () {
    Storage::fake('local');

    $pelamar = User::factory()->create(['role' => User::ROLE_PELAMAR]);

    $company = Company::factory()->create(['status' => Company::STATUS_VERIFIED]);
    $opening = JobOpening::create([
        'company_id' => $company->id,
        'judul' => 'Web Developer PKL',
        'kuota' => 3,
        'skills_dicari' => ['PHP'],
        'aktif' => true,
    ]);

    $cvFile = UploadedFile::fake()->create('lamaran_cv.pdf', 400, 'application/pdf');

    $response = $this->actingAs($pelamar, 'sanctum')
        ->postJson("/api/v1/job-openings/{$opening->id}/apply", [
            'cv' => $cvFile,
        ]);

    $response->assertStatus(201)
        ->assertJsonPath('message', 'Lamaran berhasil dikirim.')
        ->assertJsonPath('data.status', 'pending');

    $this->assertDatabaseHas('job_applications', [
        'user_id' => $pelamar->id,
        'job_opening_id' => $opening->id,
        'status' => 'pending',
    ]);
});

test('pelamar can apply using cv from profile', function () {
    $pelamar = User::factory()->create(['role' => User::ROLE_PELAMAR]);
    Profile::create([
        'user_id' => $pelamar->id,
        'cv_path' => 'cv/existing_cv.pdf',
    ]);

    $company = Company::factory()->create(['status' => Company::STATUS_VERIFIED]);
    $opening = JobOpening::create([
        'company_id' => $company->id,
        'judul' => 'Mobile Developer PKL',
        'kuota' => 2,
        'skills_dicari' => ['Flutter'],
        'aktif' => true,
    ]);

    $response = $this->actingAs($pelamar, 'sanctum')
        ->postJson("/api/v1/job-openings/{$opening->id}/apply");

    $response->assertStatus(201)
        ->assertJsonPath('data.cv_path', 'cv/existing_cv.pdf');
});

test('pelamar cannot apply twice to the same job opening', function () {
    $pelamar = User::factory()->create(['role' => User::ROLE_PELAMAR]);
    $company = Company::factory()->create(['status' => Company::STATUS_VERIFIED]);
    $opening = JobOpening::create([
        'company_id' => $company->id,
        'judul' => 'QA Intern',
        'kuota' => 1,
        'skills_dicari' => ['Pest'],
        'aktif' => true,
    ]);

    JobApplication::create([
        'user_id' => $pelamar->id,
        'job_opening_id' => $opening->id,
        'cv_path' => 'cv/my_cv.pdf',
        'status' => 'pending',
    ]);

    $response = $this->actingAs($pelamar, 'sanctum')
        ->postJson("/api/v1/job-openings/{$opening->id}/apply", [
            'cv_path' => 'cv/my_cv.pdf',
        ]);

    $response->assertStatus(409)
        ->assertJsonPath('message', 'Anda sudah melamar ke lowongan ini sebelumnya.');
});

test('company owner can view applications for their openings', function () {
    $companyOwner = User::factory()->create(['role' => User::ROLE_PERUSAHAAN]);
    $company = Company::factory()->create([
        'owner_user_id' => $companyOwner->id,
        'status' => Company::STATUS_VERIFIED,
    ]);

    $opening = JobOpening::create([
        'company_id' => $company->id,
        'judul' => 'Data Analyst Intern',
        'kuota' => 2,
        'skills_dicari' => ['Python'],
        'aktif' => true,
    ]);

    $applicant = User::factory()->create(['role' => User::ROLE_PELAMAR]);
    JobApplication::create([
        'user_id' => $applicant->id,
        'job_opening_id' => $opening->id,
        'cv_path' => 'cv/applicant_cv.pdf',
        'status' => 'pending',
    ]);

    $response = $this->actingAs($companyOwner, 'sanctum')
        ->getJson('/api/v1/job-applications');

    $response->assertStatus(200)
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.job_opening_id', $opening->id);
});

test('job application responses do not expose company email in nested company relation', function () {
    $pelamar = User::factory()->pelamar()->create();
    $company = Company::factory()->verified()->create([
        'email' => 'hidden-hr@company.com',
    ]);
    $opening = JobOpening::factory()->create([
        'company_id' => $company->id,
        'aktif' => true,
    ]);

    $applyResponse = $this->actingAs($pelamar, 'sanctum')
        ->postJson("/api/v1/job-openings/{$opening->id}/apply", [
            'cv_path' => 'cv/pelamar.pdf',
        ]);

    $applyResponse->assertCreated();
    expect(array_key_exists('email', $applyResponse->json('data.job_opening.company')))->toBeFalse()
        ->and((string) $applyResponse->getContent())->not->toContain('hidden-hr@company.com');

    $listResponse = $this->actingAs($pelamar, 'sanctum')
        ->getJson('/api/v1/job-applications');

    $listResponse->assertOk();
    expect(array_key_exists('email', $listResponse->json('data.0.job_opening.company')))->toBeFalse()
        ->and((string) $listResponse->getContent())->not->toContain('hidden-hr@company.com');
});
