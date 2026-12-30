<script setup lang="ts">
import MultiselectDropdown from '@/packages/ui/src/Input/MultiselectDropdown.vue';
import { useProjectsQuery } from '@/utils/useProjectsQuery';
import { splitArchivedProjects } from '@/utils/activeProjects';
import type { Project } from '@/packages/api/src';
import { computed, ref } from 'vue';

const model = defineModel<string[]>({ default: () => [] });

const { projects } = useProjectsQuery();

const showArchivedProjects = ref(false);
const splitProjects = computed(() => splitArchivedProjects(projects.value, model.value));
const items = computed(() =>
    showArchivedProjects.value ? projects.value : splitProjects.value.visible
);

function getKeyFromItem(item: Project) {
    return item.id;
}

function getNameForItem(item: Project) {
    return item.name;
}

function getColorForItem(item: Project) {
    return item.color;
}

const emit = defineEmits<{
    submit: [];
}>();
</script>

<template>
    <MultiselectDropdown
        v-model="model"
        search-placeholder="Search for a Project..."
        :items="items"
        :get-key-from-item="getKeyFromItem"
        :get-name-for-item="getNameForItem"
        :get-color-for-item="getColorForItem"
        no-item-label="No Project"
        @submit="emit('submit')">
        <template #trigger>
            <slot name="trigger"></slot>
        </template>
        <template v-if="showArchivedProjects || splitProjects.hidden.length > 0" #footer>
            <div class="mt-2 border-t border-card-background-separator pt-2">
                <button
                    type="button"
                    class="w-full rounded-md px-2 py-1.5 text-left text-sm text-text-secondary hover:bg-card-background-active hover:text-text-primary focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                    @click="showArchivedProjects = !showArchivedProjects">
                    {{
                        showArchivedProjects
                            ? 'Hide archived projects'
                            : `Show archived projects (${splitProjects.hidden.length})`
                    }}
                </button>
            </div>
        </template>
    </MultiselectDropdown>
</template>
