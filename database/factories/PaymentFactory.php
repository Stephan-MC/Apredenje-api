<?php

namespace Database\Factories;

use App\Models\Enrollment;
use App\Models\Payment;
use App\Models\Staff;
use App\Models\Trainee;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Payment>
 */
class PaymentFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $enrollment = Enrollment::factory();

        return [
            'payable_type' => (new Enrollment)->getMorphClass(),
            'payable_id' => $enrollment,
            'registrar_id' => Staff::factory(),
            'amount' => fake()->randomElement([100, 150, 200, 250, 350, 500]),
        ];
    }

    /**
     * Attach the payment to a specific enrollment.
     */
    public function forEnrollment(Enrollment $enrollment): static
    {
        return $this->state(fn (array $attributes): array => [
            'payable_type' => $enrollment->getMorphClass(),
            'payable_id' => $enrollment->id,
        ]);
    }

    /**
     * Attach the payment directly to a trainee (for account registration fees).
     */
    public function forTrainee(?Trainee $trainee = null): static
    {
        return $this->state(fn (array $attributes): array => [
            'payable_type' => 'trainee',
            'payable_id' => $trainee?->id ?? Trainee::factory(),
        ]);
    }

    /**
     * Indicate that the payment has no assigned registrar.
     */
    public function withoutRegistrar(): static
    {
        return $this->state(fn (array $attributes): array => [
            'registrar_id' => null,
        ]);
    }
}
