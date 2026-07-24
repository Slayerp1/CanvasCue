<?php

namespace Database\Factories;

use App\Models\Canvas;
use App\Models\CanvasReminder;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CanvasReminder>
 */
class CanvasReminderFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'canvas_id' => Canvas::factory(),
            'email' => $this->faker->safeEmail(),
            'send_at' => now()->addDay(),
            'created_by_user_id' => User::factory(),
        ];
    }
}
