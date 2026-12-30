<?php

declare(strict_types=1);

namespace App\Http\Resources\V1\Project;

use App\Http\Resources\V1\BaseResource;
use App\Models\Project;
use App\Models\ProjectBillableRateHistory;
use Illuminate\Http\Request;

/**
 * @property Project $resource
 */
class ProjectResource extends BaseResource
{
    private bool $showBillableRate;

    public function __construct(Project $resource, bool $showBillableRate)
    {
        parent::__construct($resource);

        $this->showBillableRate = $showBillableRate;
    }

    /**
     * Transform the resource into an array.
     *
     * @return array<string, string|bool|int|null|array<int, array{billable_rate: int|null, valid_until: string}>>
     */
    public function toArray(Request $request): array
    {
        return [
            /** ID of project */
            'id' => $this->resource->id,
            /** Name of project */
            'name' => $this->resource->name,
            /** Color of project */
            'color' => $this->resource->color,
            /** @var string|null $client_id ID of client */
            'client_id' => $this->resource->client_id,
            /** ID of the member that manages the project */
            'project_manager_id' => $this->resource->project_manager_id,
            /** Whether the client is archived */
            'is_archived' => $this->resource->is_archived,
            /** Billable rate in cents per hour */
            'billable_rate' => $this->showBillableRate ? $this->resource->billable_rate : null,
            /** Billable rates that apply to time entries that start before `valid_until`. The `billable_rate` of the project applies after the last one. */
            'old_billable_rates' => $this->showBillableRate ? $this->oldBillableRates() : [],
            /** Project time entries billable default */
            'is_billable' => $this->resource->is_billable,
            /** Estimated time in seconds */
            'estimated_time' => $this->resource->estimated_time,
            /** Spent time on this project in seconds (sum of the duration of all associated time entries, excl. still running time entries) */
            'spent_time' => $this->resource->spent_time,
            /** Whether the project is public */
            'is_public' => $this->resource->is_public,
        ];
    }

    /**
     * @return array<int, array{billable_rate: int|null, valid_until: string}>
     */
    private function oldBillableRates(): array
    {
        return $this->resource->loadMissing('billableRateHistories')->billableRateHistories
            ->sortBy('valid_until')
            ->map(fn (ProjectBillableRateHistory $history): array => [
                'billable_rate' => $history->billable_rate,
                'valid_until' => $history->valid_until->toIso8601ZuluString(),
            ])
            ->values()
            ->all();
    }
}
