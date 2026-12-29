import { formatNumber } from '@/packages/ui/src/utils/number';
import type { AggregatedTimeEntries } from '@/packages/api/src';
import { NON_BILLABLE_COLOR } from './billableSplit';
import { getReportingSummary } from './reportingSummary';

/** The theme has colors like "14, 165, 233", the pie chart needs "#0ea5e9" */
function toHex(rgb: string): string {
    const parts = rgb.match(/\d+/g)?.slice(0, 3) ?? [];
    return '#' + parts.map((part) => Number(part).toString(16).padStart(2, '0')).join('');
}

/**
 * Pie chart data with the billable and non-billable share.
 *
 * @param days - Time entries grouped by day, and sub grouped by billable
 */
export function getBillablePieData(
    days: AggregatedTimeEntries['grouped_data'] | undefined,
    accentColor: string,
    numberFormat?: string
) {
    const { billableSeconds, billablePercentage } = getReportingSummary(days);
    const totalSeconds = (days ?? []).reduce((sum, day) => sum + day.seconds, 0);
    const billable = Number(billablePercentage.toFixed(2));
    const nonBillable = Number((100 - billable).toFixed(2));

    return [
        {
            value: billableSeconds,
            name: `Billable ${formatNumber(billable, numberFormat)}%`,
            color: toHex(accentColor),
        },
        {
            value: totalSeconds - billableSeconds,
            name: `Non-Billable ${formatNumber(nonBillable, numberFormat)}%`,
            color: NON_BILLABLE_COLOR,
        },
    ].filter(({ value }) => value > 0);
}
