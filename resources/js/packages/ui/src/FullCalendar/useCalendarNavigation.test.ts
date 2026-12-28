import { afterEach, describe, expect, test, vi } from 'vitest';
import { getDayJsInstance, getLocalizedDayJsFromMinutes } from '../utils/time';
import { useCalendarNavigation } from './useCalendarNavigation';
import type { CalendarView } from './calendarSettings';

function navigationAt(date: string, initialView?: CalendarView) {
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

describe('useCalendarNavigation handleSelectDate', () => {
    test.each(['UTC', 'America/Los_Angeles', 'Pacific/Auckland'])(
        'shows and requests the week of the selected day in %s',
        (timezone) => {
            vi.mocked(window.getTimezoneSetting).mockReturnValue(timezone);
            const onDatesChange = vi.fn();
            const { viewDays, weekNumber, handleSelectDate } = useCalendarNavigation({
                onDatesChange,
                scrollToCurrentTime: vi.fn(),
                initialDate: getLocalizedDayJsFromMinutes('2026-09-23', 0),
            });
            handleSelectDate(getLocalizedDayJsFromMinutes('2027-01-03', 0));
            expect(viewDays.value.map((day) => day.format('YYYY-MM-DD'))).toEqual([
                '2026-12-28',
                '2026-12-29',
                '2026-12-30',
                '2026-12-31',
                '2027-01-01',
                '2027-01-02',
                '2027-01-03',
            ]);
            expect(weekNumber.value).toBe(53);
            const { start, end } = onDatesChange.mock.calls[0]![0];
            expect(start.format('YYYY-MM-DD')).toBe('2026-12-28');
            expect(end.format('YYYY-MM-DD')).toBe('2027-01-04');
        }
    );

    test('shows the selected day in the day view', () => {
        const { viewDays, handleSelectDate } = navigationAt('2026-09-23', 'timeGridDay');
        handleSelectDate(getLocalizedDayJsFromMinutes('2026-11-05', 0));
        expect(viewDays.value.map((day) => day.format('YYYY-MM-DD'))).toEqual(['2026-11-05']);
    });
});

describe('useCalendarNavigation work week', () => {
    const format = (days: { format: (template: string) => string }[]) =>
        days.map((day) => day.format('ddd D'));

    test('shows Monday to Friday and moves a full week at a time', () => {
        const { viewDays, handleNext, handlePrev } = navigationAt('2026-09-23', 'timeGridWorkWeek');
        expect(format(viewDays.value)).toEqual(['Mon 21', 'Tue 22', 'Wed 23', 'Thu 24', 'Fri 25']);
        handleNext();
        expect(format(viewDays.value)).toEqual(['Mon 28', 'Tue 29', 'Wed 30', 'Thu 1', 'Fri 2']);
        handlePrev();
        handlePrev();
        expect(format(viewDays.value)).toEqual(['Mon 14', 'Tue 15', 'Wed 16', 'Thu 17', 'Fri 18']);
    });

    test('still requests the data of the full week', () => {
        const onDatesChange = vi.fn();
        const { emitDatesChange } = useCalendarNavigation({
            onDatesChange,
            scrollToCurrentTime: vi.fn(),
            initialDate: getLocalizedDayJsFromMinutes('2026-09-23', 0),
            initialView: 'timeGridWorkWeek',
        });
        emitDatesChange();
        const { start, end } = onDatesChange.mock.calls[0]![0];
        expect(end.diff(start, 'day')).toBe(7);
    });

    test('opens the full week for a link to a weekend day', () => {
        const { activeView, viewDays } = navigationAt('2026-09-26', 'timeGridWorkWeek');
        expect(activeView.value).toBe('timeGridWeek');
        expect(format(viewDays.value)).toContain('Sat 26');
    });
});
