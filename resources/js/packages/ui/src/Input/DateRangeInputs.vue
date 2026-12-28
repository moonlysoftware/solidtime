<script setup lang="ts">
import { computed, inject, ref, useId, watch, type ComputedRef } from 'vue';
import type { Organization } from '@/packages/api/src';
import Button from '../Buttons/Button.vue';
import { Field, FieldError, FieldLabel } from '../field';
import TextInput from './TextInput.vue';
import { getDateInputHint, parseDateInput } from '../utils/dateInput';
import { formatDate } from '../utils/time';

// Dates in the format 'YYYY-MM-DD', null when not selected
const props = defineProps<{
    start: string | null;
    end: string | null;
}>();

const emit = defineEmits<{
    apply: [range: { start: string; end: string }];
}>();

const id = useId();
const organization = inject<ComputedRef<Organization | undefined>>('organization');
const dateFormat = computed(() => organization?.value?.date_format);
const hint = computed(() => getDateInputHint(dateFormat.value));

const startInput = ref('');
const endInput = ref('');
const startError = ref('');
const endError = ref('');

watch(
    [() => props.start, () => props.end, dateFormat],
    () => {
        startInput.value = props.start ? formatDate(props.start, dateFormat.value) : '';
        endInput.value = props.end ? formatDate(props.end, dateFormat.value) : '';
        startError.value = '';
        endError.value = '';
    },
    { immediate: true }
);

function apply() {
    const start = parseDateInput(startInput.value, dateFormat.value);
    const end = parseDateInput(endInput.value, dateFormat.value);
    const invalidDate = `Enter a valid date (${hint.value})`;
    startError.value = start ? '' : invalidDate;
    endError.value = end ? '' : invalidDate;
    if (!start || !end) return;

    if (end < start) {
        endError.value = 'The end date is before the start date';
        return;
    }
    emit('apply', { start, end });
}
</script>

<template>
    <form class="flex items-start gap-2" novalidate @submit.prevent="apply">
        <Field class="flex-1 gap-1">
            <FieldLabel :for="`${id}-start`">Start date</FieldLabel>
            <TextInput
                :id="`${id}-start`"
                v-model="startInput"
                size="sm"
                class="w-full"
                autocomplete="off"
                :placeholder="hint"
                :aria-invalid="!!startError"
                :aria-describedby="startError ? `${id}-start-error` : undefined"
                @input="startError = ''" />
            <FieldError v-if="startError" :id="`${id}-start-error`" class="text-xs">
                {{ startError }}
            </FieldError>
        </Field>
        <Field class="flex-1 gap-1">
            <FieldLabel :for="`${id}-end`">End date</FieldLabel>
            <TextInput
                :id="`${id}-end`"
                v-model="endInput"
                size="sm"
                class="w-full"
                autocomplete="off"
                :placeholder="hint"
                :aria-invalid="!!endError"
                :aria-describedby="endError ? `${id}-end-error` : undefined"
                @input="endError = ''" />
            <FieldError v-if="endError" :id="`${id}-end-error`" class="text-xs">
                {{ endError }}
            </FieldError>
        </Field>
        <Button type="submit" variant="outline" size="xs" class="mt-[1.375rem]">Apply</Button>
    </form>
</template>
