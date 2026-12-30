<?php

declare(strict_types=1);

namespace App\Http\Requests\V1\Project;

use App\Models\Member;
use App\Models\Organization;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Eloquent\Builder;
use Korridor\LaravelModelValidationRules\Rules\ExistsEloquent;

/**
 * Shared validation rules for the project manager of a project.
 *
 * @property Organization $organization Organization from model binding
 */
trait ProjectManagerRules
{
    /**
     * @return array<string, array<string|ValidationRule>>
     */
    protected function projectManagerRules(): array
    {
        return [
            // ID of the member that manages the project, this gives the member no extra permissions
            'project_manager_id' => [
                'nullable',
                ExistsEloquent::make(Member::class, null, function (Builder $builder): Builder {
                    /** @var Builder<Member> $builder */
                    return $builder->whereBelongsTo($this->organization, 'organization');
                })->uuid(),
            ],
        ];
    }
}
