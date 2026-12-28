<script setup lang="ts">
import { computed, ref } from 'vue';
import type { Dayjs } from 'dayjs';
import { CalendarIcon } from '@lucide/vue';
import { CalendarRoot } from 'reka-ui';
import { parseDate, type DateValue } from '@internationalized/date';
import { Button } from '../Buttons';
import { Popover, PopoverContent, PopoverTrigger } from '../popover';
import {
    CalendarCell,
    CalendarCellTrigger,
    CalendarGrid,
    CalendarGridBody,
    CalendarGridHead,
    CalendarGridRow,
    CalendarHeadCell,
    CalendarHeader,
    CalendarHeading,
    CalendarNextButton,
    CalendarPrevButton,
} from '../calendar';
import { firstDayIndex, getLocalizedDayJsFromMinutes, type WeekStartDay } from '../utils/time';

// The period label of the calendar toolbar. Opens a month overview to jump to a day or week.
const props = defineProps<{
    label: string;
    weekNumber: number;
    viewDays: Dayjs[];
    triggerClass?: string;
}>();

const emit = defineEmits<{
    'select-date': [date: Dayjs];
    today: [];
}>();

const open = ref(false);

const weekStartsOn = computed(() => firstDayIndex.value as WeekStartDay);

const shownDates = computed(() => props.viewDays.map((day) => day.format('YYYY-MM-DD')));

// The month that is opened first
const initialMonth = computed(() =>
    shownDates.value[0] ? parseDate(shownDates.value[0]) : undefined
);

function isShown(date: DateValue): boolean {
    return shownDates.value.includes(date.toString());
}

function toDay(date: DateValue): Dayjs {
    return getLocalizedDayJsFromMinutes(date.toString(), 0);
}

function selectDate(date: DateValue | undefined) {
    if (!date) return;
    open.value = false;
    emit('select-date', toDay(date));
}

function selectToday() {
    open.value = false;
    emit('today');
}
</script>

<template>
    <Popover v-model:open="open">
        <PopoverTrigger as-child>
            <Button
                type="button"
                variant="ghost"
                size="sm"
                :class="triggerClass"
                data-testid="calendar-title">
                <CalendarIcon class="h-4 w-4 shrink-0 text-icon-default" />
                <span class="min-w-0 truncate">{{ label }}</span>
                <span class="shrink-0 text-text-tertiary">&middot; W{{ weekNumber }}</span>
            </Button>
        </PopoverTrigger>
        <PopoverContent class="w-auto p-0" align="center" data-testid="calendar_period_picker">
            <CalendarRoot
                v-slot="{ grid, weekDays }"
                class="p-3"
                initial-focus
                :default-placeholder="initialMonth"
                :week-starts-on="weekStartsOn"
                @update:model-value="(date) => selectDate(date as DateValue | undefined)">
                <CalendarHeader>
                    <CalendarPrevButton />
                    <CalendarHeading />
                    <CalendarNextButton />
                </CalendarHeader>

                <CalendarGrid v-for="month in grid" :key="month.value.toString()" class="mt-4">
                    <CalendarGridHead>
                        <CalendarGridRow>
                            <CalendarHeadCell aria-label="Week">W</CalendarHeadCell>
                            <CalendarHeadCell v-for="day in weekDays" :key="day">
                                {{ day }}
                            </CalendarHeadCell>
                        </CalendarGridRow>
                    </CalendarGridHead>
                    <CalendarGridBody>
                        <CalendarGridRow
                            v-for="weekDates in month.rows"
                            :key="weekDates[0]!.toString()"
                            class="mt-2 w-full">
                            <td class="p-0">
                                <Button
                                    type="button"
                                    variant="ghost"
                                    class="h-8 w-8 p-0 text-xs font-normal text-text-tertiary"
                                    :aria-label="`Week ${toDay(weekDates[0]!).week()}`"
                                    @click="selectDate(weekDates[0])">
                                    {{ toDay(weekDates[0]!).week() }}
                                </Button>
                            </td>
                            <CalendarCell
                                v-for="weekDate in weekDates"
                                :key="weekDate.toString()"
                                :date="weekDate"
                                :data-shown="isShown(weekDate) || undefined"
                                class="data-[shown]:bg-accent first-of-type:rounded-l-md last-of-type:rounded-r-md">
                                <CalendarCellTrigger
                                    :day="weekDate"
                                    :month="month.value"
                                    class="data-[today]:font-bold" />
                            </CalendarCell>
                        </CalendarGridRow>
                    </CalendarGridBody>
                </CalendarGrid>
            </CalendarRoot>
            <div class="border-t border-border-secondary p-2">
                <Button
                    type="button"
                    variant="ghost"
                    size="sm"
                    class="w-full justify-center"
                    @click="selectToday">
                    Today
                </Button>
            </div>
        </PopoverContent>
    </Popover>
</template>
