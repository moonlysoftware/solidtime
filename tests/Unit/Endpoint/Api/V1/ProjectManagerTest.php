<?php

declare(strict_types=1);

namespace Tests\Unit\Endpoint\Api\V1;

use App\Enums\Role;
use App\Enums\TimeEntryAggregationType;
use App\Models\Member;
use App\Models\Project;
use App\Models\Report;
use App\Models\TimeEntry;
use App\Service\MemberService;
use Laravel\Passport\Passport;

/**
 * The project manager of a project (`project_manager_id`)
 */
class ProjectManagerTest extends ApiEndpointTestAbstract
{
    /**
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private function projectBody(array $values = []): array
    {
        return ['name' => 'Website', 'color' => '#ffffff', 'is_billable' => false, 'client_id' => null, ...$values];
    }

    public function test_a_project_can_be_created_with_and_without_a_project_manager(): void
    {
        // Arrange
        $data = $this->createUserWithPermission(['projects:create']);
        $placeholder = Member::factory()->forOrganization($data->organization)->role(Role::Placeholder)->create();
        Passport::actingAs($data->user);
        $url = route('api.v1.projects.store', [$data->organization->getKey()]);

        // Act
        $responseWith = $this->postJson($url, $this->projectBody(['project_manager_id' => $placeholder->getKey()]));
        $responseWithout = $this->postJson($url, $this->projectBody(['name' => 'App']));

        // Assert
        $responseWith->assertCreated()->assertJsonPath('data.project_manager_id', $placeholder->getKey());
        $responseWithout->assertCreated()->assertJsonPath('data.project_manager_id', null);
        $project = Project::query()->findOrFail($responseWith->json('data.id'));
        $this->assertTrue($placeholder->is($project->projectManager));
    }

    public function test_a_member_of_another_organization_can_not_be_project_manager(): void
    {
        // Arrange
        $data = $this->createUserWithPermission(['projects:create', 'projects:update', 'projects:view:all']);
        $project = Project::factory()->forOrganization($data->organization)->create();
        $body = $this->projectBody(['project_manager_id' => Member::factory()->create()->getKey()]);
        Passport::actingAs($data->user);

        // Act
        $responseStore = $this->postJson(route('api.v1.projects.store', [$data->organization->getKey()]), $body);
        $responseUpdate = $this->putJson(route('api.v1.projects.update', [$data->organization->getKey(), $project->getKey()]), $body);

        // Assert
        $responseStore->assertUnprocessable()->assertJsonValidationErrors(['project_manager_id']);
        $responseUpdate->assertUnprocessable()->assertJsonValidationErrors(['project_manager_id']);
        $this->assertNull($project->refresh()->project_manager_id);
    }

    public function test_update_changes_removes_or_keeps_the_project_manager(): void
    {
        // Arrange
        $data = $this->createUserWithPermission(['projects:update', 'projects:view:all']);
        $project = Project::factory()->forOrganization($data->organization)->create();
        Passport::actingAs($data->user);
        $url = route('api.v1.projects.update', [$data->organization->getKey(), $project->getKey()]);

        // Act
        $responseChanged = $this->putJson($url, $this->projectBody(['project_manager_id' => $data->member->getKey()]));
        // Clients that do not know the field leave it out
        $responseOmitted = $this->putJson($url, $this->projectBody());
        $responseRemoved = $this->putJson($url, $this->projectBody(['project_manager_id' => null]));

        // Assert
        $responseChanged->assertOk()->assertJsonPath('data.project_manager_id', $data->member->getKey());
        $responseOmitted->assertOk()->assertJsonPath('data.project_manager_id', $data->member->getKey());
        $responseRemoved->assertOk()->assertJsonPath('data.project_manager_id', null);
    }

    public function test_being_project_manager_gives_no_access_to_a_private_project(): void
    {
        // Arrange
        $data = $this->createUserWithRole(Role::Employee);
        $project = Project::factory()->forOrganization($data->organization)->create([
            'is_public' => false,
            'project_manager_id' => $data->member->getKey(),
        ]);
        Passport::actingAs($data->user);

        // Act
        $responseIndex = $this->getJson(route('api.v1.projects.index', [$data->organization->getKey()]));
        $responseUpdate = $this->putJson(route('api.v1.projects.update', [$data->organization->getKey(), $project->getKey()]), $this->projectBody());

        // Assert
        $responseIndex->assertOk()->assertJsonCount(0, 'data');
        $responseUpdate->assertForbidden();
    }

    public function test_projects_follow_a_merged_member_and_stay_when_the_member_is_deleted(): void
    {
        // Arrange
        $data = $this->createUserWithPermission();
        $fromMember = Member::factory()->forOrganization($data->organization)->role(Role::Placeholder)->create();
        $toMember = Member::factory()->forOrganization($data->organization)->role(Role::Placeholder)->create();
        $project = Project::factory()->forOrganization($data->organization)->create(['project_manager_id' => $fromMember->getKey()]);
        $otherProject = Project::factory()->forOrganization($data->organization)->create(['project_manager_id' => $data->member->getKey()]);

        // Act
        app(MemberService::class)->assignOrganizationEntitiesToDifferentMember($data->organization, $fromMember, $toMember);
        $managerIdAfterMerge = $project->refresh()->project_manager_id;
        $toMember->delete();

        // Assert
        $this->assertSame($toMember->getKey(), $managerIdAfterMerge);
        $this->assertNull($project->refresh()->project_manager_id);
        $this->assertSame($data->member->getKey(), $otherProject->refresh()->project_manager_id);
    }

    public function test_time_entries_can_be_filtered_by_the_project_managers_of_their_projects(): void
    {
        // Arrange
        $data = $this->createUserWithPermission(['time-entries:view:all']);
        $managerA = $data->member;
        $managerB = $data->ownerMember;
        $manager = fn (?Member $member): Project => Project::factory()->forOrganization($data->organization)
            ->create(['project_manager_id' => $member?->getKey()]);
        $start = now()->subDay();
        $entry = TimeEntry::factory()->forOrganization($data->organization)->forMember($data->member);
        $entry->forProject($manager($managerA))->startWithDuration($start, 1000)->create();
        $entry->forProject($manager($managerA))->startWithDuration($start, 200)->create();
        $entry->forProject($manager($managerB))->startWithDuration($start, 30)->create();
        $entry->forProject($manager(null))->startWithDuration($start, 4)->create();
        $entry->startWithDuration($start, 1)->create(['project_id' => null]);
        Passport::actingAs($data->user);
        $seconds = fn (array $ids): int => $this->getJson(route('api.v1.time-entries.aggregate', [$data->organization->getKey(), 'project_manager_ids' => $ids]))
            ->assertOk()
            ->json('data.seconds');

        // Act
        $responseIndex = $this->getJson(route('api.v1.time-entries.index', [
            $data->organization->getKey(),
            'project_manager_ids' => [$managerA->getKey()],
        ]));

        // Assert
        $responseIndex->assertOk()->assertJsonPath('meta.total', 2);
        $this->assertSame(1200, $seconds([$managerA->getKey()]));
        $this->assertSame(1230, $seconds([$managerA->getKey(), $managerB->getKey()]));
    }

    public function test_time_entry_endpoints_reject_project_managers_of_other_organizations(): void
    {
        // Arrange
        $data = $this->createUserWithPermission(['time-entries:view:all']);
        Passport::actingAs($data->user);
        $query = [
            $data->organization->getKey(),
            'format' => 'csv',
            'start' => now()->subDay()->toIso8601ZuluString(),
            'end' => now()->toIso8601ZuluString(),
            'group' => 'project',
            'sub_group' => 'task',
            'history_group' => 'day',
            'project_manager_ids' => [Member::factory()->create()->getKey()],
        ];

        foreach (['index', 'index-export', 'aggregate', 'aggregate-export'] as $endpoint) {
            // Act
            $response = $this->getJson(route('api.v1.time-entries.'.$endpoint, $query));

            // Assert
            $response->assertUnprocessable()->assertJsonValidationErrors(['project_manager_ids.0']);
        }
    }

    public function test_exports_only_contain_time_entries_of_the_project_manager(): void
    {
        // Arrange
        $data = $this->createUserWithPermission(['time-entries:view:all']);
        $managed = Project::factory()->forOrganization($data->organization)->create(['project_manager_id' => $data->member->getKey()]);
        $entry = TimeEntry::factory()->forOrganization($data->organization)->forMember($data->member)->startWithDuration(now()->subHours(2), 100);
        $entry->forProject($managed)->create(['description' => 'Managed work']);
        $entry->create(['description' => 'Other work']);
        $this->actAsOrganizationWithSubscription();
        Passport::actingAs($data->user);

        // Act
        $response = $this->getJson(route('api.v1.time-entries.index-export', [
            $data->organization->getKey(),
            'format' => 'pdf',
            'debug' => 'true',
            'start' => now()->subDay()->toIso8601ZuluString(),
            'end' => now()->toIso8601ZuluString(),
            'project_manager_ids' => [$data->member->getKey()],
        ]));

        // Assert
        $response->assertOk();
        $this->assertStringContainsString('Managed work', $response->json('html'));
        $this->assertStringNotContainsString('Other work', $response->json('html'));
    }

    public function test_a_shared_report_keeps_the_project_manager_filter(): void
    {
        // Arrange
        $data = $this->createUserWithPermission(['reports:create', 'projects:view:all', 'time-entries:view:all']);
        $managed = Project::factory()->forOrganization($data->organization)->create(['project_manager_id' => $data->member->getKey()]);
        $entry = TimeEntry::factory()->forOrganization($data->organization)->forMember($data->member);
        $entry->forProject($managed)->startWithDuration(now()->subDay(), 100)->create();
        $entry->startWithDuration(now()->subDay(), 20)->create();
        Passport::actingAs($data->user);
        $body = fn (array $ids): array => [
            'name' => 'Report of a project manager',
            'is_public' => true,
            'properties' => [
                'start' => now()->subDays(30)->toIso8601ZuluString(),
                'end' => now()->toIso8601ZuluString(),
                'group' => TimeEntryAggregationType::Project->value,
                'sub_group' => TimeEntryAggregationType::Task->value,
                'history_group' => TimeEntryAggregationType::Day->value,
                'project_manager_ids' => $ids,
            ],
        ];
        $url = route('api.v1.reports.store', [$data->organization->getKey()]);

        // Act
        $responseStore = $this->postJson($url, $body([$data->member->getKey(), $data->ownerMember->getKey()]));
        $responseInvalid = $this->postJson($url, $body(['somebody']));
        $report = Report::query()->findOrFail($this->postJson($url, $body([$data->member->getKey()]))->json('data.id'));
        $responsePublic = $this->getJson(route('api.v1.public.reports.show'), ['X-Api-Key' => $report->share_secret]);

        // Assert
        $responseStore->assertCreated()
            ->assertJsonPath('data.properties.project_manager_ids', [$data->member->getKey(), $data->ownerMember->getKey()]);
        $responseInvalid->assertUnprocessable()->assertJsonValidationErrors(['properties.project_manager_ids.0']);
        $responsePublic->assertOk()->assertJsonPath('data.seconds', 100);
    }
}
