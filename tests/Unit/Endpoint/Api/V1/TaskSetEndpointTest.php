<?php

declare(strict_types=1);

namespace Tests\Unit\Endpoint\Api\V1;

use App\Enums\Role;
use App\Http\Controllers\Api\V1\TaskSetController;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Task;
use App\Models\TaskSet;
use App\Models\TimeEntry;
use App\Service\DeletionService;
use App\Service\TaskSetService;
use Laravel\Passport\Passport;
use PHPUnit\Framework\Attributes\UsesClass;

#[UsesClass(TaskSetController::class)]
#[UsesClass(TaskSetService::class)]
class TaskSetEndpointTest extends ApiEndpointTestAbstract
{
    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function taskSetBody(array $overrides = []): array
    {
        return [
            'name' => 'Website',
            'is_default' => false,
            'tasks' => [['name' => 'Design']],
            ...$overrides,
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function projectBody(array $overrides = []): array
    {
        return [
            'name' => 'Website',
            'color' => '#ef5350',
            'is_billable' => false,
            'client_id' => null,
            ...$overrides,
        ];
    }

    public function test_index_endpoint_fails_if_user_has_no_permission_to_create_tasks_in_all_projects(): void
    {
        // Arrange
        $data = $this->createUserWithPermission(['tasks:create']);
        Passport::actingAs($data->user);

        // Act
        $response = $this->getJson(route('api.v1.task-sets.index', [$data->organization->getKey()]));

        // Assert
        $response->assertForbidden();
    }

    public function test_index_endpoint_returns_only_task_sets_of_the_organization_ordered_by_name(): void
    {
        // Arrange
        $data = $this->createUserWithRole(Role::Manager);
        TaskSet::factory()->forOrganization($data->organization)->withTasks('Testing', 'Design')->create(['name' => 'Website']);
        TaskSet::factory()->forOrganization($data->organization)->isDefault()->create(['name' => 'App']);
        TaskSet::factory()->create();
        Passport::actingAs($data->user);

        // Act
        $response = $this->getJson(route('api.v1.task-sets.index', [$data->organization->getKey()]));

        // Assert
        $response->assertOk();
        $this->assertSame(['App', 'Website'], $response->json('data.*.name'));
        $this->assertSame([true, false], $response->json('data.*.is_default'));
        $this->assertSame(['Testing', 'Design'], $response->json('data.1.tasks.*.name'));
    }

    public function test_changing_task_sets_fails_if_user_can_not_update_the_organization(): void
    {
        // Arrange
        $data = $this->createUserWithRole(Role::Manager);
        $taskSet = TaskSet::factory()->forOrganization($data->organization)->create(['name' => 'App']);
        Passport::actingAs($data->user);

        // Act
        $store = $this->postJson(route('api.v1.task-sets.store', [$data->organization->getKey()]), $this->taskSetBody());
        $update = $this->putJson(route('api.v1.task-sets.update', [$data->organization->getKey(), $taskSet->getKey()]), $this->taskSetBody());
        $destroy = $this->deleteJson(route('api.v1.task-sets.destroy', [$data->organization->getKey(), $taskSet->getKey()]));

        // Assert
        $store->assertForbidden();
        $update->assertForbidden();
        $destroy->assertForbidden();
        $this->assertSame(['App'], TaskSet::query()->pluck('name')->all());
    }

    public function test_changing_task_sets_fails_if_task_set_belongs_to_other_organization(): void
    {
        // Arrange
        $data = $this->createUserWithRole(Role::Admin);
        $taskSet = TaskSet::factory()->create(['name' => 'App']);
        Passport::actingAs($data->user);

        // Act
        $update = $this->putJson(route('api.v1.task-sets.update', [$data->organization->getKey(), $taskSet->getKey()]), $this->taskSetBody());
        $destroy = $this->deleteJson(route('api.v1.task-sets.destroy', [$data->organization->getKey(), $taskSet->getKey()]));

        // Assert
        $update->assertForbidden();
        $destroy->assertForbidden();
        $this->assertSame('App', $taskSet->refresh()->name);
    }

    public function test_store_endpoint_creates_task_set_with_tasks_in_the_given_order(): void
    {
        // Arrange
        $data = $this->createUserWithPermission(['organizations:update']);
        $this->actAsOrganizationWithSubscription();
        // The name only needs to be unique in the organization
        TaskSet::factory()->create(['name' => 'Website']);
        Passport::actingAs($data->user);

        // Act
        $response = $this->postJson(route('api.v1.task-sets.store', [$data->organization->getKey()]), $this->taskSetBody([
            'tasks' => [
                ['name' => 'Testing', 'estimated_time' => 3600],
                ['name' => 'Design', 'estimated_time' => null],
                ['name' => 'Meetings'],
            ],
        ]));

        // Assert
        $response->assertCreated();
        $taskSet = TaskSet::query()->findOrFail($response->json('data.id'));
        $this->assertSame($data->organization->getKey(), $taskSet->organization_id);
        $this->assertFalse($taskSet->is_default);
        $this->assertEquals([
            ['name' => 'Testing', 'estimated_time' => 3600],
            ['name' => 'Design', 'estimated_time' => null],
            ['name' => 'Meetings', 'estimated_time' => null],
        ], $taskSet->tasks);
    }

    public function test_store_endpoint_ignores_estimated_time_without_premium_features(): void
    {
        // Arrange
        $data = $this->createUserWithPermission(['organizations:update']);
        $this->actAsOrganizationWithoutSubscriptionAndWithoutTrial();
        Passport::actingAs($data->user);

        // Act
        $response = $this->postJson(route('api.v1.task-sets.store', [$data->organization->getKey()]), $this->taskSetBody([
            'tasks' => [['name' => 'Design', 'estimated_time' => 3600]],
        ]));

        // Assert
        $response->assertCreated();
        $response->assertJsonPath('data.tasks.0.estimated_time', null);
    }

    public function test_store_endpoint_validates_names_and_tasks(): void
    {
        // Arrange
        $data = $this->createUserWithPermission(['organizations:update']);
        TaskSet::factory()->forOrganization($data->organization)->create(['name' => 'App']);
        Passport::actingAs($data->user);
        $url = route('api.v1.task-sets.store', [$data->organization->getKey()]);

        // Act
        $existingName = $this->postJson($url, $this->taskSetBody(['name' => 'App']));
        $noTasks = $this->postJson($url, $this->taskSetBody(['tasks' => []]));
        $duplicateTask = $this->postJson($url, $this->taskSetBody(['tasks' => [['name' => 'Design'], ['name' => 'Design']]]));
        $emptyTask = $this->postJson($url, $this->taskSetBody(['tasks' => [['name' => '']]]));

        // Assert
        $existingName->assertInvalid(['name' => 'A task set with the same name already exists in the organization.']);
        $noTasks->assertInvalid(['tasks' => 'A task set needs at least one task.']);
        $duplicateTask->assertInvalid(['tasks.0.name' => 'The names of the tasks in a task set must be unique.']);
        $emptyTask->assertInvalid(['tasks.0.name' => 'Every task of a task set needs a name.']);
        $this->assertDatabaseCount(TaskSet::class, 1);
    }

    public function test_a_new_default_task_set_replaces_the_previous_default_of_the_organization(): void
    {
        // Arrange
        $data = $this->createUserWithPermission(['organizations:update']);
        $taskSet = TaskSet::factory()->forOrganization($data->organization)->isDefault()->create(['name' => 'App']);
        $otherTaskSet = TaskSet::factory()->isDefault()->create();
        Passport::actingAs($data->user);

        // Act
        $store = $this->postJson(route('api.v1.task-sets.store', [$data->organization->getKey()]), $this->taskSetBody(['is_default' => true]));
        $defaultAfterStore = $taskSet->refresh()->is_default;
        $update = $this->putJson(
            route('api.v1.task-sets.update', [$data->organization->getKey(), $taskSet->getKey()]),
            $this->taskSetBody(['name' => 'App', 'is_default' => true])
        );

        // Assert
        $store->assertCreated();
        $store->assertJsonPath('data.is_default', true);
        $this->assertFalse($defaultAfterStore);
        $update->assertOk();
        $this->assertTrue($taskSet->refresh()->is_default);
        $this->assertFalse(TaskSet::query()->findOrFail($store->json('data.id'))->is_default);
        $this->assertTrue($otherTaskSet->refresh()->is_default);
    }

    public function test_update_and_destroy_endpoints_do_not_change_tasks_of_projects(): void
    {
        // Arrange
        $data = $this->createUserWithPermission(['organizations:update']);
        $taskSet = TaskSet::factory()->forOrganization($data->organization)->withTasks('Old')->create(['name' => 'Website']);
        $project = Project::factory()->forOrganization($data->organization)->create();
        app(TaskSetService::class)->addToProject($taskSet, $project);
        Passport::actingAs($data->user);
        $parameters = [$data->organization->getKey(), $taskSet->getKey()];

        // Act
        $update = $this->putJson(route('api.v1.task-sets.update', $parameters), $this->taskSetBody(['tasks' => [['name' => 'New']]]));
        $destroy = $this->deleteJson(route('api.v1.task-sets.destroy', $parameters));

        // Assert
        $update->assertOk();
        $this->assertSame(['New'], $update->json('data.tasks.*.name'));
        $destroy->assertNoContent();
        $this->assertModelMissing($taskSet);
        $this->assertSame(['Old'], $project->tasks()->pluck('name')->all());
    }

    public function test_add_to_project_endpoint_fails_if_user_has_no_permission_to_create_tasks_in_all_projects(): void
    {
        // Arrange
        $data = $this->createUserWithPermission(['tasks:create']);
        $project = Project::factory()->forOrganization($data->organization)->create();
        $taskSet = TaskSet::factory()->forOrganization($data->organization)->create();
        Passport::actingAs($data->user);

        // Act
        $response = $this->postJson(route('api.v1.task-sets.add-to-project', [$data->organization->getKey(), $project->getKey(), $taskSet->getKey()]));

        // Assert
        $response->assertForbidden();
        $this->assertDatabaseCount(Task::class, 0);
    }

    public function test_add_to_project_endpoint_fails_if_project_or_task_set_belongs_to_other_organization(): void
    {
        // Arrange
        $data = $this->createUserWithPermission(['tasks:create:all']);
        $project = Project::factory()->forOrganization($data->organization)->create();
        $taskSet = TaskSet::factory()->forOrganization($data->organization)->create();
        $otherProject = Project::factory()->create();
        $otherTaskSet = TaskSet::factory()->create();
        Passport::actingAs($data->user);

        // Act
        $withOtherProject = $this->postJson(route('api.v1.task-sets.add-to-project', [$data->organization->getKey(), $otherProject->getKey(), $taskSet->getKey()]));
        $withOtherTaskSet = $this->postJson(route('api.v1.task-sets.add-to-project', [$data->organization->getKey(), $project->getKey(), $otherTaskSet->getKey()]));

        // Assert
        $withOtherProject->assertForbidden();
        $withOtherTaskSet->assertForbidden();
        $this->assertDatabaseCount(Task::class, 0);
    }

    public function test_add_to_project_endpoint_adds_only_the_missing_tasks(): void
    {
        // Arrange
        $data = $this->createUserWithRole(Role::Manager);
        $project = Project::factory()->forOrganization($data->organization)->create();
        Task::factory()->forProject($project)->forOrganization($data->organization)->create(['name' => 'Design', 'done_at' => now()]);
        $taskSet = TaskSet::factory()->forOrganization($data->organization)->create();
        Passport::actingAs($data->user);
        $url = route('api.v1.task-sets.add-to-project', [$data->organization->getKey(), $project->getKey(), $taskSet->getKey()]);

        // Act
        $response = $this->postJson($url);
        $secondResponse = $this->postJson($url);

        // Assert
        $response->assertOk();
        $this->assertSame(['Testing'], $response->json('data.*.name'));
        $response->assertJsonPath('data.0.project_id', $project->getKey());
        $response->assertJsonPath('data.0.estimated_time', 3600);
        $secondResponse->assertOk();
        $secondResponse->assertJsonCount(0, 'data');
        $this->assertDatabaseHas(Task::class, [
            'name' => 'Testing',
            'project_id' => $project->getKey(),
            'organization_id' => $data->organization->getKey(),
        ]);
        $this->assertSame(2, $project->tasks()->count());
    }

    public function test_creating_a_project_adds_only_the_tasks_of_the_given_task_set(): void
    {
        // Arrange
        $data = $this->createUserWithRole(Role::Manager);
        TaskSet::factory()->forOrganization($data->organization)->isDefault()->create();
        $taskSet = TaskSet::factory()->forOrganization($data->organization)->withTasks('Hosting', 'Support')->create();
        Passport::actingAs($data->user);
        $url = route('api.v1.projects.store', [$data->organization->getKey()]);

        // Act
        $with = $this->postJson($url, $this->projectBody(['name' => 'With', 'task_set_id' => $taskSet->getKey()]));
        $without = $this->postJson($url, $this->projectBody(['name' => 'Without', 'task_set_id' => null]));
        $notGiven = $this->postJson($url, $this->projectBody(['name' => 'Not given']));

        // Assert
        $with->assertCreated();
        $without->assertCreated();
        $notGiven->assertCreated();
        $this->assertEqualsCanonicalizing(
            ['Hosting', 'Support'],
            Task::query()->where('project_id', $with->json('data.id'))->pluck('name')->all()
        );
        $this->assertDatabaseCount(Task::class, 2);
    }

    public function test_creating_a_project_fails_with_task_set_of_other_organization(): void
    {
        // Arrange
        $data = $this->createUserWithRole(Role::Manager);
        $taskSet = TaskSet::factory()->create();
        Passport::actingAs($data->user);

        // Act
        $response = $this->postJson(
            route('api.v1.projects.store', [$data->organization->getKey()]),
            $this->projectBody(['task_set_id' => $taskSet->getKey()])
        );

        // Assert
        $response->assertInvalid(['task_set_id']);
        $this->assertDatabaseCount(Project::class, 0);
    }

    public function test_creating_a_project_with_task_set_fails_without_permission_to_create_tasks(): void
    {
        // Arrange
        $data = $this->createUserWithPermission(['projects:create']);
        $taskSet = TaskSet::factory()->forOrganization($data->organization)->create();
        Passport::actingAs($data->user);

        // Act
        $response = $this->postJson(
            route('api.v1.projects.store', [$data->organization->getKey()]),
            $this->projectBody(['task_set_id' => $taskSet->getKey()])
        );

        // Assert
        $response->assertForbidden();
        $this->assertDatabaseCount(Project::class, 0);
    }

    public function test_deleting_a_project_without_time_entries_also_deletes_its_tasks(): void
    {
        // Arrange
        $data = $this->createUserWithRole(Role::Manager);
        $project = Project::factory()->forOrganization($data->organization)->create();
        $otherProject = Project::factory()->forOrganization($data->organization)->create();
        $task = Task::factory()->forProject($project)->forOrganization($data->organization)->create();
        $otherTask = Task::factory()->forProject($otherProject)->forOrganization($data->organization)->create();
        Passport::actingAs($data->user);

        // Act
        $response = $this->deleteJson(route('api.v1.projects.destroy', [$data->organization->getKey(), $project->getKey()]));

        // Assert
        $response->assertNoContent();
        $this->assertModelMissing($project);
        $this->assertModelMissing($task);
        $this->assertModelExists($otherTask);
    }

    public function test_deleting_a_project_with_time_entries_fails_and_keeps_its_tasks(): void
    {
        // Arrange
        $data = $this->createUserWithRole(Role::Manager);
        $project = Project::factory()->forOrganization($data->organization)->create();
        $task = Task::factory()->forProject($project)->forOrganization($data->organization)->create();
        TimeEntry::factory()->forMember($data->member)->forTask($task)->create();
        Passport::actingAs($data->user);

        // Act
        $response = $this->deleteJson(route('api.v1.projects.destroy', [$data->organization->getKey(), $project->getKey()]));

        // Assert
        $response->assertStatus(400);
        $response->assertJsonPath('message', 'The project is still used by a time entry and can not be deleted.');
        $this->assertModelExists($task);
    }

    public function test_task_sets_are_deleted_with_the_organization(): void
    {
        // Arrange
        $organization = Organization::factory()->create();
        $taskSet = TaskSet::factory()->forOrganization($organization)->create();

        // Act
        app(DeletionService::class)->deleteOrganization($organization);

        // Assert
        $this->assertModelMissing($taskSet);
    }
}
