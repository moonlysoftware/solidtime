<script setup lang="ts">
import MultiselectDropdown from '@/packages/ui/src/Input/MultiselectDropdown.vue';
import type { MemberTeam } from '@/packages/api/src';
import { useMemberTeamsQuery } from '@/utils/useMemberTeamsQuery';

const { memberTeams } = useMemberTeamsQuery();

function getKeyFromItem(item: MemberTeam) {
    return item.id;
}

function getNameForItem(item: MemberTeam) {
    return item.name;
}

const emit = defineEmits<{
    submit: [];
}>();
</script>

<template>
    <MultiselectDropdown
        search-placeholder="Search for a Team..."
        :items="memberTeams"
        :get-key-from-item="getKeyFromItem"
        :get-name-for-item="getNameForItem"
        @submit="emit('submit')">
        <template #trigger>
            <slot name="trigger"></slot>
        </template>
        <template v-if="memberTeams.length === 0" #footer>
            <p class="px-2 py-1.5 text-sm text-text-secondary">
                No teams yet. Create them on the Members page.
            </p>
        </template>
    </MultiselectDropdown>
</template>
