<?php

declare(strict_types=1);

namespace App\Service;

use App\Models\Project;
use App\Models\ProjectBillableRateHistory;
use Illuminate\Support\Carbon;

/**
 * Remembers the old billable rates of a project, so a new rate can start on a date without changing older time entries.
 */
class ProjectBillableRateHistoryService
{
    /**
     * Call this after the billable rate of the project changed. Without a date the new rate applies to all time
     * entries, so the old rates are removed.
     */
    public function rateChanged(Project $project, ?int $oldRate, ?Carbon $from): void
    {
        if ($from === null) {
            $project->billableRateHistories()->delete();
            $project->unsetRelation('billableRateHistories');

            return;
        }

        // The new rate can start before an earlier change, then the rate that was valid at that time stays before it
        $change = $project->billableRateHistories()->where('valid_until', '>=', $from)->orderBy('valid_until')->first();
        $rateBefore = $change === null ? $oldRate : $change->billable_rate;
        $project->billableRateHistories()->where('valid_until', '>=', $from)->delete();
        $this->setRateBefore($project, $rateBefore, $from);
    }

    /**
     * Sets the rate that was valid until the given time, up to the change before it.
     */
    public function setRateBefore(Project $project, ?int $rate, Carbon $validUntil): void
    {
        $history = $project->billableRateHistories()->where('valid_until', '=', $validUntil)->first();
        if ($history === null) {
            $history = new ProjectBillableRateHistory;
            $history->project()->associate($project);
            $history->valid_until = $validUntil;
        }
        $history->billable_rate = $rate;
        $history->save();
        $project->unsetRelation('billableRateHistories');
    }
}
