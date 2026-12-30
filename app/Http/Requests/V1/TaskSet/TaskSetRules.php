<?php

declare(strict_types=1);

namespace App\Http\Requests\V1\TaskSet;

use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Shared validation rules for creating and updating task sets.
 */
trait TaskSetRules
{
    /**
     * @return array<string, array<string|ValidationRule>>
     */
    protected function taskSetRules(): array
    {
        return [
            // Whether new projects use this task set by default, replaces the previous default task set
            'is_default' => [
                'required',
                'boolean',
            ],
            // All tasks of the task set in the wanted order
            'tasks' => [
                'required',
                'array',
                'list',
                'min:1',
                'max:100',
            ],
            'tasks.*.name' => [
                'required',
                'string',
                'min:1',
                'max:255',
                'distinct:strict',
            ],
            // Estimated time in seconds
            'tasks.*.estimated_time' => [
                'nullable',
                'integer',
                'min:0',
                'max:2147483647',
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'tasks.required' => __('validation.task_set_needs_task'),
            'tasks.*.name.required' => __('validation.task_set_task_name_required'),
            'tasks.*.name.distinct' => __('validation.task_set_task_name_already_exists'),
        ];
    }

    public function getName(): string
    {
        return (string) $this->input('name');
    }

    public function getIsDefault(): bool
    {
        return $this->boolean('is_default');
    }

    /**
     * @return array<int, array{name: string, estimated_time: int|null}>
     */
    public function getTasks(bool $withEstimatedTime): array
    {
        /** @var array<int, array{name: string, estimated_time?: int|string|null}> $tasks */
        $tasks = $this->validated('tasks');

        return array_map(static function (array $task) use ($withEstimatedTime): array {
            $estimatedTime = $withEstimatedTime ? (int) ($task['estimated_time'] ?? 0) : 0;

            return [
                'name' => $task['name'],
                'estimated_time' => $estimatedTime === 0 ? null : $estimatedTime,
            ];
        }, $tasks);
    }
}
