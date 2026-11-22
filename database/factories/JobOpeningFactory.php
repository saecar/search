<?php

namespace Database\Factories;

use App\Models\Company;
use App\Models\JobOpening;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<JobOpening>
 */
class JobOpeningFactory extends Factory
{
    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'judul' => fake()->jobTitle(),
            'deskripsi' => fake()->paragraph(),
            'kuota' => fake()->numberBetween(1, 10),
            'skills_dicari' => fake()->randomElements(['PHP', 'Laravel', 'React', 'PostgreSQL', 'Python', 'Docker', 'Figma', 'Git'], 3),
            'aktif' => true,
        ];
    }

    public function nonaktif(): static
    {
        return $this->state(fn (array $attributes) => [
            'aktif' => false,
        ]);
    }
}
