<?php

namespace Database\Factories;

use App\Models\Cmember;
use App\Models\Licensee;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Cmember>
 */
class CmemberFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'role' => Cmember::ROLE_OTM,
            'licensee_id' => Licensee::factory(),
        ];
    }
}
