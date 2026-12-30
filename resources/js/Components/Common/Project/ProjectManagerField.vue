<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { UserIcon } from '@heroicons/vue/20/solid';
import { ChevronDown } from '@lucide/vue';
import {
    ComboboxAnchor,
    ComboboxContent,
    ComboboxInput,
    ComboboxItem,
    ComboboxRoot,
    ComboboxViewport,
} from 'radix-vue';
import { Button } from '@/packages/ui/src/Buttons';
import Dropdown from '@/packages/ui/src/Input/Dropdown.vue';
import { Field, FieldLabel } from '@/packages/ui/src/field';
import { canViewMembers } from '@/utils/permissions';
import { searchProjectManagers } from '@/utils/projectManagers';
import { useMembersQuery } from '@/utils/useMembersQuery';

const model = defineModel<string | null | undefined>({ required: true });

const { members } = useMembersQuery({ enabled: canViewMembers });

const open = ref(false);
const searchTerm = ref('');

watch(open, () => {
    searchTerm.value = '';
});

const filteredMembers = computed(() => searchProjectManagers(members.value, searchTerm.value));
const currentName = computed(
    () => members.value.find((member) => member.id === model.value)?.name ?? 'No project manager'
);

function select(memberId: string | null) {
    model.value = memberId;
    open.value = false;
}
</script>

<template>
    <Field v-if="canViewMembers()">
        <FieldLabel for="projectManager" :icon="UserIcon">Project manager</FieldLabel>
        <Dropdown v-model="open" align="start" :close-on-content-click="false">
            <template #trigger>
                <Button
                    id="projectManager"
                    type="button"
                    variant="input"
                    class="w-full justify-between">
                    <span class="truncate">{{ currentName }}</span>
                    <ChevronDown class="w-4 h-4 text-icon-default" />
                </Button>
            </template>
            <template #content>
                <!-- kept open so the list stays visible during the popover close animation -->
                <ComboboxRoot
                    v-model:search-term="searchTerm"
                    :open="true"
                    class="relative"
                    :filter-function="(val: string[]) => val"
                    @update:open="
                        (value: boolean) => {
                            if (!value) open = false;
                        }
                    ">
                    <ComboboxAnchor>
                        <ComboboxInput
                            auto-focus
                            class="bg-card-background border-0 placeholder-text-tertiary text-sm text-text-primary py-2.5 focus:ring-0 border-b border-card-background-separator focus:border-card-background-separator w-full"
                            placeholder="Search for a project manager..." />
                    </ComboboxAnchor>
                    <ComboboxContent
                        :dismiss-able="false"
                        position="inline"
                        class="w-80 max-w-full max-h-60 overflow-y-auto">
                        <ComboboxViewport>
                            <ComboboxItem
                                v-if="searchTerm === ''"
                                value="none"
                                class="px-3 py-2.5 text-sm text-text-secondary data-[highlighted]:bg-card-background-active cursor-default"
                                @select.prevent="select(null)">
                                No project manager
                            </ComboboxItem>
                            <ComboboxItem
                                v-for="member in filteredMembers"
                                :key="member.id"
                                :value="member.id"
                                class="px-3 py-1.5 text-sm text-text-primary data-[highlighted]:bg-card-background-active cursor-default"
                                @select.prevent="select(member.id)">
                                <div class="truncate">{{ member.name }}</div>
                                <div class="truncate text-xs text-text-tertiary">
                                    {{ member.email }}
                                </div>
                            </ComboboxItem>
                        </ComboboxViewport>
                    </ComboboxContent>
                </ComboboxRoot>
            </template>
        </Dropdown>
    </Field>
</template>
