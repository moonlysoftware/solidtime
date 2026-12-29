<script setup lang="ts" generic="TValue extends string">
import { RadioGroupItem, RadioGroupRoot } from 'reka-ui';

// What the pie chart is divided by
const model = defineModel<TValue>({ required: true });
defineProps<{
    options: { value: TValue; label: string }[];
}>();
</script>

<template>
    <RadioGroupRoot
        v-model="model"
        aria-label="Divide pie chart by"
        orientation="horizontal"
        class="mx-auto flex w-fit rounded-md border border-border-secondary p-0.5 text-sm font-medium">
        <RadioGroupItem
            v-for="option in options"
            :key="option.value"
            :value="option.value"
            class="rounded px-2.5 py-0.5 text-text-tertiary transition hover:text-text-primary focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring data-[state=checked]:bg-tertiary data-[state=checked]:text-text-primary">
            {{ option.label }}
        </RadioGroupItem>
    </RadioGroupRoot>
</template>
