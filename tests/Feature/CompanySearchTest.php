<?php

use App\Models\Company;
use App\Models\JobOpening;

test('public search only returns verified companies', function () {
    $verified = Company::factory()->verified()->create(['nama' => 'PT Teknologi Sukses']);
    $pending = Company::factory()->pending()->create(['nama' => 'PT Teknologi Baru']);
    $rejected = Company::factory()->rejected()->create(['nama' => 'PT Teknologi Gagal']);

    $response = $this->getJson('/api/v1/companies');

    $response->assertOk();
    $ids = collect($response->json('data'))->pluck('id');

    expect($ids)->toContain($verified->id)
        ->not->toContain($pending->id)
        ->not->toContain($rejected->id);
});

test('can search companies by keyword using trigram ILIKE', function () {
    Company::factory()->verified()->create([
        'nama' => 'PT Solusi Finansial Digital',
        'bidang' => 'Fintech',
    ]);
    Company::factory()->verified()->create([
        'nama' => 'CV Kreatif Nusantara',
        'bidang' => 'Desain Grafis',
    ]);

    $response = $this->getJson('/api/v1/companies?q=Finansial');

    $response->assertOk();
    expect($response->json('data'))->toHaveCount(1)
        ->and($response->json('data.0.nama'))->toBe('PT Solusi Finansial Digital');
});

test('can filter companies by bidang and lokasi', function () {
    Company::factory()->verified()->create([
        'nama' => 'PT Cyber Bandung',
        'bidang' => 'Keamanan Siber',
        'alamat' => 'Jl. Dago No. 10, Bandung',
    ]);
    Company::factory()->verified()->create([
        'nama' => 'PT Cyber Jakarta',
        'bidang' => 'Keamanan Siber',
        'alamat' => 'Jl. Sudirman No. 20, Jakarta',
    ]);

    $response = $this->getJson('/api/v1/companies?bidang=Keamanan&lokasi=Bandung');

    $response->assertOk();
    expect($response->json('data'))->toHaveCount(1)
        ->and($response->json('data.0.nama'))->toBe('PT Cyber Bandung');
});

test('can filter companies by required skill in job openings', function () {
    $company1 = Company::factory()->verified()->create(['nama' => 'PT React Master']);
    JobOpening::factory()->create([
        'company_id' => $company1->id,
        'skills_dicari' => ['React', 'TypeScript', 'Tailwind'],
        'aktif' => true,
    ]);

    $company2 = Company::factory()->verified()->create(['nama' => 'PT Python Dev']);
    JobOpening::factory()->create([
        'company_id' => $company2->id,
        'skills_dicari' => ['Python', 'Django'],
        'aktif' => true,
    ]);

    $response = $this->getJson('/api/v1/companies?skill=React');

    $response->assertOk();
    expect($response->json('data'))->toHaveCount(1)
        ->and($response->json('data.0.nama'))->toBe('PT React Master');
});

test('unverified company detail returns 404 for public users', function () {
    $pending = Company::factory()->pending()->create();

    $response = $this->getJson("/api/v1/companies/{$pending->id}");

    $response->assertNotFound();
});
