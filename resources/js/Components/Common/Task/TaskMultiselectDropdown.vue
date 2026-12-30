<script setup lang="ts">
import MultiselectDropdown from '@/packages/ui/src/Input/MultiselectDropdown.vue';
import type { Task } from '@/packages/api/src';
import { useProjectsQuery } from '@/utils/useProjectsQuery';
import { useTasksQuery } from '@/utils/useTasksQuery';
import { indexBy } from '@/utils/indexBy';
import { splitFilterTasks } from '@/utils/taskFilterOptions';
import { computed, ref } from 'vue';

const model = defineModel<string[]>({ default: () => [] });

const props = defineProps<{
    // Only offers the tasks of these projects, or all tasks without projects
    projectIds?: string[];
}>();

const { tasks } = useTasksQuery();
const { projects } = useProjectsQuery();
const projectsById = computed(() => indexBy(projects.value, 'id'));

const showHiddenTasks = ref(false);
const splitTasks = computed(() =>
    splitFilterTasks(tasks.value, projectsById.value, props.projectIds ?? [], model.value)
);
const items = computed(() =>
    showHiddenTasks.value ? splitTasks.value.available : splitTasks.value.visible
);

function getKeyFromItem(item: Task) {
    return item.id;
}

function getNameForItem(item: Task) {
    return item.name;
}

// Tasks of different projects can have the same name
function getProjectName(item: Task) {
    return projectsById.value.get(item.project_id)?.name ?? '';
}

function getProjectColor(item: Task) {
    return projectsById.value.get(item.project_id)?.color;
}

const emit = defineEmits<{
    submit: [];
}>();
</script>

<template>
    <MultiselectDropdown
        v-model="model"
        search-placeholder="Search for a Task..."
        :items="items"
        :get-key-from-item="getKeyFromItem"
        :get-name-for-item="getNameForItem"
        :get-description-for-item="getProjectName"
        :get-color-for-item="getProjectColor"
        no-item-label="No Task"
        @submit="emit('submit')">
        <template #trigger>
            <slot name="trigger"></slot>
        </template>
        <template v-if="showHiddenTasks || splitTasks.hidden.length > 0" #footer>
            <div class="mt-2 border-t border-card-background-separator pt-2">
                <button
                    type="button"
                    class="w-full rounded-md px-2 py-1.5 text-left text-sm text-text-secondary hover:bg-card-background-active hover:text-text-primary focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                    @click="showHiddenTasks = !showHiddenTasks">
                    {{
                        showHiddenTasks
                            ? 'Hide done and archived tasks'
                            : `Show done and archived tasks (${splitTasks.hidden.length})`
                    }}
                </button>
            </div>
        </template>
    </MultiselectDropdown>
</template>
