<?php

declare(strict_types=1);

namespace App\Service;

use App\Models\Organization;
use App\Models\Project;
use App\Models\Task;
use App\Models\TaskSet;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class TaskSetService
{
    /**
     * Saves the task set. If it is the default task set, it replaces the previous default of the organization.
     */
    public function save(TaskSet $taskSet): void
    {
        DB::transaction(function () use ($taskSet): void {
            if ($taskSet->is_default) {
                // Lock, so that two simultaneous changes can not both become the default
                Organization::query()->whereKey($taskSet->organization_id)->lockForUpdate()->first();
                TaskSet::query()
                    ->where('organization_id', $taskSet->organization_id)
                    ->where('is_default', true)
                    ->whereKeyNot($taskSet->getKey())
                    ->update(['is_default' => false]);
            }
            $taskSet->save();
        });
    }

    /**
     * Copies the tasks of the task set to the project.
     * Tasks with a name that the project already has (active or done) are skipped.
     *
     * @return Collection<int, Task> The created tasks
     */
    public function addToProject(TaskSet $taskSet, Project $project): Collection
    {
        return DB::transaction(function () use ($taskSet, $project): Collection {
            // Lock, so that simultaneous requests do not create the same tasks twice
            Project::query()->whereKey($project->getKey())->lockForUpdate()->first();

            $existingNames = $project->tasks()->pluck('name')->all();
            /** @var Collection<int, Task> $tasks */
            $tasks = new Collection;
            foreach ($taskSet->tasks as $values) {
                if (in_array($values['name'], $existingNames, true)) {
                    continue;
                }
                $task = new Task;
                $task->name = $values['name'];
                $task->estimated_time = $values['estimated_time'];
                $task->project()->associate($project);
                $task->organization()->associate($project->organization);
                $task->save();
                $tasks->push($task);
            }

            return $tasks;
        });
    }
}
