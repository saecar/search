<?php

use App\Models\Company;
use App\Models\ImportBatch;
use App\Models\User;
use App\Services\CompanyImportService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Config::set('automation.whitelist', ['dev1@example.com', 'dev2@example.com']);
    Storage::fake('local');
});

test('cv upload rejects spoofed non-pdf file disguised with pdf extension', function () {
    $pelamar = User::factory()->create([
        'role' => 'pelamar',
        'email' => 'pelamar@example.com',
        'email_verified_at' => now(),
    ]);

    // Spoofed file: plain text pretending to be PDF
    $fakePdf = UploadedFile::fake()->createWithContent(
        'malicious.pdf',
        '<?php echo "I am a malicious script disguised as PDF"; ?>'
    );

    $response = $this->actingAs($pelamar)->postJson('/api/v1/cv/scan', [
        'cv' => $fakePdf,
        'consent' => true,
    ]);

    $response->assertStatus(422)
        ->assertJsonValidationErrors(['cv']);
});

test('cv upload accepts genuine pdf with magic bytes header', function () {
    Queue::fake();

    $pelamar = User::factory()->create([
        'role' => 'pelamar',
        'email' => 'pelamar.genuine@example.com',
        'email_verified_at' => now(),
    ]);

    // Genuine PDF header "%PDF-1.5"
    $validPdfContent = "%PDF-1.5\n%Valid minimal PDF content for unit test\n%%EOF";
    $genuinePdf = UploadedFile::fake()->createWithContent('resume.pdf', $validPdfContent);

    $response = $this->actingAs($pelamar)->postJson('/api/v1/cv/scan', [
        'cv' => $genuinePdf,
        'consent' => true,
    ]);

    $response->assertStatus(202)
        ->assertJsonFragment(['status' => 'pending']);
});

test('import preview rejects spreadsheet exceeding 500 rows', function () {
    $whitelistUser = User::factory()->create([
        'email' => 'dev1@example.com',
        'email_verified_at' => now(),
    ]);

    // Build CSV with 505 rows (1 header + 504 data rows)
    $csvContent = "Nama PT,Email,Bidang\n";
    for ($i = 1; $i <= 505; $i++) {
        $csvContent .= "PT Perusahaan {$i},pt{$i}@example.com,IT\n";
    }

    $file = UploadedFile::fake()->createWithContent('huge_companies.csv', $csvContent);

    $response = $this->actingAs($whitelistUser)->postJson('/api/v1/automation/imports/preview', [
        'file' => $file,
    ]);

    $response->assertStatus(422)
        ->assertJsonValidationErrors(['file']);
});

test('import store rejects spreadsheet exceeding 500 rows', function () {
    Queue::fake();

    $whitelistUser = User::factory()->create([
        'email' => 'dev1@example.com',
        'email_verified_at' => now(),
    ]);

    $csvContent = "Nama PT,Email,Bidang\n";
    for ($i = 1; $i <= 505; $i++) {
        $csvContent .= "PT Perusahaan {$i},pt{$i}@example.com,IT\n";
    }

    $file = UploadedFile::fake()->createWithContent('huge_companies.csv', $csvContent);

    $response = $this->actingAs($whitelistUser)->postJson('/api/v1/automation/imports', [
        'file' => $file,
    ]);

    $response->assertStatus(422)
        ->assertJsonFragment(['message' => 'Jumlah baris data (505) melebihi batas maksimal 500 baris per upload.']);
});

test('import neutralizes formula injection and strips control characters', function () {
    $whitelistUser = User::factory()->create([
        'email' => 'dev1@example.com',
        'email_verified_at' => now(),
    ]);

    $service = app(CompanyImportService::class);

    // Test sanitizeCellValue method directly
    $formulaCell = "=cmd|'/C calc'!A0";
    expect($service->sanitizeCellValue($formulaCell))->toBe("'=cmd|'/C calc'!A0");

    $plusFormula = '+1+1';
    expect($service->sanitizeCellValue($plusFormula))->toBe("'+1+1");

    $minusFormula = '-2+5';
    expect($service->sanitizeCellValue($minusFormula))->toBe("'-2+5");

    $atFormula = '@SUM(A1:A10)';
    expect($service->sanitizeCellValue($atFormula))->toBe("'@SUM(A1:A10)");

    // Control characters stripped
    $dirtyStr = "PT\x00 Maju\x07 Bersama\x1F";
    expect($service->sanitizeCellValue($dirtyStr))->toBe('PT Maju Bersama');

    // Normal values untouched
    expect($service->sanitizeCellValue('PT Normal Jaya'))->toBe('PT Normal Jaya');

    // Test actual import process with malicious formula and control chars in company name
    $csvContent = "Nama PT,Email,Bidang,Deskripsi\n";
    $csvContent .= "=cmd|'/C calc'!A0,target@company.com,IT\x00,\x07Deskripsi aman\n";

    $file = UploadedFile::fake()->createWithContent('sanitize_test.csv', $csvContent);
    $path = $file->store('imports', 'local');

    $batch = ImportBatch::create([
        'user_id' => $whitelistUser->id,
        'filename' => 'sanitize_test.csv',
        'status' => ImportBatch::STATUS_PROCESSING,
    ]);

    $result = $service->process($batch, Storage::disk('local')->path($path));

    expect($result['valid'])->toBe(1);

    $company = Company::where('email', 'target@company.com')->first();
    expect($company)->not->toBeNull();
    // Formula neutralized with leading quote
    expect($company->nama)->toBe("'=cmd|'/C calc'!A0");
    // Control character stripped
    expect($company->bidang)->toBe('IT');
    expect($company->deskripsi)->toBe('Deskripsi aman');
});
