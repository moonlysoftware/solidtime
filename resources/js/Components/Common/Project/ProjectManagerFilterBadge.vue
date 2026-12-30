<script setup lang="ts">
import { computed } from 'vue';
import { UserIcon } from '@heroicons/vue/16/solid';
import BaseFilterBadge from '@/Components/Common/Project/BaseFilterBadge.vue';
import ProjectManagerFilterOptions from '@/Components/Common/Project/ProjectManagerFilterOptions.vue';
import { canViewMembers } from '@/utils/permissions';
import { useMembersQuery } from '@/utils/useMembersQuery';

const model = defineModel<string[]>({ required: true });

const { members } = useMembersQuery({ enabled: canViewMembers });

const label = computed(() => {
    const selected = `${model.value.length} selected`;
    if (model.value.length !== 1) return selected;
    return members.value.find((member) => member.id === model.value[0])?.name ?? selected;
});
</script>

<template>
    <BaseFilterBadge
        :icon="UserIcon"
        :label="label"
        filter-name="Project manager"
        @remove="model = []">
        <ProjectManagerFilterOptions v-model="model" />
    </BaseFilterBadge>
</template>
