import { computed, ref } from 'vue';
import type { Dayjs } from 'dayjs';
import { getLocalizedDayJs } from '../utils/time';
import { getWeekStartDayNumber } from '../utils/settings';
import { getDateRangeLabel, getMonthRangeLabel } from '../utils/dateRange';
import type { CalendarView } from './calendarSettings';

function isWeekend(day: Dayjs): boolean {
    return day.day() === 0 || day.day() === 6;
}

export function useCalendarNavigation(callbacks: {
    onDatesChange: (payload: { start: Dayjs; end: Dayjs }) => void;
    scrollToCurrentTime: () => void;
    initialDate?: Dayjs | null;
    initialView?: CalendarView;
}) {
    // A link to a weekend day opens the full week, the work week would not show that day
    const hidesInitialDate =
        callbacks.initialView === 'timeGridWorkWeek' &&
        !!callbacks.initialDate &&
        isWeekend(callbacks.initialDate);
    const activeView = ref<string>(
        hidesInitialDate ? 'timeGridWeek' : (callbacks.initialView ?? 'timeGridWeek')
    );
    const currentDate = ref(callbacks.initialDate ?? getLocalizedDayJs());

    function getFirstDay(): number {
        return getWeekStartDayNumber();
    }

    // The whole period of the view, including the weekend that the work week hides
    const periodDays = computed<Dayjs[]>(() => {
        const numDays = activeView.value === 'timeGridDay' ? 1 : 7;

        if (numDays === 1) {
            return [currentDate.value.startOf('day')];
        }

        const firstDay = getFirstDay();
        const today = currentDate.value.startOf('day');
        const offset = (today.day() - firstDay + 7) % 7;
        const weekStart = today.subtract(offset, 'day');

        const days: Dayjs[] = [];
        for (let i = 0; i < numDays; i++) {
            days.push(weekStart.add(i, 'day'));
        }
        return days;
    });

    const viewDays = computed<Dayjs[]>(() =>
        activeView.value === 'timeGridWorkWeek'
            ? periodDays.value.filter((day) => !isWeekend(day))
            : periodDays.value
    );

    const rangeLabel = computed(() => {
        const days = viewDays.value;
        if (days.length === 0) return '';
        return getDateRangeLabel(days[0]!, days[days.length - 1]!);
    });

    // "December 2026", or both months when the week spans two
    const monthLabel = computed(() => {
        const days = viewDays.value;
        if (days.length === 0) return '';
        return getMonthRangeLabel(days[0]!, days[days.length - 1]!);
    });

    const weekNumber = computed(() => viewDays.value[0]!.week());

    function emitDatesChange() {
        const days = periodDays.value;
        if (days.length === 0) return;

        const start = days[0]!;
        const end = days[days.length - 1]!.add(1, 'day');
        callbacks.onDatesChange({ start, end });
    }

    function handlePrev() {
        const numDays = periodDays.value.length;
        currentDate.value = currentDate.value.subtract(numDays, 'day');
        emitDatesChange();
        callbacks.scrollToCurrentTime();
    }

    function handleNext() {
        const numDays = periodDays.value.length;
        currentDate.value = currentDate.value.add(numDays, 'day');
        emitDatesChange();
        callbacks.scrollToCurrentTime();
    }

    function handleToday() {
        currentDate.value = getLocalizedDayJs();
        emitDatesChange();
        callbacks.scrollToCurrentTime();
    }

    // Shows the day, or the week that contains it
    function handleSelectDate(date: Dayjs) {
        currentDate.value = date;
        emitDatesChange();
        callbacks.scrollToCurrentTime();
    }

    function handleChangeView(view: string) {
        activeView.value = view;
        emitDatesChange();
        callbacks.scrollToCurrentTime();
    }

    return {
        activeView,
        currentDate,
        viewDays,
        rangeLabel,
        monthLabel,
        weekNumber,
        emitDatesChange,
        handlePrev,
        handleNext,
        handleToday,
        handleSelectDate,
        handleChangeView,
    };
}
