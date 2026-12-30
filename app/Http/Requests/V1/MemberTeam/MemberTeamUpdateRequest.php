<?php

declare(strict_types=1);

namespace App\Http\Requests\V1\MemberTeam;

use App\Http\Requests\V1\BaseFormRequest;
use App\Models\Member;
use App\Models\MemberTeam;
use App\Models\Organization;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Eloquent\Builder;
use Korridor\LaravelModelValidationRules\Rules\ExistsEloquent;
use Korridor\LaravelModelValidationRules\Rules\UniqueEloquent;

/**
 * @property Organization $organization Organization from model binding
 * @property MemberTeam|null $memberTeam Team from model binding
 */
class MemberTeamUpdateRequest extends BaseFormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<string|ValidationRule>>
     */
    public function rules(): array
    {
        return [
            'name' => [
                'required',
                'string',
                'min:1',
                'max:255',
                UniqueEloquent::make(MemberTeam::class, 'name', function (Builder $builder): Builder {
                    /** @var Builder<MemberTeam> $builder */
                    return $builder->whereBelongsTo($this->organization, 'organization');
                })->ignore($this->memberTeam?->getKey())->withCustomTranslation('validation.member_team_name_already_exists'),
            ],
            // IDs of all members of the team, members that are not in the list are removed from the team
            'member_ids' => [
                'required',
                'array',
                'min:1',
            ],
            'member_ids.*' => [
                'string',
                ExistsEloquent::make(Member::class, null, function (Builder $builder): Builder {
                    /** @var Builder<Member> $builder */
                    return $builder->whereBelongsTo($this->organization, 'organization');
                })->uuid(),
            ],
        ];
    }

    public function getName(): string
    {
        return (string) $this->input('name');
    }

    /**
     * @return array<int, string>
     */
    public function getMemberIds(): array
    {
        return array_values(array_unique($this->input('member_ids')));
    }
}
