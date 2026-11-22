<?php

use App\Models\Company;
use App\Models\User;

test('pelamar cannot access company portal endpoints', function () {
    $pelamar = User::factory()->pelamar()->create();

    $response = $this->actingAs($pelamar, 'sanctum')->getJson('/api/v1/company/profile');

    $response->assertForbidden();
});

test('perusahaan can view and update their profile', function () {
    $perusahaan = User::factory()->perusahaan()->create();
    $company = Company::factory()->create([
        'owner_user_id' => $perusahaan->id,
        'nama' => 'Nama Awal',
        'email' => $perusahaan->email,
    ]);

    $getResponse = $this->actingAs($perusahaan, 'sanctum')->getJson('/api/v1/company/profile');
    $getResponse->assertOk()
        ->assertJsonPath('company.nama', 'Nama Awal');

    $updateResponse = $this->actingAs($perusahaan, 'sanctum')->putJson('/api/v1/company/profile', [
        'nama' => 'PT Inovasi Baru',
        'email' => 'contact@inovasibaru.com',
        'bidang' => 'Artificial Intelligence',
        'deskripsi' => 'Perusahaan riset AI dan data',
        'alamat' => 'Yogyakarta',
        'website' => 'https://inovasibaru.com',
    ]);

    $updateResponse->assertOk()
        ->assertJsonPath('company.nama', 'PT Inovasi Baru');

    $this->assertDatabaseHas('companies', [
        'id' => $company->id,
        'nama' => 'PT Inovasi Baru',
        'bidang' => 'Artificial Intelligence',
    ]);
});

test('perusahaan can create, update, list, and delete job openings', function () {
    $perusahaan = User::factory()->perusahaan()->create();
    $company = Company::factory()->create(['owner_user_id' => $perusahaan->id]);

    // Create
    $createResponse = $this->actingAs($perusahaan, 'sanctum')->postJson('/api/v1/company/job-openings', [
        'judul' => 'Backend Developer Intern',
        'deskripsi' => 'Membantu pengembangan REST API Laravel',
        'kuota' => 2,
        'skills_dicari' => ['PHP', 'Laravel', 'PostgreSQL'],
        'aktif' => true,
    ]);

    $createResponse->assertCreated()
        ->assertJsonPath('job_opening.judul', 'Backend Developer Intern');

    $openingId = $createResponse->json('job_opening.id');

    // List
    $listResponse = $this->actingAs($perusahaan, 'sanctum')->getJson('/api/v1/company/job-openings');
    $listResponse->assertOk()
        ->assertJsonCount(1, 'data');

    // Update
    $updateResponse = $this->actingAs($perusahaan, 'sanctum')->putJson("/api/v1/company/job-openings/{$openingId}", [
        'kuota' => 3,
    ]);
    $updateResponse->assertOk()
        ->assertJsonPath('job_opening.kuota', 3);

    // Delete
    $deleteResponse = $this->actingAs($perusahaan, 'sanctum')->deleteJson("/api/v1/company/job-openings/{$openingId}");
    $deleteResponse->assertOk();

    $this->assertDatabaseMissing('job_openings', ['id' => $openingId]);
});
