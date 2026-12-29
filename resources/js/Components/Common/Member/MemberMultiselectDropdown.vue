<script setup lang="ts">
import MultiselectDropdown from '@/packages/ui/src/Input/MultiselectDropdown.vue';
import { useMembersQuery } from '@/utils/useMembersQuery';
import { splitFormerMembers } from '@/utils/activeMembers';
import type { Member } from '@/packages/api/src';
import { computed, ref } from 'vue';

const model = defineModel<string[]>({ default: () => [] });

const { members } = useMembersQuery();

const showFormerMembers = ref(false);
const splitMembers = computed(() => splitFormerMembers(members.value, model.value));
const items = computed(() =>
    showFormerMembers.value ? members.value : splitMembers.value.visible
);

function getKeyFromItem(item: Member) {
    return item.id;
}

function getNameForItem(item: Member) {
    return item.name;
}

const emit = defineEmits<{
    submit: [];
}>();
</script>

<template>
    <MultiselectDropdown
        v-model="model"
        search-placeholder="Search for a Member..."
        :items="items"
        :get-key-from-item="getKeyFromItem"
        :get-name-for-item="getNameForItem"
        @submit="emit('submit')">
        <template #trigger>
            <slot name="trigger"></slot>
        </template>
        <template v-if="showFormerMembers || splitMembers.hidden.length > 0" #footer>
            <div class="mt-2 border-t border-card-background-separator pt-2">
                <button
                    type="button"
                    class="w-full rounded-md px-2 py-1.5 text-left text-sm text-text-secondary hover:bg-card-background-active hover:text-text-primary focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                    @click="showFormerMembers = !showFormerMembers">
                    {{
                        showFormerMembers
                            ? 'Hide former members'
                            : `Show former members (${splitMembers.hidden.length})`
                    }}
                </button>
            </div>
        </template>
    </MultiselectDropdown>
</template>
