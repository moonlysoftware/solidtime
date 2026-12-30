<?php

declare(strict_types=1);

namespace Tests\Unit\Endpoint\Api\V1;

use App\Enums\Role;
use App\Http\Controllers\Api\V1\MemberTeamController;
use App\Models\Member;
use App\Models\MemberTeam;
use App\Models\Organization;
use App\Models\TimeEntry;
use Laravel\Passport\Passport;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;

#[UsesClass(MemberTeamController::class)]
class MemberTeamEndpointTest extends ApiEndpointTestAbstract
{
    public function test_index_endpoint_fails_if_user_has_no_permission_to_view_teams(): void
    {
        // Arrange
        $data = $this->createUserWithPermission();
        Passport::actingAs($data->user);

        // Act
        $response = $this->getJson(route('api.v1.member-teams.index', [$data->organization->getKey()]));

        // Assert
        $response->assertForbidden();
    }

    public function test_index_endpoint_returns_only_teams_of_the_organization_with_their_members_ordered_by_name(): void
    {
        // Arrange
        $data = $this->createUserWithPermission(['member-teams:view']);
        $placeholder = Member::factory()->forOrganization($data->organization)->role(Role::Placeholder)->create();
        $teamB = MemberTeam::factory()->forOrganization($data->organization)->withMembers($data->member)->create(['name' => 'B']);
        $teamA = MemberTeam::factory()->forOrganization($data->organization)->withMembers($data->member, $placeholder)->create(['name' => 'A']);
        MemberTeam::factory()->create();
        Passport::actingAs($data->user);

        // Act
        $response = $this->getJson(route('api.v1.member-teams.index', [$data->organization->getKey()]));

        // Assert
        $response->assertOk();
        $response->assertJsonCount(2, 'data');
        $response->assertJsonPath('data.0.id', $teamA->getKey());
        $response->assertJsonPath('data.1.id', $teamB->getKey());
        $this->assertEqualsCanonicalizing([$data->member->getKey(), $placeholder->getKey()], $response->json('data.0.member_ids'));
        $this->assertSame([$data->member->getKey()], $response->json('data.1.member_ids'));
    }

    public function test_store_endpoint_fails_if_user_has_no_permission_to_create_teams(): void
    {
        // Arrange
        $data = $this->createUserWithPermission(['member-teams:view']);
        Passport::actingAs($data->user);

        // Act
        $response = $this->postJson(route('api.v1.member-teams.store', [$data->organization->getKey()]), [
            'name' => 'Support',
            'member_ids' => [$data->member->getKey()],
        ]);

        // Assert
        $response->assertForbidden();
        $this->assertDatabaseCount(MemberTeam::class, 0);
    }

    public function test_store_endpoint_creates_team_with_members(): void
    {
        // Arrange
        $data = $this->createUserWithPermission(['member-teams:create']);
        Passport::actingAs($data->user);

        // Act
        $response = $this->postJson(route('api.v1.member-teams.store', [$data->organization->getKey()]), [
            'name' => 'Support',
            // The same member twice is one member
            'member_ids' => [$data->member->getKey(), $data->ownerMember->getKey(), $data->member->getKey()],
        ]);

        // Assert
        $response->assertCreated();
        $response->assertJsonPath('data.name', 'Support');
        $this->assertCount(2, $response->json('data.member_ids'));
        $memberTeam = MemberTeam::query()->findOrFail($response->json('data.id'));
        $this->assertSame($data->organization->getKey(), $memberTeam->organization_id);
        $this->assertEqualsCanonicalizing(
            [$data->member->getKey(), $data->ownerMember->getKey()],
            $memberTeam->members->modelKeys()
        );
    }

    public function test_store_endpoint_fails_without_members_or_with_members_of_other_organizations(): void
    {
        // Arrange
        $data = $this->createUserWithPermission(['member-teams:create']);
        $otherMember = Member::factory()->create();
        Passport::actingAs($data->user);
        $url = route('api.v1.member-teams.store', [$data->organization->getKey()]);

        // Act
        $responseNoMembers = $this->postJson($url, ['name' => 'Support', 'member_ids' => []]);
        $responseOtherMember = $this->postJson($url, ['name' => 'Support', 'member_ids' => [$otherMember->getKey()]]);

        // Assert
        $responseNoMembers->assertUnprocessable()->assertJsonValidationErrors(['member_ids']);
        $responseOtherMember->assertUnprocessable()->assertJsonValidationErrors(['member_ids.0']);
        $this->assertDatabaseCount(MemberTeam::class, 0);
    }

    public function test_store_endpoint_only_fails_on_a_name_that_is_used_in_the_same_organization(): void
    {
        // Arrange
        $data = $this->createUserWithPermission(['member-teams:create']);
        MemberTeam::factory()->forOrganization($data->organization)->create(['name' => 'Taken']);
        MemberTeam::factory()->create(['name' => 'Taken elsewhere']);
        Passport::actingAs($data->user);
        $url = route('api.v1.member-teams.store', [$data->organization->getKey()]);

        // Act
        $responseTaken = $this->postJson($url, ['name' => 'Taken', 'member_ids' => [$data->member->getKey()]]);
        $responseTakenElsewhere = $this->postJson($url, ['name' => 'Taken elsewhere', 'member_ids' => [$data->member->getKey()]]);

        // Assert
        $responseTaken->assertUnprocessable()->assertJsonValidationErrors([
            'name' => 'A team with the same name already exists in the organization.',
        ]);
        $responseTakenElsewhere->assertCreated();
    }

    public function test_update_endpoint_fails_if_user_has_no_permission_to_update_teams(): void
    {
        // Arrange
        $data = $this->createUserWithPermission(['member-teams:view']);
        $memberTeam = MemberTeam::factory()->forOrganization($data->organization)->create(['name' => 'Old']);
        Passport::actingAs($data->user);

        // Act
        $response = $this->putJson(route('api.v1.member-teams.update', [$data->organization->getKey(), $memberTeam->getKey()]), [
            'name' => 'New',
            'member_ids' => [$data->member->getKey()],
        ]);

        // Assert
        $response->assertForbidden();
        $this->assertSame('Old', $memberTeam->refresh()->name);
    }

    public function test_update_and_destroy_endpoints_fail_if_team_belongs_to_other_organization(): void
    {
        // Arrange
        $data = $this->createUserWithPermission(['member-teams:update', 'member-teams:delete']);
        $memberTeam = MemberTeam::factory()->create(['name' => 'Old']);
        Passport::actingAs($data->user);
        $parameters = [$data->organization->getKey(), $memberTeam->getKey()];

        // Act
        $responseUpdate = $this->putJson(route('api.v1.member-teams.update', $parameters), [
            'name' => 'New',
            'member_ids' => [$data->member->getKey()],
        ]);
        $responseDestroy = $this->deleteJson(route('api.v1.member-teams.destroy', $parameters));

        // Assert
        $responseUpdate->assertForbidden();
        $responseDestroy->assertForbidden();
        $this->assertSame('Old', $memberTeam->refresh()->name);
    }

    public function test_update_endpoint_replaces_the_members_and_can_keep_the_name(): void
    {
        // Arrange
        $data = $this->createUserWithPermission(['member-teams:update']);
        $memberTeam = MemberTeam::factory()->forOrganization($data->organization)->withMembers($data->member)->create();
        Passport::actingAs($data->user);

        // Act
        $response = $this->putJson(route('api.v1.member-teams.update', [$data->organization->getKey(), $memberTeam->getKey()]), [
            'name' => $memberTeam->name,
            'member_ids' => [$data->ownerMember->getKey()],
        ]);

        // Assert
        $response->assertOk();
        $response->assertJsonPath('data.member_ids', [$data->ownerMember->getKey()]);
        $this->assertSame([$data->ownerMember->getKey()], $memberTeam->members()->get()->modelKeys());
    }

    public function test_destroy_endpoint_fails_if_user_has_no_permission_to_delete_teams(): void
    {
        // Arrange
        $data = $this->createUserWithPermission(['member-teams:view']);
        $memberTeam = MemberTeam::factory()->forOrganization($data->organization)->create();
        Passport::actingAs($data->user);

        // Act
        $response = $this->deleteJson(route('api.v1.member-teams.destroy', [$data->organization->getKey(), $memberTeam->getKey()]));

        // Assert
        $response->assertForbidden();
        $this->assertModelExists($memberTeam);
    }

    public function test_destroy_endpoint_deletes_the_team_but_not_its_members_and_time_entries(): void
    {
        // Arrange
        $data = $this->createUserWithPermission(['member-teams:delete']);
        $memberTeam = MemberTeam::factory()->forOrganization($data->organization)->withMembers($data->member)->create();
        $timeEntry = TimeEntry::factory()->forOrganization($data->organization)->forMember($data->member)->create();
        Passport::actingAs($data->user);

        // Act
        $response = $this->deleteJson(route('api.v1.member-teams.destroy', [$data->organization->getKey(), $memberTeam->getKey()]));

        // Assert
        $response->assertNoContent();
        $this->assertModelMissing($memberTeam);
        $this->assertDatabaseCount('member_team_members', 0);
        $this->assertModelExists($data->member);
        $this->assertModelExists($timeEntry);
    }

    /**
     * @return array<string, array{Role, bool}>
     */
    public static function roleProvider(): array
    {
        return [
            'owner' => [Role::Owner, true],
            'admin' => [Role::Admin, true],
            'manager' => [Role::Manager, true],
            'employee' => [Role::Employee, false],
        ];
    }

    #[DataProvider('roleProvider')]
    public function test_only_owners_admins_and_managers_can_use_teams(Role $role, bool $allowed): void
    {
        // Arrange
        $data = $this->createUserWithRole($role);
        Passport::actingAs($data->user);

        // Act
        $responseIndex = $this->getJson(route('api.v1.member-teams.index', [$data->organization->getKey()]));
        $responseStore = $this->postJson(route('api.v1.member-teams.store', [$data->organization->getKey()]), [
            'name' => 'Support',
            'member_ids' => [$data->member->getKey()],
        ]);

        // Assert
        $responseIndex->assertStatus($allowed ? 200 : 403);
        $responseStore->assertStatus($allowed ? 201 : 403);
    }

    public function test_time_entries_and_totals_can_be_filtered_by_teams(): void
    {
        // Arrange
        $data = $this->createUserWithPermission(['time-entries:view:all']);
        $inBothTeams = $data->member;
        $inTeamB = Member::factory()->forOrganization($data->organization)->role(Role::Placeholder)->create();
        $inNoTeam = $data->ownerMember;
        $teamA = MemberTeam::factory()->forOrganization($data->organization)->withMembers($inBothTeams)->create();
        $teamB = MemberTeam::factory()->forOrganization($data->organization)->withMembers($inBothTeams, $inTeamB)->create();
        $start = now()->subDay();
        TimeEntry::factory()->forOrganization($data->organization)->forMember($inBothTeams)->startWithDuration($start, 100)->create();
        TimeEntry::factory()->forOrganization($data->organization)->forMember($inTeamB)->startWithDuration($start, 20)->create();
        TimeEntry::factory()->forOrganization($data->organization)->forMember($inNoTeam)->startWithDuration($start, 3)->create();
        Passport::actingAs($data->user);
        $seconds = fn (array $query): int => $this->getJson(route('api.v1.time-entries.aggregate', [$data->organization->getKey(), ...$query]))
            ->assertOk()
            ->json('data.seconds');

        // Act
        $responseIndex = $this->getJson(route('api.v1.time-entries.index', [
            $data->organization->getKey(),
            'member_team_ids' => [$teamB->getKey()],
        ]));

        // Assert
        $responseIndex->assertOk()->assertJsonPath('meta.total', 2);
        $this->assertSame(123, $seconds([]));
        $this->assertSame(100, $seconds(['member_team_ids' => [$teamA->getKey()]]));
        // Teams add up, a member of both teams counts once
        $this->assertSame(120, $seconds(['member_team_ids' => [$teamA->getKey(), $teamB->getKey()]]));
        // Other filters narrow the team down
        $this->assertSame(20, $seconds(['member_team_ids' => [$teamB->getKey()], 'member_ids' => [$inTeamB->getKey()]]));
    }

    public function test_exports_accept_the_team_filter_and_reject_teams_of_other_organizations(): void
    {
        // Arrange
        $data = $this->createUserWithPermission(['time-entries:view:all']);
        $otherTeam = MemberTeam::factory()->forOrganization(Organization::factory()->create())->create();
        Passport::actingAs($data->user);
        $query = [
            $data->organization->getKey(),
            'format' => 'csv',
            'start' => now()->subDay()->toIso8601ZuluString(),
            'end' => now()->toIso8601ZuluString(),
            'group' => 'project',
            'sub_group' => 'task',
            'history_group' => 'day',
            'member_team_ids' => [$otherTeam->getKey()],
        ];

        foreach (['index', 'index-export', 'aggregate', 'aggregate-export'] as $endpoint) {
            // Act
            $response = $this->getJson(route('api.v1.time-entries.'.$endpoint, $query));

            // Assert
            $response->assertUnprocessable()->assertJsonValidationErrors(['member_team_ids.0']);
        }
    }

    public function test_exports_only_contain_time_entries_of_the_team(): void
    {
        // Arrange
        $data = $this->createUserWithPermission(['time-entries:view:all']);
        $memberTeam = MemberTeam::factory()->forOrganization($data->organization)->withMembers($data->member)->create();
        TimeEntry::factory()->forOrganization($data->organization)->forMember($data->member)->startWithDuration(now()->subHours(2), 100)->create(['description' => 'In the team']);
        TimeEntry::factory()->forOrganization($data->organization)->forMember($data->ownerMember)->startWithDuration(now()->subHours(2), 100)->create(['description' => 'Not in the team']);
        $this->actAsOrganizationWithSubscription();
        Passport::actingAs($data->user);

        // Act
        $response = $this->getJson(route('api.v1.time-entries.index-export', [
            $data->organization->getKey(),
            'format' => 'pdf',
            'debug' => 'true',
            'start' => now()->subDay()->toIso8601ZuluString(),
            'end' => now()->toIso8601ZuluString(),
            'member_team_ids' => [$memberTeam->getKey()],
        ]));

        // Assert
        $response->assertOk();
        $this->assertStringContainsString('In the team', $response->json('html'));
        $this->assertStringNotContainsString('Not in the team', $response->json('html'));
    }
}
