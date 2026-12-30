<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Organization;
use App\Models\TaskSet;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TaskSet>
 */
class TaskSetFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => $this->faker->unique()->company(),
            'is_default' => false,
            'tasks' => [
                ['name' => 'Design', 'estimated_time' => null],
                ['name' => 'Testing', 'estimated_time' => 3600],
            ],
            'organization_id' => Organization::factory(),
        ];
    }

    public function forOrganization(Organization $organization): self
    {
        return $this->state(function (array $attributes) use ($organization): array {
            return [
                'organization_id' => $organization->getKey(),
            ];
        });
    }

    public function isDefault(): self
    {
        return $this->state(function (array $attributes): array {
            return [
                'is_default' => true,
            ];
        });
    }

    public function withTasks(string ...$names): self
    {
        return $this->state(function (array $attributes) use ($names): array {
            return [
                'tasks' => array_map(static fn (string $name): array => ['name' => $name, 'estimated_time' => null], array_values($names)),
            ];
        });
    }
}
