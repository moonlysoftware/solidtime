<script setup lang="ts">
import { computed } from 'vue';
import { DropdownMenuCheckboxItem } from '@/packages/ui/src';
import { getProjectManagers } from '@/utils/projectManagers';
import { useMembersQuery } from '@/utils/useMembersQuery';
import { useProjectsQuery } from '@/utils/useProjectsQuery';

const model = defineModel<string[]>({ required: true });

const { members } = useMembersQuery();
const { projects } = useProjectsQuery();

const projectManagers = computed(() =>
    getProjectManagers(projects.value, members.value, model.value)
);

function toggle(id: string) {
    model.value = model.value.includes(id)
        ? model.value.filter((selectedId) => selectedId !== id)
        : [...model.value, id];
}
</script>

<template>
    <DropdownMenuCheckboxItem
        v-for="member in projectManagers"
        :key="member.id"
        :model-value="model.includes(member.id)"
        @select.prevent="toggle(member.id)">
        {{ member.name }}
    </DropdownMenuCheckboxItem>
    <p v-if="projectManagers.length === 0" class="px-2 py-1.5 text-sm text-text-secondary">
        No project managers yet. Set them on a project.
    </p>
</template>
