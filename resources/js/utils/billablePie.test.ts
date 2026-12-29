import { describe, expect, test } from 'vitest';
import type { AggregatedTimeEntries } from '@/packages/api/src';
import { getBillablePieData } from './billablePie';

const day = (billable: number, nonBillable: number) => ({
    key: '2026-12-29',
    seconds: billable + nonBillable,
    cost: 0,
    grouped_type: 'billable',
    grouped_data: [
        { key: '1', seconds: billable, cost: 0, grouped_type: null, grouped_data: null },
        { key: '0', seconds: nonBillable, cost: 0, grouped_type: null, grouped_data: null },
    ],
});
const pie = (...days: ReturnType<typeof day>[]) =>
    getBillablePieData(
        days as unknown as AggregatedTimeEntries['grouped_data'],
        '14, 165, 233',
        'comma-point'
    );

describe('getBillablePieData', () => {
    test('adds up the days and shows both shares', () => {
        expect(pie(day(3600, 3600), day(3600, 0))).toEqual([
            { value: 7200, name: 'Billable 66.67%', color: '#0ea5e9' },
            { value: 3600, name: 'Non-Billable 33.33%', color: '#71717a' },
        ]);
    });

    test('leaves out a share without time', () => {
        expect(pie(day(3600, 0)).map(({ name }) => name)).toEqual(['Billable 100.00%']);
        expect(pie(day(0, 0))).toEqual([]);
    });
});
