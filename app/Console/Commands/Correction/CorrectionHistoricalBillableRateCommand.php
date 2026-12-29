<?php

declare(strict_types=1);

namespace App\Console\Commands\Correction;

use App\Models\Member;
use App\Models\Organization;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\TimeEntry;
use App\Service\ProjectBillableRateHistoryService;
use App\Service\TimezoneService;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Imports only know the current billable rate of a project, so time entries from before a rate change get the wrong
 * rate. This command sets the rate that was valid before the change.
 *
 * Tools like Toggl also support rates per task, which solidtime does not have. The --task option sets the rate only on
 * the time entries of one task.
 *
 * The rate is also remembered for the project (except with --task), so the time entries keep it when they are edited.
 * If the rate of a project changed more than once, run the command once for every change.
 */
class CorrectionHistoricalBillableRateCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'correction:historical-billable-rate '.
        ' { organization : ID of the organization }'.
        ' { project : ID or exact name of the project }'.
        ' { rate : Old billable rate per hour, for example 100 or 87.50 }'.
        ' { --before= : Date of the rate change (YYYY-MM-DD), only time entries that start before this day are changed }'.
        ' { --task= : Exact name of a task, to only change time entries of this task }'.
        ' { --timezone= : Timezone of the date (default: timezone of the organization owner) }'.
        ' { --dry-run : Do not actually save anything to the database, just output what would happen }';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Sets the old billable rate on billable time entries of a project from before a rate change.';

    /**
     * Execute the console command.
     */
    public function handle(TimezoneService $timezoneService, ProjectBillableRateHistoryService $historyService): int
    {
        $organizationId = $this->toString($this->argument('organization'));
        $organization = Str::isUuid($organizationId) ? Organization::query()->find($organizationId) : null;
        if ($organization === null) {
            $this->error('Organization "'.$organizationId.'" not found.');

            return self::FAILURE;
        }

        $rateInput = $this->toString($this->argument('rate'));
        if (preg_match('/^\d{1,7}(\.\d{1,2})?$/', $rateInput) !== 1) {
            $this->error('Rate "'.$rateInput.'" is invalid, use for example 100 or 87.50.');

            return self::FAILURE;
        }
        $rate = (int) round(((float) $rateInput) * 100);

        $timezone = $this->toString($this->option('timezone') ?? $organization->owner->timezone);
        if (! $timezoneService->isValid($timezone)) {
            $this->error('Timezone "'.$timezone.'" is invalid.');

            return self::FAILURE;
        }

        $beforeInput = $this->toString($this->option('before'));
        if (! Carbon::hasFormat($beforeInput, 'Y-m-d')) {
            $this->error('Option --before is required and must be a date like 2026-07-27.');

            return self::FAILURE;
        }
        $before = Carbon::parse($beforeInput, $timezone)->startOfDay()->utc();

        $projectInput = $this->toString($this->argument('project'));
        $projects = Project::query()
            ->whereBelongsTo($organization, 'organization')
            ->where(Str::isUuid($projectInput) ? 'id' : 'name', '=', $projectInput)
            ->get();
        if ($projects->count() > 1) {
            $this->error('Project name "'.$projectInput.'" is not unique, use one of these IDs: '.$projects->pluck('id')->implode(', '));

            return self::FAILURE;
        }
        $project = $projects->first();
        if ($project === null) {
            $this->error('Project "'.$projectInput.'" not found in organization "'.$organization->name.'".');

            return self::FAILURE;
        }

        $taskName = $this->option('task') !== null ? $this->toString($this->option('task')) : null;
        $task = null;
        if ($taskName !== null) {
            $task = $project->tasks()->where('name', '=', $taskName)->first();
            if ($task === null) {
                $this->error('Task "'.$taskName.'" not found in project "'.$project->name.'".');

                return self::FAILURE;
            }
        }

        $dryRun = (bool) $this->option('dry-run');
        if ($dryRun) {
            $this->comment('Running in dry-run mode. Nothing will be saved to the database.');
        }

        $previousChange = $project->billableRateHistories()->where('valid_until', '<', $before)->max('valid_until');

        // Rates of project members have priority over the project rate, see BillableRateService
        $query = TimeEntry::query()
            ->whereBelongsTo($organization, 'organization')
            ->whereBelongsTo($project, 'project')
            ->where('billable', '=', true)
            ->where('start', '<', $before)
            ->when($previousChange !== null, fn (Builder $query): Builder => $query->where('start', '>=', $previousChange))
            ->when($task !== null, fn (Builder $query): Builder => $query->where('task_id', '=', $task?->getKey()))
            ->whereDoesntHave('member', function (Builder $query) use ($project): void {
                /** @var Builder<Member> $query */
                $query->whereHas('projectMembers', function (Builder $query) use ($project): void {
                    /** @var Builder<ProjectMember> $query */
                    $query->whereBelongsTo($project, 'project')
                        ->whereNotNull('billable_rate');
                });
            });

        $oldRates = $query->clone()->distinct()->pluck('billable_rate')
            ->map(fn (?int $oldRate): string => $oldRate === null ? 'none' : $this->formatRate($oldRate))
            ->sort()
            ->implode(', ');
        $count = $dryRun ? $query->count() : $query->update(['billable_rate' => $rate]);
        if (! $dryRun && $task === null) {
            $historyService->setRateBefore($project, $rate, $before);
        }

        $this->info('Project "'.$project->name.'"'.($task !== null ? ', task "'.$task->name.'"' : '').': '.$count.' billable time entries before '.$beforeInput.' ('.$timezone.')');
        if ($count > 0) {
            $this->info('Rate: '.$oldRates.' -> '.$this->formatRate($rate));
        }

        return self::SUCCESS;
    }

    private function toString(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }

    private function formatRate(int $rate): string
    {
        return number_format($rate / 100, 2, '.', '');
    }
}
