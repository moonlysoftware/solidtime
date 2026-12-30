<script setup lang="ts">
import { computed, ref } from 'vue';
import { PlusIcon } from '@heroicons/vue/20/solid';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/packages/ui/src';
import SecondaryButton from '@/packages/ui/src/Buttons/SecondaryButton.vue';
import { getMissingTaskNames } from '@/utils/taskSets';
import { useTaskSets } from '@/utils/useTaskSets';
import { useTaskSetsQuery } from '@/utils/useTaskSetsQuery';
import { useTasksQuery } from '@/utils/useTasksQuery';

// DropdownMenu has no element, so the class goes to the button
defineOptions({ inheritAttrs: false });

const props = defineProps<{
    projectId: string;
}>();

const { taskSets } = useTaskSetsQuery();
const { tasks, isSuccess: tasksLoaded } = useTasksQuery();
const { addTaskSetToProject } = useTaskSets();

// Only task sets with tasks that the project does not have yet
const options = computed(() => {
    if (!tasksLoaded.value) return [];
    return taskSets.value
        .map((taskSet) => ({
            id: taskSet.id,
            name: taskSet.name,
            missingTaskNames: getMissingTaskNames(taskSet, tasks.value, props.projectId),
        }))
        .filter((option) => option.missingTaskNames.length > 0);
});

const saving = ref(false);

async function add(taskSetId: string) {
    saving.value = true;
    try {
        await addTaskSetToProject(taskSetId, props.projectId);
    } catch {
        // The notification tells what went wrong
    } finally {
        saving.value = false;
    }
}
</script>

<template>
    <DropdownMenu v-if="options.length > 0">
        <DropdownMenuTrigger as-child>
            <SecondaryButton :icon="PlusIcon" :loading="saving" v-bind="$attrs"
                >Add task set</SecondaryButton
            >
        </DropdownMenuTrigger>
        <DropdownMenuContent align="start" class="max-w-sm">
            <DropdownMenuItem
                v-for="option in options"
                :key="option.id"
                class="flex-col items-start cursor-pointer"
                @select="add(option.id)">
                <span class="font-medium">{{ option.name }}</span>
                <span class="text-xs text-text-secondary line-clamp-2">
                    {{ option.missingTaskNames.join(', ') }}
                </span>
            </DropdownMenuItem>
        </DropdownMenuContent>
    </DropdownMenu>
</template>
