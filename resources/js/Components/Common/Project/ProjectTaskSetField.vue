<script setup lang="ts">
import { computed } from 'vue';
import { CheckCircleIcon } from '@heroicons/vue/20/solid';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/packages/ui/src';
import { Field, FieldDescription, FieldLabel } from '@/packages/ui/src/field';
import { useTaskSetsQuery } from '@/utils/useTaskSetsQuery';

const NO_TASK_SET = 'none';

// Undefined means the default task set, see createProject in useProjects.ts
const model = defineModel<string | null | undefined>({ required: true });

const { taskSets, defaultTaskSet } = useTaskSetsQuery();

const selected = computed({
    get: () => (model.value === undefined ? defaultTaskSet.value?.id : model.value) ?? NO_TASK_SET,
    set: (value: string) => {
        model.value = value === NO_TASK_SET ? null : value;
    },
});
const taskNames = computed(() =>
    taskSets.value
        .find((taskSet) => taskSet.id === selected.value)
        ?.tasks.map((task) => task.name)
        .join(', ')
);
</script>

<template>
    <Field v-if="taskSets.length > 0">
        <FieldLabel :icon="CheckCircleIcon" for="taskSet">Task set</FieldLabel>
        <Select v-model="selected">
            <SelectTrigger id="taskSet">
                <SelectValue />
            </SelectTrigger>
            <SelectContent>
                <SelectItem :value="NO_TASK_SET">No task set</SelectItem>
                <SelectItem v-for="taskSet in taskSets" :key="taskSet.id" :value="taskSet.id">
                    {{ taskSet.name }}
                </SelectItem>
            </SelectContent>
        </Select>
        <FieldDescription v-if="taskNames" class="line-clamp-2">{{ taskNames }}</FieldDescription>
    </Field>
</template>
