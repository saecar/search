<?php

use App\Models\Company;
use App\Models\User;

test('non-admin user cannot access admin company verify endpoint', function () {
    $user = User::factory()->pelamar()->create();
    $company = Company::factory()->pending()->create();

    $response = $this->actingAs($user, 'sanctum')->postJson("/api/v1/admin/companies/{$company->id}/verify", [
        'status' => Company::STATUS_VERIFIED,
    ]);

    $response->assertForbidden();
});

test('admin can verify a pending company', function () {
    $admin = User::factory()->admin()->create();
    $company = Company::factory()->pending()->create();

    $response = $this->actingAs($admin, 'sanctum')->postJson("/api/v1/admin/companies/{$company->id}/verify", [
        'status' => Company::STATUS_VERIFIED,
    ]);

    $response->assertOk()
        ->assertJsonPath('company.status', Company::STATUS_VERIFIED);

    $this->assertDatabaseHas('companies', [
        'id' => $company->id,
        'status' => Company::STATUS_VERIFIED,
    ]);
});

test('admin can reject a pending company', function () {
    $admin = User::factory()->admin()->create();
    $company = Company::factory()->pending()->create();

    $response = $this->actingAs($admin, 'sanctum')->postJson("/api/v1/admin/companies/{$company->id}/verify", [
        'status' => Company::STATUS_REJECTED,
    ]);

    $response->assertOk()
        ->assertJsonPath('company.status', Company::STATUS_REJECTED);
});
