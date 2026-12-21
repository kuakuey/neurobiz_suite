<?php

namespace Database\Factories;

use App\Models\NeuroPassEntry;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<NeuroPassEntry>
 */
class NeuroPassEntryFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->company().' Ads',
            'tool' => 'other',
            'category' => 'Productividad',
            'status' => 'activo',
            'url' => 'https://example.com/login',
            'username' => fake()->unique()->safeEmail(),
            'password' => 'secret-'.fake()->bothify('??##??'),
            'notes' => 'Cuenta compartida del equipo.',
            'created_by' => User::factory(),
        ];
    }
}
