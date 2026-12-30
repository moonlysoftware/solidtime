<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\V1\TaskSet\TaskSetIndexRequest;
use App\Http\Requests\V1\TaskSet\TaskSetStoreRequest;
use App\Http\Requests\V1\TaskSet\TaskSetUpdateRequest;
use App\Http\Resources\V1\Task\TaskCollection;
use App\Http\Resources\V1\TaskSet\TaskSetCollection;
use App\Http\Resources\V1\TaskSet\TaskSetResource;
use App\Models\Organization;
use App\Models\Project;
use App\Models\TaskSet;
use App\Service\TaskSetService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;

class TaskSetController extends Controller
{
    protected function checkPermission(Organization $organization, string $permission, ?TaskSet $taskSet = null): void
    {
        parent::checkPermission($organization, $permission);
        if ($taskSet !== null && $taskSet->organization_id !== $organization->getKey()) {
            throw new AuthorizationException('Task set does not belong to organization');
        }
    }

    /**
     * Get task sets
     *
     * @operationId getTaskSets
     *
     * @throws AuthorizationException
     */
    public function index(Organization $organization, TaskSetIndexRequest $request): TaskSetCollection
    {
        $this->checkPermission($organization, 'tasks:create:all');

        $taskSets = TaskSet::query()
            ->whereBelongsTo($organization, 'organization')
            ->orderBy('name')
            ->orderBy('id')
            ->paginate(config('app.pagination_per_page_default'));

        return new TaskSetCollection($taskSets);
    }

    /**
     * Create task set
     *
     * @operationId createTaskSet
     *
     * @throws AuthorizationException
     */
    public function store(Organization $organization, TaskSetStoreRequest $request, TaskSetService $taskSetService): TaskSetResource
    {
        $this->checkPermission($organization, 'organizations:update');

        $taskSet = new TaskSet;
        $taskSet->name = $request->getName();
        $taskSet->is_default = $request->getIsDefault();
        $taskSet->tasks = $request->getTasks($this->canAccessPremiumFeatures($organization));
        $taskSet->organization()->associate($organization);
        $taskSetService->save($taskSet);

        return new TaskSetResource($taskSet);
    }

    /**
     * Update task set
     *
     * Does not change tasks that were already added to projects.
     *
     * @operationId updateTaskSet
     *
     * @throws AuthorizationException
     */
    public function update(Organization $organization, TaskSet $taskSet, TaskSetUpdateRequest $request, TaskSetService $taskSetService): TaskSetResource
    {
        $this->checkPermission($organization, 'organizations:update', $taskSet);

        $taskSet->name = $request->getName();
        $taskSet->is_default = $request->getIsDefault();
        $taskSet->tasks = $request->getTasks($this->canAccessPremiumFeatures($organization));
        $taskSetService->save($taskSet);

        return new TaskSetResource($taskSet);
    }

    /**
     * Delete task set
     *
     * Does not change tasks that were already added to projects.
     *
     * @operationId deleteTaskSet
     *
     * @throws AuthorizationException
     */
    public function destroy(Organization $organization, TaskSet $taskSet): JsonResponse
    {
        $this->checkPermission($organization, 'organizations:update', $taskSet);

        $taskSet->delete();

        return response()->json(null, 204);
    }

    /**
     * Add tasks of task set to project
     *
     * Skips tasks with a name that the project already has. Returns the created tasks.
     *
     * @operationId addTaskSetToProject
     *
     * @throws AuthorizationException
     */
    public function addToProject(Organization $organization, Project $project, TaskSet $taskSet, TaskSetService $taskSetService): TaskCollection
    {
        $this->checkPermission($organization, 'tasks:create:all', $taskSet);
        if ($project->organization_id !== $organization->getKey()) {
            throw new AuthorizationException('Project does not belong to organization');
        }

        return new TaskCollection($taskSetService->addToProject($taskSet, $project));
    }
}
