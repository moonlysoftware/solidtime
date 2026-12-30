<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\Api\EntityStillInUseApiException;
use App\Http\Requests\V1\Project\ProjectIndexRequest;
use App\Http\Requests\V1\Project\ProjectStoreRequest;
use App\Http\Requests\V1\Project\ProjectUpdateRequest;
use App\Http\Resources\V1\Project\ProjectCollection;
use App\Http\Resources\V1\Project\ProjectResource;
use App\Models\Organization;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\Task;
use App\Models\TaskSet;
use App\Models\TimeEntry;
use App\Service\BillableRateService;
use App\Service\ProjectBillableRateHistoryService;
use App\Service\TaskSetService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class ProjectController extends Controller
{
    protected function checkPermission(Organization $organization, string $permission, ?Project $project = null): void
    {
        parent::checkPermission($organization, $permission);
        if ($project !== null && $project->organization_id !== $organization->id) {
            throw new AuthorizationException('Project does not belong to organization');
        }
    }

    /**
     * Get projects visible to the current user
     *
     * @throws AuthorizationException
     *
     * @operationId getProjects
     */
    public function index(Organization $organization, ProjectIndexRequest $request, BillableRateService $billableRateService): ProjectCollection
    {
        $this->checkPermission($organization, 'projects:view');
        $canViewAllProjects = $this->hasPermission($organization, 'projects:view:all');
        $user = $this->user();

        $projectsQuery = Project::query()
            ->whereBelongsTo($organization, 'organization');

        if (! $canViewAllProjects) {
            $projectsQuery->visibleByEmployee($user);
        }
        $filterArchived = $request->getFilterArchived();
        if ($filterArchived === 'true') {
            $projectsQuery->whereNotNull('archived_at');
        } elseif ($filterArchived === 'false') {
            $projectsQuery->whereNull('archived_at');
        }

        $projects = $projectsQuery
            ->with('billableRateHistories')
            ->orderBy('created_at', 'desc')
            ->orderBy('id')
            ->paginate(config('app.pagination_per_page_default'));

        $showBillableRate = $billableRateService->canSeeBillableRates($organization, $this->member($organization));

        return new ProjectCollection($projects, $showBillableRate);
    }

    /**
     * Get project
     *
     * @throws AuthorizationException
     *
     * @operationId getProject
     */
    public function show(Organization $organization, Project $project): JsonResource
    {
        $this->checkPermission($organization, 'projects:view:all', $project);

        // Note: There is currently no need to check if a user is a member of the project,
        // since this is only relevant for users with the role "employee" and they can not access this endpoint.

        $project->load('organization');

        return new ProjectResource($project, true);
    }

    /**
     * Create project
     *
     * @throws AuthorizationException
     *
     * @operationId createProject
     */
    public function store(Organization $organization, ProjectStoreRequest $request, TaskSetService $taskSetService): JsonResource
    {
        $this->checkPermission($organization, 'projects:create');
        $taskSet = null;
        if ($request->input('task_set_id') !== null) {
            $this->checkPermission($organization, 'tasks:create:all');
            $taskSet = TaskSet::query()
                ->whereBelongsTo($organization, 'organization')
                ->where('id', $request->input('task_set_id'))
                ->firstOrFail();
        }
        $canUseBillableRates = $this->canUseBillableRates($organization);
        $project = new Project;
        $project->name = $request->input('name');
        $project->color = $request->input('color');
        $project->is_billable = $canUseBillableRates && $request->boolean('is_billable');
        $project->billable_rate = $canUseBillableRates ? $request->getBillableRate() : null;
        $project->client_id = $request->input('client_id');
        $project->is_public = $request->getIsPublic();
        $project->project_manager_id = $request->input('project_manager_id');
        if ($this->canAccessPremiumFeatures($organization) && $request->has('estimated_time')) {
            $project->estimated_time = $request->getEstimatedTime();
        }
        $project->organization()->associate($organization);
        DB::transaction(function () use ($project, $taskSet, $taskSetService): void {
            $project->save();
            if ($taskSet !== null) {
                $taskSetService->addToProject($taskSet, $project);
            }
        });

        return new ProjectResource($project, true);
    }

    /**
     * Update project
     *
     * @throws AuthorizationException
     *
     * @operationId updateProject
     */
    public function update(Organization $organization, Project $project, ProjectUpdateRequest $request, BillableRateService $billableRateService): JsonResource
    {
        $this->checkPermission($organization, 'projects:update', $project);
        $canUseBillableRates = $this->canUseBillableRates($organization);
        $project->name = $request->input('name');
        $project->color = $request->input('color');
        // Organizations that can not use billable rates can keep or remove the billable flag, but not set it
        if ($canUseBillableRates || ! $request->boolean('is_billable')) {
            $project->is_billable = $request->boolean('is_billable');
        }
        if ($request->has('is_archived')) {
            $project->archived_at = $request->getIsArchived() ? Carbon::now() : null;
        }
        if ($request->has('is_public')) {
            $project->is_public = $request->boolean('is_public');
        }
        if ($request->has('project_manager_id')) {
            $project->project_manager_id = $request->input('project_manager_id');
        }
        if ($this->canAccessPremiumFeatures($organization) && $request->has('estimated_time')) {
            $project->estimated_time = $request->getEstimatedTime();
        }
        $oldBillableRate = $project->billable_rate;
        $clientIdChanged = false;
        if ($request->has('billable_rate') && $canUseBillableRates) {
            $project->billable_rate = $request->getBillableRate();
        }
        if ($project->client_id !== $request->input('client_id')) {
            $project->client_id = $request->input('client_id');
            $clientIdChanged = true;
        }
        $project->save();

        if ($oldBillableRate !== $project->billable_rate) {
            $billableRateFrom = $request->getBillableRateFrom($this->user()->timezone);
            DB::transaction(function () use ($project, $oldBillableRate, $billableRateFrom, $billableRateService): void {
                app(ProjectBillableRateHistoryService::class)->rateChanged($project, $oldBillableRate, $billableRateFrom);
                $billableRateService->updateTimeEntriesBillableRateForProject($project, $billableRateFrom);
            });
        }
        if ($clientIdChanged) {
            TimeEntry::query()
                ->whereBelongsTo($organization, 'organization')
                ->whereBelongsTo($project, 'project')
                ->update(['client_id' => $project->client_id]);
        }

        return new ProjectResource($project, true);
    }

    /**
     * Delete project
     *
     * Also deletes the tasks of the project, if the user is allowed to delete tasks.
     * A project with time entries can not be deleted.
     *
     * @throws AuthorizationException|EntityStillInUseApiException
     *
     * @operationId deleteProject
     */
    public function destroy(Organization $organization, Project $project): JsonResponse
    {
        $this->checkPermission($organization, 'projects:delete', $project);

        if (! $this->hasPermission($organization, 'tasks:delete:all') && $project->tasks()->exists()) {
            throw new EntityStillInUseApiException('project', 'task');
        }
        if ($project->timeEntries()->exists()) {
            throw new EntityStillInUseApiException('project', 'time_entry');
        }

        DB::transaction(function () use (&$project): void {
            $project->members->each(function (ProjectMember $member): void {
                $member->delete();
            });
            $project->tasks->each(function (Task $task): void {
                $task->delete();
            });

            $project->delete();
        });

        return response()
            ->json(null, 204);
    }
}
