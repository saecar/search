<?php

namespace Database\Factories;

use App\Models\Company;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Company>
 */
class CompanyFactory extends Factory
{
    public function definition(): array
    {
        return [
            'nama' => fake()->company(),
            'email' => fake()->unique()->companyEmail(),
            'bidang' => fake()->randomElement(['Teknologi Informasi', 'Keuangan', 'Pemasaran Digital', 'Desain Grafis', 'Manufaktur']),
            'deskripsi' => fake()->paragraph(),
            'alamat' => fake()->address(),
            'website' => fake()->url(),
            'source' => Company::SOURCE_PORTAL,
            'status' => Company::STATUS_VERIFIED,
            'owner_user_id' => null,
        ];
    }

    public function pending(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => Company::STATUS_PENDING,
        ]);
    }

    public function verified(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => Company::STATUS_VERIFIED,
        ]);
    }

    public function rejected(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => Company::STATUS_REJECTED,
        ]);
    }

    public function excel(): static
    {
        return $this->state(fn (array $attributes) => [
            'source' => Company::SOURCE_EXCEL,
        ]);
    }
}
