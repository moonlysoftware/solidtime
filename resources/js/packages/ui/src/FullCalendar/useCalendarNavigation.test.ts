import { afterEach, describe, expect, test, vi } from 'vitest';
import { getDayJsInstance, getLocalizedDayJsFromMinutes } from '../utils/time';
import { useCalendarNavigation } from './useCalendarNavigation';

function navigationAt(date: string, initialView?: 'timeGridWeek' | 'timeGridDay') {
    // Applies the configured first day of the week, like the app does on load.
    getDayJsInstance();
    return useCalendarNavigation({
        onDatesChange: vi.fn(),
        scrollToCurrentTime: vi.fn(),
        initialDate: getLocalizedDayJsFromMinutes(date, 0),
        initialView,
    });
}

afterEach(() => {
    vi.mocked(window.getTimezoneSetting).mockReturnValue('UTC');
});

describe('useCalendarNavigation weekNumber', () => {
    test('changes when navigating to another week', () => {
        const { weekNumber, handleNext, handlePrev } = navigationAt('2026-09-23');
        expect(weekNumber.value).toBe(39);
        handleNext();
        expect(weekNumber.value).toBe(40);
        handlePrev();
        handlePrev();
        expect(weekNumber.value).toBe(38);
    });

    test.each(['UTC', 'Europe/Amsterdam', 'America/Los_Angeles', 'Pacific/Auckland'])(
        'is correct around the turn of the year in %s',
        (timezone) => {
            vi.mocked(window.getTimezoneSetting).mockReturnValue(timezone);
            const { weekNumber, handleNext } = navigationAt('2026-12-23');
            expect(weekNumber.value).toBe(52);
            // December 28, 2026 - January 3, 2027 still belongs to 2026
            handleNext();
            expect(weekNumber.value).toBe(53);
            handleNext();
            expect(weekNumber.value).toBe(1);
        }
    );

    test('shows the week of the selected day in the day view', () => {
        const { weekNumber, handleNext } = navigationAt('2027-01-03', 'timeGridDay');
        expect(weekNumber.value).toBe(53);
        handleNext();
        expect(weekNumber.value).toBe(1);
    });
});
