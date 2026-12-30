<?php

declare(strict_types=1);

namespace App\Http\Requests\V1\TimeEntry;

use App\Models\Member;
use App\Models\Organization;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Eloquent\Builder;
use Korridor\LaravelModelValidationRules\Rules\ExistsEloquent;

/**
 * Shared validation rules to filter time entries by the project manager of their project.
 *
 * @property Organization $organization Organization from model binding
 */
trait ProjectManagerFilterRules
{
    /**
     * @return array<string, array<string|ValidationRule>>
     */
    protected function projectManagerFilterRules(): array
    {
        return [
            // Filter by the current project managers of the projects, member IDs are OR combined, but AND combined with the other filters
            'project_manager_ids' => [
                'array',
                'min:1',
            ],
            'project_manager_ids.*' => [
                'string',
                ExistsEloquent::make(Member::class, null, function (Builder $builder): Builder {
                    /** @var Builder<Member> $builder */
                    return $builder->whereBelongsTo($this->organization, 'organization');
                })->uuid(),
            ],
        ];
    }
}
