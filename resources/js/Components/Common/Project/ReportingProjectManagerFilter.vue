<script setup lang="ts">
import { computed } from 'vue';
import { UserIcon } from '@heroicons/vue/20/solid';
import ReportingFilterBadge from '@/Components/Common/Reporting/ReportingFilterBadge.vue';
import type { Member } from '@/packages/api/src';
import MultiselectDropdown from '@/packages/ui/src/Input/MultiselectDropdown.vue';
import { canViewMembers } from '@/utils/permissions';
import { getProjectManagers } from '@/utils/projectManagers';
import { useMembersQuery } from '@/utils/useMembersQuery';
import { useProjectsQuery } from '@/utils/useProjectsQuery';

const model = defineModel<string[]>({ required: true });

const emit = defineEmits<{
    submit: [];
}>();

const { members } = useMembersQuery({ enabled: canViewMembers });
const { projects } = useProjectsQuery();

const projectManagers = computed(() =>
    getProjectManagers(projects.value, members.value, model.value)
);

function getKeyFromItem(item: Member) {
    return item.id;
}

function getNameForItem(item: Member) {
    return item.name;
}
</script>

<template>
    <MultiselectDropdown
        v-if="canViewMembers()"
        v-model="model"
        search-placeholder="Search for a Project manager..."
        :items="projectManagers"
        :get-key-from-item="getKeyFromItem"
        :get-name-for-item="getNameForItem"
        @submit="emit('submit')">
        <template #trigger>
            <ReportingFilterBadge
                data-testid="project_manager_filter"
                :count="model.length"
                :active="model.length > 0"
                title="Project managers"
                :icon="UserIcon" />
        </template>
        <template v-if="projectManagers.length === 0" #footer>
            <p class="px-2 py-1.5 text-sm text-text-secondary">
                No project managers yet. Set them on a project.
            </p>
        </template>
    </MultiselectDropdown>
</template>
