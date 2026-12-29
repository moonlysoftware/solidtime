import { expect, test } from 'vitest';
import { getLocalizedDayJs } from './time';
import { getWeekNumberLabel } from './weekNumber';

const label = (start: string, end: string) =>
    getWeekNumberLabel(getLocalizedDayJs(start), getLocalizedDayJs(end));

test('labels exactly one week with its ISO week number', () => {
    expect(label('2026-12-14T00:00:00Z', '2026-12-20T23:59:59Z')).toBe('W51');
    // The week that contains January 4 is week 1
    expect(label('2026-12-28T00:00:00Z', '2027-01-03T23:59:59Z')).toBe('W53');
    expect(label('2027-01-04T00:00:00Z', '2027-01-10T23:59:59Z')).toBe('W1');
});

test('has no label for other ranges', () => {
    expect(label('2026-12-15T00:00:00Z', '2026-12-21T23:59:59Z')).toBeNull();
    expect(label('2026-12-14T00:00:00Z', '2026-12-27T23:59:59Z')).toBeNull();
    expect(label('2026-12-14T00:00:00Z', '2026-12-14T23:59:59Z')).toBeNull();
});
