import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { getProjectBillableRates } from './projectBillableRate';

describe('getProjectBillableRates', () => {
    beforeEach(() => {
        vi.useFakeTimers();
        vi.setSystemTime(new Date('2026-12-29T12:00:00Z'));
    });
    afterEach(() => {
        vi.useRealTimers();
    });

    it('returns the project rate if there are no old rates', () => {
        expect(getProjectBillableRates({ billable_rate: 12000, old_billable_rates: [] })).toEqual({
            current: 12000,
            planned: [],
        });
    });

    it('ignores rates that already ended', () => {
        expect(
            getProjectBillableRates({
                billable_rate: 12000,
                old_billable_rates: [{ billable_rate: 10000, valid_until: '2026-12-29T12:00:00Z' }],
            })
        ).toEqual({ current: 12000, planned: [] });
    });

    it('returns all planned rates in order', () => {
        expect(
            getProjectBillableRates({
                billable_rate: 13000,
                old_billable_rates: [
                    { billable_rate: 12000, valid_until: '2027-05-31T22:00:00Z' },
                    { billable_rate: 8000, valid_until: '2025-12-31T23:00:00Z' },
                    { billable_rate: 10000, valid_until: '2027-01-31T23:00:00Z' },
                ],
            })
        ).toEqual({
            current: 10000,
            planned: [
                { billableRate: 12000, from: '2027-01-31T23:00:00Z' },
                { billableRate: 13000, from: '2027-05-31T22:00:00Z' },
            ],
        });
    });

    it('keeps zero and default rates apart', () => {
        expect(
            getProjectBillableRates({
                billable_rate: null,
                old_billable_rates: [{ billable_rate: 0, valid_until: '2027-01-31T23:00:00Z' }],
            })
        ).toEqual({ current: 0, planned: [{ billableRate: null, from: '2027-01-31T23:00:00Z' }] });
    });
});
