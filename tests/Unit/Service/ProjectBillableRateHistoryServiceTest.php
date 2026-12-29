<?php

declare(strict_types=1);

namespace Tests\Unit\Service;

use App\Models\Project;
use App\Models\ProjectBillableRateHistory;
use App\Service\ProjectBillableRateHistoryService;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\TestCaseWithDatabase;

#[CoversClass(ProjectBillableRateHistoryService::class)]
#[CoversClass(ProjectBillableRateHistory::class)]
class ProjectBillableRateHistoryServiceTest extends TestCaseWithDatabase
{
    private ProjectBillableRateHistoryService $service;

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = app(ProjectBillableRateHistoryService::class);
        $this->project = Project::factory()->create(['billable_rate' => 8000]);
    }

    private function changeRate(int $rate, ?string $from): void
    {
        $oldRate = $this->project->billable_rate;
        $this->project->billable_rate = $rate;
        $this->project->save();
        $this->service->rateChanged($this->project, $oldRate, $from === null ? null : Carbon::parse($from, 'UTC'));
    }

    private function rateOn(string $date): ?int
    {
        return $this->project->getBillableRateAt(Carbon::parse($date, 'UTC'));
    }

    public function test_remembers_the_rate_before_every_change(): void
    {
        // Act
        $this->changeRate(9000, '2025-01-01');
        $this->changeRate(10000, '2026-01-01');

        // Assert
        $this->assertSame(8000, $this->rateOn('2024-12-31'));
        $this->assertSame(9000, $this->rateOn('2025-01-01'));
        $this->assertSame(9000, $this->rateOn('2025-12-31'));
        $this->assertSame(10000, $this->rateOn('2026-01-01'));
        $this->assertSame(8000, $this->project->billableRateHistories()->orderBy('valid_until')->first()->billable_rate);
        $this->assertTrue($this->project->billableRateHistories()->first()->project->is($this->project));
    }

    public function test_new_rate_can_start_before_an_earlier_change(): void
    {
        // Arrange
        $this->changeRate(9000, '2025-01-01');
        $this->changeRate(10000, '2026-01-01');

        // Act
        $this->changeRate(11000, '2025-06-01');

        // Assert
        $this->assertSame(8000, $this->rateOn('2024-12-31'));
        $this->assertSame(9000, $this->rateOn('2025-05-31'));
        $this->assertSame(11000, $this->rateOn('2025-06-01'));
        $this->assertSame(11000, $this->rateOn('2026-01-01'));
        $this->assertSame(2, $this->project->billableRateHistories()->count());
    }

    public function test_changing_the_rate_twice_from_the_same_day_keeps_the_original_old_rate(): void
    {
        // Act
        $this->changeRate(9000, '2026-01-01');
        $this->changeRate(9500, '2026-01-01');

        // Assert
        $this->assertSame(8000, $this->rateOn('2025-12-31'));
        $this->assertSame(9500, $this->rateOn('2026-01-01'));
    }

    public function test_change_without_date_removes_the_old_rates(): void
    {
        // Arrange
        $this->changeRate(9000, '2026-01-01');

        // Act
        $this->changeRate(10000, null);

        // Assert
        $this->assertSame(10000, $this->rateOn('2020-01-01'));
        $this->assertSame(0, $this->project->billableRateHistories()->count());
    }
}
