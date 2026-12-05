<?php

namespace Database\Factories;

use App\Models\RegulatoryBody;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RegulatoryBody>
 */
class RegulatoryBodyFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $code = strtoupper(fake()->unique()->lexify('REG????'));

        return [
            'code' => $code,
            'name' => fake()->company().' Board',
            'short_name' => $code,
            'seal_image_path' => null,
            'default_exam_title' => 'National Board Examination',
            'primary_color' => '#0b5030',
            'is_active' => true,
        ];
    }
}
