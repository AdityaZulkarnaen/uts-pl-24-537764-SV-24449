<?php

namespace Database\Factories;

use App\Models\Item;
use App\Models\Loan;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Loan>
 */
class LoanFactory extends Factory
{
    /**
     * Define the model's default state: an active loan of one unit.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'item_id' => Item::factory()->state(['condition' => 'baik', 'quantity' => 10]),
            'user_id' => User::factory(),
            'borrower_name' => fake()->name(),
            'borrower_nim' => fake()->numerify('24/######/SV/#####'),
            'quantity' => 1,
            'due_date' => now()->addDays(3)->toDateString(),
            'returned_at' => null,
        ];
    }

    /**
     * A loan that has already been returned.
     */
    public function returned(): static
    {
        return $this->state(fn () => ['returned_at' => now()]);
    }
}
