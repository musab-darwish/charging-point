<?php

namespace Database\Factories;

use App\Models\Expense;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Expense>
 */
class ExpenseFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'category' => 'power',
            'amount' => '10.00',
            'spent_on' => today(),
            'form_token' => (string) Str::uuid(),
            'user_id' => User::factory(),
        ];
    }
}
