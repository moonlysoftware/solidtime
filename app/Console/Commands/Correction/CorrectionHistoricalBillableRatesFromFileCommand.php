<?php

declare(strict_types=1);

namespace App\Console\Commands\Correction;

use App\Models\Member;
use App\Models\Organization;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Service\BillableRateService;
use Exception;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use League\Csv\Exception as CsvException;
use League\Csv\Reader;
use RuntimeException;

/**
 * Runs correction:historical-billable-rate for every row of a CSV file, all or nothing.
 *
 * Columns: project, rate, before, task, member
 * - before and optionally task: see correction:historical-billable-rate
 * - member (email): sets the rate of this member in the project instead, for all time entries. Leave before and task empty.
 */
class CorrectionHistoricalBillableRatesFromFileCommand extends Command
{
    private const array COLUMNS = ['project', 'rate', 'before', 'task', 'member'];

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'correction:historical-billable-rates-from-file '.
        ' { organization : ID of the organization }'.
        ' { file : Path of the CSV file with the columns project, rate, before, task and member }'.
        ' { --timezone= : Timezone of the dates (default: timezone of the organization owner) }'.
        ' { --dry-run : Do not actually save anything to the database, just output what would happen }';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Sets the old billable rates of many projects from a CSV file.';

    /**
     * Execute the console command.
     */
    public function handle(BillableRateService $billableRateService): int
    {
        $organizationId = $this->toString($this->argument('organization'));
        $organization = Str::isUuid($organizationId) ? Organization::query()->find($organizationId) : null;
        if ($organization === null) {
            $this->error('Organization "'.$organizationId.'" not found.');

            return self::FAILURE;
        }

        $file = $this->toString($this->argument('file'));
        if (! is_file($file)) {
            $this->error('File "'.$file.'" not found.');

            return self::FAILURE;
        }
        try {
            $reader = Reader::createFromString((string) file_get_contents($file));
            $reader->setHeaderOffset(0);
            $reader->setEscape('');
            $missing = array_diff(self::COLUMNS, $reader->getHeader());
            /** @var list<array<string, string|null>> $rows */
            $rows = array_values(iterator_to_array($reader->getRecords()));
        } catch (CsvException $exception) {
            $this->error('File is not a valid CSV file: '.$exception->getMessage());

            return self::FAILURE;
        }
        if ($missing !== [] || $rows === []) {
            $this->error($rows === [] ? 'File has no rows.' : 'File misses the columns: '.implode(', ', $missing));

            return self::FAILURE;
        }
        // Rates of a task have to be set after the rates of the project, which include all tasks
        usort($rows, fn (array $a, array $b): int => ($a['task'] ?? '') <=> ($b['task'] ?? ''));

        $dryRun = (bool) $this->option('dry-run');
        DB::beginTransaction();
        try {
            foreach ($rows as $row) {
                if (($row['member'] ?? '') !== '') {
                    $this->setMemberRate($organization, $row, $billableRateService);
                } else {
                    $this->setRate($organization, $row);
                }
            }
        } catch (Exception $exception) {
            DB::rollBack();
            if (! $exception instanceof RuntimeException) {
                throw $exception;
            }
            $this->error($exception->getMessage().' Nothing was saved.');

            return self::FAILURE;
        }

        if ($dryRun) {
            DB::rollBack();
            $this->comment('Dry-run: '.count($rows).' corrections are possible. Nothing was saved to the database.');
        } else {
            DB::commit();
            $this->info(count($rows).' corrections saved.');
        }

        return self::SUCCESS;
    }

    /**
     * @param  array<string, string|null>  $row
     */
    private function setRate(Organization $organization, array $row): void
    {
        $exitCode = $this->call('correction:historical-billable-rate', array_filter([
            'organization' => $organization->getKey(),
            'project' => $row['project'] ?? '',
            'rate' => $row['rate'] ?? '',
            '--before' => $row['before'] ?? '',
            '--task' => ($row['task'] ?? '') !== '' ? $row['task'] : null,
            '--timezone' => $this->option('timezone'),
        ], fn (mixed $value): bool => $value !== null));
        if ($exitCode !== self::SUCCESS) {
            throw new RuntimeException('Correction of project "'.($row['project'] ?? '').'" failed.');
        }
    }

    /**
     * @param  array<string, string|null>  $row
     */
    private function setMemberRate(Organization $organization, array $row, BillableRateService $billableRateService): void
    {
        $projectName = $row['project'] ?? '';
        $email = $row['member'] ?? '';
        $rate = $row['rate'] ?? '';
        if (($row['before'] ?? '') !== '' || ($row['task'] ?? '') !== '' || preg_match('/^\d{1,7}(\.\d{1,2})?$/', $rate) !== 1) {
            throw new RuntimeException('Row of member "'.$email.'" in project "'.$projectName.'" is invalid.');
        }
        $projects = Project::query()->whereBelongsTo($organization, 'organization')->where('name', '=', $projectName)->get();
        $members = Member::query()
            ->whereBelongsTo($organization, 'organization')
            ->whereHas('user', fn (Builder $query): Builder => $query->whereRaw('lower(email) = ?', [Str::lower($email)]))
            ->with('user')
            ->get();
        $project = $projects->first();
        $member = $members->first();
        if ($project === null || $member === null || $projects->count() > 1 || $members->count() > 1) {
            throw new RuntimeException('Project "'.$projectName.'" or member "'.$email.'" not found or not unique.');
        }

        $projectMember = ProjectMember::query()->whereBelongsTo($project, 'project')->whereBelongsTo($member, 'member')->first();
        if ($projectMember === null) {
            $projectMember = new ProjectMember;
            $projectMember->project()->associate($project);
            $projectMember->member()->associate($member);
            $projectMember->user()->associate($member->user);
        }
        $projectMember->billable_rate = (int) round(((float) $rate) * 100);
        $projectMember->save();
        $billableRateService->updateTimeEntriesBillableRateForProjectMember($projectMember);
        $this->info('Project "'.$project->name.'", member "'.$email.'": rate '.$rate);
    }

    private function toString(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }
}
