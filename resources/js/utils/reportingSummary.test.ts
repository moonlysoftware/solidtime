import { describe, expect, test } from 'vitest';
import type { AggregatedTimeEntries } from '@/packages/api/src';
import { getReportingSummary } from './reportingSummary';

type GroupedData = AggregatedTimeEntries['grouped_data'];

function day(key: string, billable: number, nonBillable: number) {
    const part = (key: string, seconds: number) => ({
        key,
        seconds,
        cost: 0,
        grouped_type: null,
        grouped_data: null,
    });
    return {
        key,
        seconds: billable + nonBillable,
        cost: 0,
        grouped_type: 'billable',
        grouped_data: [part('0', nonBillable), part('1', billable)].filter((el) => el.seconds > 0),
    };
}

describe('getReportingSummary', () => {
    test('only counts days with tracked time in the average', () => {
        const days = [
            day('2026-12-21', 3600, 3600),
            day('2026-12-22', 0, 7200),
            day('2026-12-23', 0, 0),
        ] as GroupedData;
        expect(getReportingSummary(days)).toEqual({
            billableSeconds: 3600,
            billablePercentage: 25,
            averageSecondsPerDay: 7200,
        });
    });

    test('is zero without time entries', () => {
        const empty = { billableSeconds: 0, billablePercentage: 0, averageSecondsPerDay: 0 };
        expect(getReportingSummary([day('2026-12-21', 0, 0)] as GroupedData)).toEqual(empty);
        expect(getReportingSummary(null as GroupedData)).toEqual(empty);
        expect(getReportingSummary(undefined)).toEqual(empty);
    });
});
