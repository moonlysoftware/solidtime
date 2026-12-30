<?php

declare(strict_types=1);

namespace App\Http\Resources\V1\TaskSet;

use App\Http\Resources\V1\BaseResource;
use App\Models\TaskSet;
use Illuminate\Http\Request;

/**
 * @property TaskSet $resource
 */
class TaskSetResource extends BaseResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, string|bool|int|null|array<int, array{name: string, estimated_time: int|null}>>
     */
    public function toArray(Request $request): array
    {
        return [
            /** ID */
            'id' => $this->resource->id,
            /** Name */
            'name' => $this->resource->name,
            /** Whether new projects use this task set by default */
            'is_default' => $this->resource->is_default,
            /**
             * Tasks in the order of the task set, the estimated time is in seconds
             *
             * @var array<int, array{name: string, estimated_time: int|null}>
             */
            'tasks' => $this->resource->tasks,
            /** When the task set was created */
            'created_at' => $this->formatDateTime($this->resource->created_at),
            /** When the task set was last updated */
            'updated_at' => $this->formatDateTime($this->resource->updated_at),
        ];
    }
}
