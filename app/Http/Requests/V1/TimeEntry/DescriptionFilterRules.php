<?php

declare(strict_types=1);

namespace App\Http\Requests\V1\TimeEntry;

/**
 * Shared validation rules to filter time entries by text in their description.
 */
trait DescriptionFilterRules
{
    /**
     * @return array<string, array<string>>
     */
    protected function descriptionFilterRules(): array
    {
        return [
            // Only time entries with this text in their description, upper and lower case are the same
            'description_contains' => [
                'nullable',
                'string',
                'max:255',
            ],
        ];
    }
}
