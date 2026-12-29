import type { Dayjs } from 'dayjs';
import { getDayJsInstance } from './time';

/** Week number of an inclusive range like "W51", or null when it is not exactly one week. */
export function getWeekNumberLabel(start: Dayjs, end: Dayjs): string | null {
    // Ensure the configured first day of the week is applied before using startOf('week').
    getDayJsInstance();

    const isFullWeek =
        start.isSame(start.startOf('week'), 'day') && end.isSame(start.endOf('week'), 'day');
    return isFullWeek ? `W${start.week()}` : null;
}
