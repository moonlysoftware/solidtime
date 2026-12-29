<?php

declare(strict_types=1);

namespace Tests\Unit\Console\Commands\Correction;

use App\Console\Commands\Correction\CorrectionHistoricalBillableRateCommand;
use App\Models\Member;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Task;
use App\Models\TimeEntry;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCaseWithDatabase;

#[CoversClass(CorrectionHistoricalBillableRateCommand::class)]
class CorrectionHistoricalBillableRateCommandTest extends TestCaseWithDatabase
{
    private function createTimeEntry(Member $member, Project $project, string $startUtc, bool $billable = true): TimeEntry
    {
        $timeEntry = TimeEntry::factory()->forMember($member)->forProject($project)
            ->startWithDuration(Carbon::parse($startUtc, 'UTC'), 3600)
            ->create(['billable' => $billable]);
        TimeEntry::query()->whereKey($timeEntry->getKey())->update(['billable_rate' => $billable ? 13600 : null]);

        return $timeEntry->refresh();
    }

    /**
     * @param  array<string, mixed>  $parameters
     */
    private function runCommand(Organization $organization, string $project, array $parameters = []): int
    {
        return $this->withoutMockingConsoleOutput()->artisan('correction:historical-billable-rate', array_merge([
            'organization' => $organization->getKey(),
            'project' => $project,
            'rate' => '87.50',
            '--before' => '2026-07-27',
            '--timezone' => 'Europe/Amsterdam',
        ], $parameters));
    }

    public function test_sets_old_rate_only_on_billable_time_entries_of_the_project_before_the_date(): void
    {
        // Arrange
        $user = $this->createUserWithPermission();
        $project = Project::factory()->forOrganization($user->organization)->billable(13600)->create(['name' => 'AI']);
        $otherProject = Project::factory()->forOrganization($user->organization)->billable(13600)->create(['name' => 'Other']);
        // Midnight in Amsterdam is 22:00 UTC on the day before
        $before = $this->createTimeEntry($user->member, $project, '2026-07-26 21:59:59');
        $onDate = $this->createTimeEntry($user->member, $project, '2026-07-26 22:00:00');
        $nonBillable = $this->createTimeEntry($user->member, $project, '2026-07-01 10:00:00', false);
        $other = $this->createTimeEntry($user->member, $otherProject, '2026-07-01 10:00:00');

        // Act
        $exitCode = $this->runCommand($user->organization, 'AI');

        // Assert
        $this->assertSame(Command::SUCCESS, $exitCode);
        $this->assertSame("Project \"AI\": 1 billable time entries before 2026-07-27 (Europe/Amsterdam)\n".
            "Rate: 136.00 -> 87.50\n", Artisan::output());
        $this->assertSame(8750, $before->refresh()->billable_rate);
        $this->assertSame(13600, $onDate->refresh()->billable_rate);
        $this->assertNull($nonBillable->refresh()->billable_rate);
        $this->assertSame(13600, $other->refresh()->billable_rate);
        $this->assertSame(13600, $project->refresh()->billable_rate);
    }

    public function test_remembers_old_rates_of_several_changes_in_any_order(): void
    {
        // Arrange
        $user = $this->createUserWithPermission();
        $project = Project::factory()->forOrganization($user->organization)->billable(13600)->create();
        $oldest = $this->createTimeEntry($user->member, $project, '2025-07-01 10:00:00');
        $old = $this->createTimeEntry($user->member, $project, '2026-07-01 10:00:00');

        // Act
        $this->runCommand($user->organization, $project->getKey(), ['rate' => '80', '--before' => '2026-01-01']);
        $this->runCommand($user->organization, $project->getKey(), ['rate' => '100', '--before' => '2026-07-27']);

        // Assert
        $this->assertSame(8000, $oldest->refresh()->billable_rate);
        $this->assertSame(10000, $old->refresh()->billable_rate);
        $this->assertSame(8000, $oldest->getBillableRateComputed());
        $this->assertSame(10000, $old->getBillableRateComputed());
    }

    public function test_dry_run_does_not_change_anything(): void
    {
        // Arrange
        $user = $this->createUserWithPermission();
        $project = Project::factory()->forOrganization($user->organization)->billable(13600)->create();
        $timeEntry = $this->createTimeEntry($user->member, $project, '2026-07-01 10:00:00');

        // Act
        $exitCode = $this->runCommand($user->organization, $project->getKey(), ['--dry-run' => true]);

        // Assert
        $this->assertSame(Command::SUCCESS, $exitCode);
        $this->assertStringContainsString('1 billable time entries', Artisan::output());
        $this->assertSame(13600, $timeEntry->refresh()->billable_rate);
    }

    public function test_keeps_rate_of_members_with_their_own_project_rate(): void
    {
        // Arrange
        $user = $this->createUserWithPermission();
        $project = Project::factory()->forOrganization($user->organization)->billable(13600)
            ->addMember($user->member, ['billable_rate' => 13600])->create();
        $timeEntry = $this->createTimeEntry($user->member, $project, '2026-07-01 10:00:00');

        // Act
        $exitCode = $this->runCommand($user->organization, $project->getKey());

        // Assert
        $this->assertSame(Command::SUCCESS, $exitCode);
        $this->assertSame(13600, $timeEntry->refresh()->billable_rate);
    }

    public function test_only_changes_time_entries_of_the_task_if_task_is_given(): void
    {
        // Arrange
        $user = $this->createUserWithPermission();
        $project = Project::factory()->forOrganization($user->organization)->billable(13600)->create();
        $task = Task::factory()->forOrganization($user->organization)->forProject($project)->create(['name' => 'Sales']);
        $withTask = $this->createTimeEntry($user->member, $project, '2026-07-01 10:00:00');
        TimeEntry::query()->whereKey($withTask->getKey())->update(['task_id' => $task->getKey()]);
        $withoutTask = $this->createTimeEntry($user->member, $project, '2026-07-01 12:00:00');

        // Act
        $exitCode = $this->runCommand($user->organization, $project->getKey(), ['--task' => 'Sales']);

        // Assert
        $this->assertSame(Command::SUCCESS, $exitCode);
        $this->assertSame(8750, $withTask->refresh()->billable_rate);
        $this->assertSame(13600, $withoutTask->refresh()->billable_rate);
    }

    public function test_fails_if_project_belongs_to_other_organization(): void
    {
        // Arrange
        $user = $this->createUserWithPermission();
        $otherUser = $this->createUserWithPermission();
        $project = Project::factory()->forOrganization($otherUser->organization)->billable(13600)->create();
        $timeEntry = $this->createTimeEntry($otherUser->member, $project, '2026-07-01 10:00:00');

        // Act
        $exitCode = $this->runCommand($user->organization, $project->getKey());

        // Assert
        $this->assertSame(Command::FAILURE, $exitCode);
        $this->assertSame(13600, $timeEntry->refresh()->billable_rate);
    }

    public function test_fails_if_project_name_is_not_unique(): void
    {
        // Arrange
        $user = $this->createUserWithPermission();
        Project::factory()->forOrganization($user->organization)->count(2)->create(['name' => 'AI']);

        // Act
        $exitCode = $this->runCommand($user->organization, 'AI');

        // Assert
        $this->assertSame(Command::FAILURE, $exitCode);
        $this->assertStringContainsString('is not unique', Artisan::output());
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidInputProvider(): array
    {
        return [
            'organization' => [['organization' => 'unknown'], 'Organization "unknown" not found.'],
            'rate with comma' => [['rate' => '87,50'], 'Rate "87,50" is invalid'],
            'negative rate' => [['rate' => '-1'], 'Rate "-1" is invalid'],
            'missing date' => [['--before' => null], 'Option --before is required'],
            'other date format' => [['--before' => '27-07-2026'], 'Option --before is required'],
            'task' => [['--task' => 'Unknown'], 'Task "Unknown" not found'],
            'timezone' => [['--timezone' => 'Mars/Base'], 'Timezone "Mars/Base" is invalid.'],
        ];
    }

    /**
     * @param  array<string, mixed>  $parameters
     */
    #[DataProvider('invalidInputProvider')]
    public function test_fails_with_invalid_input(array $parameters, string $message): void
    {
        // Arrange
        $user = $this->createUserWithPermission();
        $project = Project::factory()->forOrganization($user->organization)->billable(13600)->create();
        $timeEntry = $this->createTimeEntry($user->member, $project, '2026-07-01 10:00:00');

        // Act
        $exitCode = $this->runCommand($user->organization, $project->getKey(), $parameters);

        // Assert
        $this->assertSame(Command::FAILURE, $exitCode);
        $this->assertStringContainsString($message, Artisan::output());
        $this->assertSame(13600, $timeEntry->refresh()->billable_rate);
    }
}
