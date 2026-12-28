import { describe, expect, test } from 'vitest';
import { getDateInputHint, parseDateInput } from './dateInput';
import { formatDate, type DateFormat } from './time';

const formats: DateFormat[] = [
    'point-separated-d-m-yyyy',
    'slash-separated-mm-dd-yyyy',
    'slash-separated-dd-mm-yyyy',
    'hyphen-separated-dd-mm-yyyy',
    'hyphen-separated-mm-dd-yyyy',
    'hyphen-separated-yyyy-mm-dd',
];

describe('parseDateInput', () => {
    test.each(formats)('reads back a date formatted as %s', (format) => {
        expect(parseDateInput(formatDate('2026-03-04', format), format)).toBe('2026-03-04');
    });

    test.each(['4-3-2026', '04.03.2026', '4/3/26', ' 4 3 2026 ', '2026-03-04'])(
        'accepts "%s" for a day-first format',
        (value) => {
            expect(parseDateInput(value, 'hyphen-separated-dd-mm-yyyy')).toBe('2026-03-04');
        }
    );

    test('follows the order of the format', () => {
        expect(parseDateInput('03/04/2026', 'slash-separated-mm-dd-yyyy')).toBe('2026-03-04');
        expect(parseDateInput('03/04/2026', 'slash-separated-dd-mm-yyyy')).toBe('2026-04-03');
    });

    test('knows leap years', () => {
        expect(parseDateInput('29-02-2028', 'hyphen-separated-dd-mm-yyyy')).toBe('2028-02-29');
        expect(parseDateInput('29-02-2026', 'hyphen-separated-dd-mm-yyyy')).toBeNull();
    });

    test.each([
        '',
        'tomorrow',
        '31-04-2026',
        '00-01-2026',
        '01-13-2026',
        '01-00-2026',
        '01-01',
        '01-01-202',
        '01-01-0026',
        '01-01-2026-1',
        '-1-1-2026',
        '001-01-2026',
    ])('rejects "%s"', (value) => {
        expect(parseDateInput(value, 'hyphen-separated-dd-mm-yyyy')).toBeNull();
    });
});

test('getDateInputHint shows the format', () => {
    expect(getDateInputHint('hyphen-separated-dd-mm-yyyy')).toBe('DD-MM-YYYY');
});
