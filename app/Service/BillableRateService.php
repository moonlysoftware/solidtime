<?php

declare(strict_types=1);

namespace App\Service;

use App\Enums\Role;
use App\Models\Member;
use App\Models\Organization;
use App\Models\Project;
use App\Models\ProjectBillableRateHistory;
use App\Models\ProjectMember;
use App\Models\TimeEntry;
use Closure;
use Illuminate\Contracts\Database\Query\Expression;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class BillableRateService
{
    public function __construct(
        private BillingContract $billing,
    ) {}

    public function canUseBillableRates(Organization $organization): bool
    {
        return $this->billing->canUseBillableRates($organization);
    }

    public function canSeeBillableRates(Organization $organization, Member $member): bool
    {
        if (! $this->canUseBillableRates($organization)) {
            return false;
        }

        return $member->role !== Role::Employee->value || $organization->employees_can_see_billable_rates;
    }

    public function updateTimeEntriesBillableRateForProjectMember(ProjectMember $projectMember): void
    {
        TimeEntry::query()
            ->where('billable', '=', true)
            ->where('member_id', '=', $projectMember->member_id)
            ->where('project_id', '=', $projectMember->project_id)
            ->update(['billable_rate' => $projectMember->billable_rate]);
    }

    /**
     * @param  Carbon|null  $from  Only update time entries that start at or after this time
     */
    public function updateTimeEntriesBillableRateForProject(Project $project, ?Carbon $from = null): void
    {
        TimeEntry::query()
            ->where('billable', '=', true)
            ->where('organization_id', '=', $project->organization_id)
            ->whereBelongsTo($project, 'project')
            ->when($from !== null, fn (Builder $query): Builder => $query->where('start', '>=', $from))
            ->whereDoesntHave('member', function (Builder $query) use ($project): void {
                /** @var Builder<Member> $query */
                $query->whereHas('projectMembers', function (Builder $query) use ($project): void {
                    /** @var Builder<ProjectMember> $query */
                    $query->whereBelongsTo($project, 'project')
                        ->whereNotNull('billable_rate');
                });
            })
            ->update(['billable_rate' => $this->projectRateExpression()]);
    }

    public function updateTimeEntriesBillableRateForMember(Member $member): void
    {
        TimeEntry::query()
            ->where('billable', '=', true)
            ->where('organization_id', '=', $member->organization_id)
            ->where('member_id', '=', $member->getKey())
            ->whereDoesntHave('project', function (Builder $builder) use ($member): void {
                /** @var Builder<Project> $builder */
                $builder->whereNotNull('billable_rate')
                    ->orWhereHas('members', function (Builder $builder) use ($member): void {
                        /** @var Builder<ProjectMember> $builder */
                        $builder->whereNotNull('billable_rate')
                            ->where('member_id', '=', $member->getKey());
                    });
            })
            ->whereDoesntHave('project.billableRateHistories', $this->historyWithRateFilter())
            ->update(['billable_rate' => $member->billable_rate]);
    }

    public function updateTimeEntriesBillableRateForOrganization(Organization $organization): void
    {
        TimeEntry::query()
            ->where('billable', '=', true)
            ->where('organization_id', '=', $organization->getKey())
            ->whereDoesntHave('member', function (Builder $builder): void {
                /** @var Builder<Member> $builder */
                $builder->whereNotNull('billable_rate');
            })
            ->whereDoesntHave('project', function (Builder $builder): void {
                /** @var Builder<Project> $builder */
                $builder->whereNotNull('billable_rate')
                    ->orWhereHas('members', function (Builder $builder): void {
                        /** @var Builder<ProjectMember> $builder */
                        $builder->whereNotNull('billable_rate')
                            ->whereRaw('member_id = time_entries.member_id');
                    });
            })
            ->whereDoesntHave('project.billableRateHistories', $this->historyWithRateFilter())
            ->update(['billable_rate' => $organization->billable_rate]);
    }

    /**
     * SQL version of Project::getBillableRateAt()
     */
    private function projectRateExpression(): Expression
    {
        $history = 'from project_billable_rate_histories where project_id = time_entries.project_id and valid_until > time_entries.start';

        return DB::raw('case when exists (select 1 '.$history.')'.
            ' then (select billable_rate '.$history.' order by valid_until limit 1)'.
            ' else (select billable_rate from projects where projects.id = time_entries.project_id) end');
    }

    /**
     * Time entries from before a rate change of the project keep the old project rate, even if the project has no rate now
     *
     * @return Closure(Builder<ProjectBillableRateHistory>): void
     */
    private function historyWithRateFilter(): Closure
    {
        return function (Builder $query): void {
            $query->whereNotNull('billable_rate')
                ->whereColumn('valid_until', '>', 'time_entries.start');
        };
    }

    public function getBillableRateForTimeEntryWithGivenRelations(TimeEntry $timeEntry, ?ProjectMember $projectMember, ?Project $project, ?Member $member, ?Organization $organization): ?int
    {
        if (! $timeEntry->billable) {
            return null;
        }
        if ($projectMember !== null && $projectMember->billable_rate !== null) {
            return $projectMember->billable_rate;
        }
        // This function does not query the database, so old rates are only used if the relation is loaded
        $projectRate = $project?->relationLoaded('billableRateHistories') === true
            ? $project->getBillableRateAt($timeEntry->start)
            : $project?->billable_rate;
        if ($projectRate !== null) {
            return $projectRate;
        }
        if ($member !== null && $member->billable_rate !== null) {
            return $member->billable_rate;
        }
        if ($organization !== null && $organization->billable_rate !== null) {
            return $organization->billable_rate;
        }

        return null;
    }

    public function getBillableRateForTimeEntry(TimeEntry $timeEntry): ?int
    {
        if (! $timeEntry->billable) {
            return null;
        }
        if ($timeEntry->project_id !== null) {
            // Project member rate
            /** @var ProjectMember|null $projectMember */
            $projectMember = ProjectMember::query()
                ->where('user_id', '=', $timeEntry->user_id)
                ->where('project_id', '=', $timeEntry->project_id)
                ->first();
            if ($projectMember !== null && $projectMember->billable_rate !== null) {
                return $projectMember->billable_rate;
            }

            // Project rate
            /** @var Project|null $project */
            $project = Project::find($timeEntry->project_id);
            $projectRate = $project?->getBillableRateAt($timeEntry->start);
            if ($projectRate !== null) {
                return $projectRate;
            }
        }
        // Member rate
        /** @var Member|null $member */
        $member = Member::query()
            ->where('user_id', '=', $timeEntry->user_id)
            ->where('organization_id', '=', $timeEntry->organization_id)
            ->first();
        if ($member !== null && $member->billable_rate !== null) {
            return $member->billable_rate;
        }

        // Organization rate
        /** @var Organization|null $organization */
        $organization = Organization::query()
            ->where('id', '=', $timeEntry->organization_id)
            ->first();
        if ($organization !== null && $organization->billable_rate !== null) {
            return $organization->billable_rate;
        }

        return null;
    }
}
