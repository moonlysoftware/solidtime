import type { AggregatedTimeEntries } from '@/packages/api/src';
import { getBillableSplit } from './billableSplit';

type GroupedData = AggregatedTimeEntries['grouped_data'];

export type ReportingSummary = {
    billableSeconds: number;
    billablePercentage: number;
    averageSecondsPerDay: number;
};

/**
 * @param days - Time entries grouped by day, and sub grouped by billable
 */
export function getReportingSummary(days: GroupedData | undefined): ReportingSummary {
    const totalSeconds = (days ?? []).reduce((sum, day) => sum + day.seconds, 0);
    const billableSeconds = (getBillableSplit(days) ?? []).reduce(
        (sum, { billable }) => sum + billable,
        0
    );
    // Same as in Toggl: days without tracked time do not lower the average
    const trackedDays = (days ?? []).filter((day) => day.seconds > 0).length;

    return {
        billableSeconds,
        billablePercentage: totalSeconds > 0 ? (billableSeconds / totalSeconds) * 100 : 0,
        averageSecondsPerDay: trackedDays > 0 ? Math.round(totalSeconds / trackedDays) : 0,
    };
}
