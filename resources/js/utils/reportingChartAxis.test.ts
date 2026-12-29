import { describe, expect, test } from 'vitest';
import { formatAxisDuration, formatBarTotal, getDurationAxis } from './reportingChartAxis';

const HOUR = 3600;

describe('getDurationAxis', () => {
    test.each([
        [10 * 60, 5 * 60, 10 * 60],
        [HOUR, 15 * 60, HOUR],
        [3 * HOUR, HOUR, 3 * HOUR],
        [8 * HOUR, 2 * HOUR, 8 * HOUR],
        [162 * HOUR, 50 * HOUR, 200 * HOUR],
        [3300 * HOUR, 1000 * HOUR, 4000 * HOUR],
    ])('uses round steps for %i seconds', (maxSeconds, interval, max) => {
        expect(getDurationAxis(maxSeconds)).toEqual({ interval, max });
    });

    test('has an axis without time entries', () => {
        expect(getDurationAxis(0)).toEqual({ interval: HOUR, max: HOUR });
    });
});

test('formatAxisDuration shows hours', () => {
    expect(formatAxisDuration(0, 'point-comma')).toBe('0h');
    expect(formatAxisDuration(50 * HOUR, 'point-comma')).toBe('50h');
    expect(formatAxisDuration(1000 * HOUR, 'point-comma')).toBe('1.000h');
    expect(formatAxisDuration(15 * 60, 'point-comma')).toBe('0,25h');
    expect(formatAxisDuration(30 * 60, 'comma-point')).toBe('0.5h');
});

test('formatBarTotal is short and follows the number format', () => {
    expect(formatBarTotal(0, 'comma-point')).toBe('');
    expect(formatBarTotal(60, 'comma-point')).toBe('<0.1 h');
    expect(formatBarTotal(7.5 * HOUR, 'point-comma')).toBe('7,5 h');
    expect(formatBarTotal(8 * HOUR, 'point-comma')).toBe('8 h');
    expect(formatBarTotal(83.1 * HOUR, 'comma-point')).toBe('83.1 h');
    expect(formatBarTotal(161.7 * HOUR, 'comma-point')).toBe('162 h');
    expect(formatBarTotal(3217.4 * HOUR, 'comma-point')).toBe('3,217 h');
    expect(formatBarTotal(83.1 * HOUR)).toBe('83.1 h');
});
