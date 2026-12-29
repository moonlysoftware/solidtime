<?php

declare(strict_types=1);

namespace Tests\Unit\Console\Commands\Correction;

use App\Console\Commands\Correction\CorrectionHistoricalBillableRatesFromFileCommand;
use App\Models\Member;
use App\Models\Organization;
use App\Models\Project;
use App\Models\ProjectBillableRateHistory;
use App\Models\ProjectMember;
use App\Models\Task;
use App\Models\TimeEntry;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\TestCaseWithDatabase;

#[CoversClass(CorrectionHistoricalBillableRatesFromFileCommand::class)]
class CorrectionHistoricalBillableRatesFromFileCommandTest extends TestCaseWithDatabase
{
    private string $file;

    protected function setUp(): void
    {
        parent::setUp();
        $this->file = (string) tempnam(sys_get_temp_dir(), 'rates');
    }

    protected function tearDown(): void
    {
        unlink($this->file);
        parent::tearDown();
    }

    private function createTimeEntry(Member $member, Project $project, ?Task $task = null): TimeEntry
    {
        $timeEntry = TimeEntry::factory()->forMember($member)->forProject($project)
            ->startWithDuration(Carbon::parse('2025-07-01 10:00:00', 'UTC'), 3600)
            ->create(['billable' => true, 'task_id' => $task?->getKey()]);
        TimeEntry::query()->whereKey($timeEntry->getKey())->update(['billable_rate' => 13600]);

        return $timeEntry->refresh();
    }

    private function runCommand(Organization $organization, string $rows, bool $dryRun = false): int
    {
        file_put_contents($this->file, "project,rate,before,task,member\n".$rows);

        return $this->withoutMockingConsoleOutput()->artisan('correction:historical-billable-rates-from-file', [
            'organization' => $organization->getKey(),
            'file' => $this->file,
            '--timezone' => 'Europe/Amsterdam',
            '--dry-run' => $dryRun,
        ]);
    }

    public function test_sets_rates_of_projects_tasks_and_members(): void
    {
        // Arrange
        $user = $this->createUserWithPermission();
        $project = Project::factory()->forOrganization($user->organization)->billable(13600)->create(['name' => 'App, "new"']);
        $memberProject = Project::factory()->forOrganization($user->organization)->create(['name' => 'Website', 'billable_rate' => null]);
        $task = Task::factory()->forOrganization($user->organization)->forProject($project)->create(['name' => 'Sales']);
        $timeEntry = $this->createTimeEntry($user->member, $project);
        $taskTimeEntry = $this->createTimeEntry($user->member, $project, $task);
        $memberTimeEntry = $this->createTimeEntry($user->member, $memberProject);

        // Act
        $exitCode = $this->runCommand($user->organization, '"App, ""new""",25,2026-01-01,Sales,'."\n".
            '"App, ""new""",87.50,2026-01-01,,'."\n".
            'Website,60,,,'.$user->user->email."\n");

        // Assert
        $this->assertSame(Command::SUCCESS, $exitCode);
        $this->assertSame(8750, $timeEntry->refresh()->billable_rate);
        $this->assertSame(2500, $taskTimeEntry->refresh()->billable_rate);
        $this->assertSame(6000, $memberTimeEntry->refresh()->billable_rate);
        $this->assertSame(6000, ProjectMember::query()->whereBelongsTo($memberProject, 'project')->sole()->billable_rate);
        $this->assertSame(1, ProjectBillableRateHistory::query()->count());
    }

    public function test_dry_run_saves_nothing(): void
    {
        // Arrange
        $user = $this->createUserWithPermission();
        $project = Project::factory()->forOrganization($user->organization)->billable(13600)->create(['name' => 'App']);
        $timeEntry = $this->createTimeEntry($user->member, $project);

        // Act
        $exitCode = $this->runCommand($user->organization, "App,80,2026-01-01,,\n", true);

        // Assert
        $this->assertSame(Command::SUCCESS, $exitCode);
        $this->assertSame(13600, $timeEntry->refresh()->billable_rate);
        $this->assertSame(0, ProjectBillableRateHistory::query()->count());
    }

    public function test_saves_nothing_if_one_row_fails(): void
    {
        // Arrange
        $user = $this->createUserWithPermission();
        $otherUser = $this->createUserWithPermission();
        $project = Project::factory()->forOrganization($user->organization)->billable(13600)->create(['name' => 'App']);
        Project::factory()->forOrganization($otherUser->organization)->create(['name' => 'Other organization']);
        $timeEntry = $this->createTimeEntry($user->member, $project);

        foreach (["Other organization,80,2026-01-01,,\n", 'App,60,,,'.$otherUser->user->email."\n", 'App,60,2026-01-01,,'.$user->user->email."\n"] as $wrongRow) {
            // Act
            $exitCode = $this->runCommand($user->organization, "App,80,2026-01-01,,\n".$wrongRow);

            // Assert
            $this->assertSame(Command::FAILURE, $exitCode);
            $this->assertSame(13600, $timeEntry->refresh()->billable_rate);
            $this->assertSame(0, ProjectBillableRateHistory::query()->count());
            $this->assertSame(0, ProjectMember::query()->whereBelongsTo($project, 'project')->count());
        }
    }

    public function test_fails_if_file_misses_columns(): void
    {
        // Arrange
        $user = $this->createUserWithPermission();
        file_put_contents($this->file, "project,rate\nApp,80\n");

        // Act
        $exitCode = $this->withoutMockingConsoleOutput()->artisan('correction:historical-billable-rates-from-file', [
            'organization' => $user->organization->getKey(),
            'file' => $this->file,
        ]);

        // Assert
        $this->assertSame(Command::FAILURE, $exitCode);
    }
}
