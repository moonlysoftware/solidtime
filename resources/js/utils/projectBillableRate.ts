import type { Project } from '@/packages/api/src';
import { getDayJsInstance } from '@/packages/ui/src/utils/time';

export type PlannedBillableRate = {
    billableRate: number | null;
    // Start of the first day of the rate (UTC)
    from: string;
};

/**
 * `project.billable_rate` is the newest rate, which can start in the future. This returns the rate that applies now
 * and the rates that start later, soonest first. A rate of null means the default rate.
 */
export function getProjectBillableRates(
    project: Pick<Project, 'billable_rate' | 'old_billable_rates'>
): { current: number | null; planned: PlannedBillableRate[] } {
    const now = getDayJsInstance()();
    // Every old rate that has not ended yet is followed by a planned rate
    const notEnded = project.old_billable_rates
        .filter((rate) => getDayJsInstance()(rate.valid_until).isAfter(now))
        .sort((a, b) => a.valid_until.localeCompare(b.valid_until));
    const rates = [...notEnded.map((rate) => rate.billable_rate), project.billable_rate];

    return {
        current: rates[0] ?? null,
        planned: notEnded.map((rate, index) => ({
            billableRate: rates[index + 1] ?? null,
            from: rate.valid_until,
        })),
    };
}
