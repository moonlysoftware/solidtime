<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { watchDebounced } from '@vueuse/core';
import { MagnifyingGlassIcon, XMarkIcon } from '@heroicons/vue/20/solid';
import ReportingFilterBadge from '@/Components/Common/Reporting/ReportingFilterBadge.vue';
import { Button } from '@/packages/ui/src';
import Dropdown from '@/packages/ui/src/Input/Dropdown.vue';
import TextInput from '@/packages/ui/src/Input/TextInput.vue';

const model = defineModel<string>({ required: true });

const open = ref(false);
const text = ref(model.value);

const title = computed(() => (model.value ? `Description: ${model.value}` : 'Description'));

function apply() {
    model.value = text.value.trim();
}

function clear() {
    text.value = '';
    apply();
}

// Search while typing, but not on every key
watchDebounced(text, apply, { debounce: 300 });

// Follow a change from outside, like clearing all filters. Keeps the spaces that are being typed.
watch(model, (value) => {
    if (value !== text.value.trim()) {
        text.value = value;
    }
});
</script>

<template>
    <Dropdown v-model="open" :close-on-content-click="false" @submit="apply">
        <template #trigger>
            <ReportingFilterBadge
                class="max-w-72 [&>span]:truncate"
                data-testid="description_filter"
                :active="model !== ''"
                :title="title"
                :icon="MagnifyingGlassIcon" />
        </template>
        <template #content>
            <div class="relative p-2">
                <TextInput
                    v-model="text"
                    type="text"
                    class="block w-full pr-9"
                    placeholder="Search in descriptions..."
                    aria-label="Search in descriptions"
                    maxlength="255"
                    autocomplete="off"
                    @keydown.enter.prevent="open = false" />
                <Button
                    v-if="text !== ''"
                    variant="ghost"
                    size="icon"
                    type="button"
                    class="absolute right-3 top-1/2 h-7 w-7 -translate-y-1/2"
                    aria-label="Clear description search"
                    @click="clear">
                    <XMarkIcon class="h-4 w-4" />
                </Button>
            </div>
        </template>
    </Dropdown>
</template>
