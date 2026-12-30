<?php

declare(strict_types=1);

namespace App\Http\Requests\V1\TaskSet;

use App\Http\Requests\V1\BaseFormRequest;
use App\Models\Organization;
use App\Models\TaskSet;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Eloquent\Builder;
use Korridor\LaravelModelValidationRules\Rules\UniqueEloquent;

/**
 * @property Organization $organization Organization from model binding
 */
class TaskSetStoreRequest extends BaseFormRequest
{
    use TaskSetRules;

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
                UniqueEloquent::make(TaskSet::class, 'name', function (Builder $builder): Builder {
                    /** @var Builder<TaskSet> $builder */
                    return $builder->whereBelongsTo($this->organization, 'organization');
                })->withCustomTranslation('validation.task_set_name_already_exists'),
            ],
            ...$this->taskSetRules(),
        ];
    }
}
