import { describe, expect, test } from 'vitest';
import type { AggregatedTimeEntries } from '@/packages/api/src';
import { getBillableSplit } from './billableSplit';

type GroupedData = AggregatedTimeEntries['grouped_data'];

function day(key: string, seconds: number, subGroups: Record<string, number> | null) {
    return {
        key,
        seconds,
        cost: 0,
        grouped_type: subGroups ? 'billable' : null,
        grouped_data:
            subGroups &&
            Object.entries(subGroups).map(([key, seconds]) => ({
                key,
                seconds,
                cost: 0,
                grouped_type: null,
                grouped_data: null,
            })),
    };
}

describe('getBillableSplit', () => {
    test('splits each group, also when one or both parts are missing', () => {
        const data = [
            day('2026-12-01', 5400, { '0': 1800, '1': 3600 }),
            day('2026-12-02', 1800, { '0': 1800 }),
            day('2026-12-03', 3600, { '1': 3600 }),
            day('2026-12-04', 0, {}),
        ] as GroupedData;
        expect(getBillableSplit(data)).toEqual([
            { billable: 3600, nonBillable: 1800 },
            { billable: 0, nonBillable: 1800 },
            { billable: 3600, nonBillable: 0 },
            { billable: 0, nonBillable: 0 },
        ]);
    });

    test('returns null for data without the split', () => {
        expect(getBillableSplit([day('2026-12-01', 5400, null)] as GroupedData)).toBeNull();
        expect(getBillableSplit([] as GroupedData)).toBeNull();
        expect(getBillableSplit(null as GroupedData)).toBeNull();
        expect(getBillableSplit(undefined)).toBeNull();
    });
});
