<?php

use App\Jobs\ImportCompaniesJob;
use App\Models\Company;
use App\Models\ImportBatch;
use App\Models\OutreachMessage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    Config::set('automation.whitelist', ['whitelist1@example.com', 'whitelist2@example.com']);
});

test('non-whitelisted user cannot access import endpoints', function () {
    $regularUser = User::factory()->create(['email' => 'regular@example.com']);

    $response = $this->actingAs($regularUser, 'sanctum')
        ->postJson('/api/v1/automation/imports/preview', []);

    $response->assertStatus(403);
});

test('whitelisted user can preview csv import with summary and duplicate detection', function () {
    $whitelistUser = User::factory()->create(['email' => 'whitelist1@example.com']);

    // Create existing company in database with outreach
    $existingCompany = Company::factory()->create([
        'nama' => 'PT Sudah Ada',
        'email' => 'ada@perusahaan.com',
        'status' => Company::STATUS_VERIFIED,
    ]);

    OutreachMessage::create([
        'company_id' => $existingCompany->id,
        'user_id' => $whitelistUser->id,
        'subject' => 'Sudah dikirim',
        'body' => 'Isi pesan',
        'status' => OutreachMessage::STATUS_SENT,
    ]);

    // CSV content:
    // 1 valid row (PT Baru)
    // 1 duplicate row with existing outreach company (ada@perusahaan.com)
    // 1 duplicate row inside file (PT Baru 2 duplicate)
    // 1 invalid row (missing email)
    $csvContent = implode("\n", [
        'nama_pt,email,bidang,deskripsi',
        'PT Baru Satu,baru1@perusahaan.com,Software,Pengembang aplikasi',
        'PT Sudah Ada,ada@perusahaan.com,Hardware,Perangkat keras',
        'PT Baru Dua,baru2@perusahaan.com,Konsultan,IT Consult',
        'PT Baru Dua Duplicate,baru2@perusahaan.com,Konsultan,IT Consult Duplicate',
        'PT Rusak,,Design,Desain grafis',
    ]);

    $file = UploadedFile::fake()->createWithContent('import.csv', $csvContent);

    $response = $this->actingAs($whitelistUser, 'sanctum')
        ->postJson('/api/v1/automation/imports/preview', [
            'file' => $file,
        ]);

    $response->assertStatus(200)
        ->assertJsonPath('summary.total', 5)
        ->assertJsonPath('summary.valid', 2)
        ->assertJsonPath('summary.duplicate', 2)
        ->assertJsonPath('summary.invalid', 1);
});

test('whitelisted user can upload import file and dispatch background job', function () {
    Queue::fake();
    Storage::fake('local');

    $whitelistUser = User::factory()->create(['email' => 'whitelist1@example.com']);

    $csvContent = "nama_pt,email,bidang\nPT Satu,satu@pt.com,IT\nPT Dua,dua@pt.com,Finance";
    $file = UploadedFile::fake()->createWithContent('data_pt.csv', $csvContent);

    $response = $this->actingAs($whitelistUser, 'sanctum')
        ->postJson('/api/v1/automation/imports', [
            'file' => $file,
        ]);

    $response->assertStatus(202)
        ->assertJsonPath('data.status', 'processing')
        ->assertJsonPath('data.filename', 'data_pt.csv');

    Queue::assertPushed(ImportCompaniesJob::class);

    $this->assertDatabaseHas('import_batches', [
        'user_id' => $whitelistUser->id,
        'filename' => 'data_pt.csv',
        'status' => 'processing',
    ]);
});

test('import companies job persists valid companies in chunks and normalizes emails', function () {
    Storage::fake('local');

    $whitelistUser = User::factory()->create(['email' => 'whitelist1@example.com']);

    $csvContent = implode("\n", [
        'nama_pt,email,bidang,alamat,website',
        'PT Inovasi Digital,   INFO@INOVASI.COM  ,Software,Jakarta,https://inovasi.com',
        'PT Kreatif Solusi,kreatif@solusi.com,Multimedia,Bandung,https://kreatif.com',
    ]);

    $path = 'imports/test_batch.csv';
    Storage::disk('local')->put($path, $csvContent);

    $batch = ImportBatch::create([
        'user_id' => $whitelistUser->id,
        'filename' => 'test_batch.csv',
        'status' => ImportBatch::STATUS_PROCESSING,
    ]);

    $job = new ImportCompaniesJob($batch->id, $path);
    app()->call([$job, 'handle']);

    $batch->refresh();

    expect($batch->status)->toBe(ImportBatch::STATUS_COMPLETED)
        ->and($batch->total)->toBe(2)
        ->and($batch->valid)->toBe(2);

    $this->assertDatabaseHas('companies', [
        'nama' => 'PT Inovasi Digital',
        'email' => 'info@inovasi.com',
        'source' => Company::SOURCE_IMPORT,
        'status' => Company::STATUS_VERIFIED,
    ]);

    $this->assertDatabaseHas('companies', [
        'nama' => 'PT Kreatif Solusi',
        'email' => 'kreatif@solusi.com',
    ]);
});
