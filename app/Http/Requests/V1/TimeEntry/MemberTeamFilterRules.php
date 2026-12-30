<?php

declare(strict_types=1);

namespace App\Http\Requests\V1\TimeEntry;

use App\Models\MemberTeam;
use App\Models\Organization;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Eloquent\Builder;
use Korridor\LaravelModelValidationRules\Rules\ExistsEloquent;

/**
 * Shared validation rules to filter time entries by teams.
 *
 * @property Organization $organization Organization from model binding
 */
trait MemberTeamFilterRules
{
    /**
     * @return array<string, array<string|ValidationRule>>
     */
    protected function memberTeamFilterRules(): array
    {
        return [
            // Filter by the current members of teams, team IDs are OR combined, but AND combined with the other filters
            'member_team_ids' => [
                'array',
                'min:1',
            ],
            'member_team_ids.*' => [
                'string',
                ExistsEloquent::make(MemberTeam::class, null, function (Builder $builder): Builder {
                    /** @var Builder<MemberTeam> $builder */
                    return $builder->whereBelongsTo($this->organization, 'organization');
                })->uuid(),
            ],
        ];
    }
}
