<script setup lang="ts">
import type { Dayjs } from 'dayjs';
import DateRangeNavigator from '../Input/DateRangeNavigator.vue';
import CalendarPeriodPicker from './CalendarPeriodPicker.vue';
import CalendarSettingsPopover from './CalendarSettingsPopover.vue';
import type { CalendarSettings } from './calendarSettings';

defineProps<{
    rangeLabel: string;
    monthLabel: string;
    weekNumber: number;
    viewDays: Dayjs[];
    activeView: string;
    settings: CalendarSettings;
}>();

const emit = defineEmits<{
    prev: [];
    next: [];
    today: [];
    'select-date': [date: Dayjs];
    'change-view': [view: string];
    'update:settings': [value: CalendarSettings];
}>();
</script>

<template>
    <div class="flex items-center justify-between bg-default-background px-2 py-1.5">
        <div class="px-2 text-lg font-semibold text-text-primary" data-testid="calendar_month">
            {{ monthLabel }}
        </div>

        <!-- Right: date range and settings (which holds the week/day view) -->
        <div class="flex items-center gap-1">
            <DateRangeNavigator :label="rangeLabel" @previous="emit('prev')" @next="emit('next')">
                <template #trigger="{ triggerClass }">
                    <CalendarPeriodPicker
                        :label="rangeLabel"
                        :week-number="weekNumber"
                        :view-days="viewDays"
                        :trigger-class="triggerClass"
                        @select-date="(date) => emit('select-date', date)"
                        @today="emit('today')" />
                </template>
            </DateRangeNavigator>
            <CalendarSettingsPopover
                :settings="settings"
                :active-view="activeView"
                @change-view="(v) => emit('change-view', v)"
                @update:settings="(v) => emit('update:settings', v)" />
        </div>
    </div>
</template>
