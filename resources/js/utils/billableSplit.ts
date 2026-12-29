import type { AggregatedTimeEntries } from '@/packages/api/src';

type GroupedData = AggregatedTimeEntries['grouped_data'];

// Zinc 500, distinguishable from the accent color in light and dark mode, also when color blind
export const NON_BILLABLE_COLOR = '#71717a';

export type BillableSplit = { billable: number; nonBillable: number };

/**
 * Returns the billable and non-billable seconds of each group, or null when the data is not sub
 * grouped by billable (shared reports). Groups without time entries have no sub groups.
 */
export function getBillableSplit(groupedData: GroupedData | undefined): BillableSplit[] | null {
    if (!groupedData?.some((group) => group.grouped_type === 'billable')) return null;

    return groupedData.map((group) => {
        const secondsOf = (key: string) =>
            group.grouped_data?.find((subGroup) => subGroup.key === key)?.seconds ?? 0;
        return { billable: secondsOf('1'), nonBillable: secondsOf('0') };
    });
}
