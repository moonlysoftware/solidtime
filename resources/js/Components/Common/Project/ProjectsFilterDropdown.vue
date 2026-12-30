<script setup lang="ts">
import { ref } from 'vue';
import { UserGroupIcon, UserIcon, GlobeAltIcon } from '@heroicons/vue/16/solid';
import ListFilterIcon from '@/packages/ui/src/Icons/ListFilterIcon.vue';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
    DropdownMenuSub,
    DropdownMenuSubTrigger,
    DropdownMenuSubContent,
    DropdownMenuCheckboxItem,
    DropdownMenuSeparator,
} from '@/packages/ui/src';
import { Button } from '@/packages/ui/src';
import type { Client } from '@/packages/api/src';
import ProjectManagerFilterOptions from '@/Components/Common/Project/ProjectManagerFilterOptions.vue';
import { canViewMembers } from '@/utils/permissions';
import { NO_CLIENT_ID } from './constants';

export interface ProjectFilters {
    visibility: 'public' | 'private' | 'all';
    clientIds: string[];
    projectManagerIds: string[];
}

const props = defineProps<{
    filters: ProjectFilters;
    clients: Client[];
}>();

const emit = defineEmits<{
    'update:filters': [filters: ProjectFilters];
}>();

const visibilityOptions = [
    { id: 'public' as const, name: 'Public' },
    { id: 'private' as const, name: 'Private' },
];

const open = ref(false);

function updateVisibility(visibility: 'public' | 'private' | 'all') {
    emit('update:filters', {
        ...props.filters,
        visibility,
    });
    open.value = false;
}

function toggleClient(clientId: string) {
    const clientIds = props.filters.clientIds.includes(clientId)
        ? props.filters.clientIds.filter((id) => id !== clientId)
        : [...props.filters.clientIds, clientId];

    emit('update:filters', {
        ...props.filters,
        clientIds,
    });
}

function toggleNoClient() {
    const clientIds = props.filters.clientIds.includes(NO_CLIENT_ID)
        ? props.filters.clientIds.filter((id) => id !== NO_CLIENT_ID)
        : [...props.filters.clientIds, NO_CLIENT_ID];

    emit('update:filters', {
        ...props.filters,
        clientIds,
    });
}
</script>

<template>
    <DropdownMenu v-model:open="open">
        <DropdownMenuTrigger as-child>
            <!-- -ml-1.5 cancels the icon's inset inside the button so it sits flush with the toolbar's left padding -->
            <Button
                variant="ghost"
                size="icon"
                class="-ml-1.5 h-7 w-7 flex-shrink-0"
                aria-label="Filter projects">
                <ListFilterIcon class="h-4 w-4 text-icon-default" />
            </Button>
        </DropdownMenuTrigger>
        <DropdownMenuContent align="start" class="w-56">
            <!-- Visibility Filter -->
            <DropdownMenuSub>
                <DropdownMenuSubTrigger class="gap-2">
                    <GlobeAltIcon class="h-4 w-4 text-icon-default" />
                    <span>Visibility</span>
                </DropdownMenuSubTrigger>
                <DropdownMenuSubContent>
                    <DropdownMenuItem
                        v-for="option in visibilityOptions"
                        :key="option.id"
                        :class="[
                            filters.visibility === option.id && 'bg-accent text-accent-foreground',
                        ]"
                        @click="updateVisibility(option.id)">
                        {{ option.name }}
                    </DropdownMenuItem>
                </DropdownMenuSubContent>
            </DropdownMenuSub>

            <!-- Project Manager Filter -->
            <DropdownMenuSub v-if="canViewMembers()">
                <DropdownMenuSubTrigger class="gap-2">
                    <UserIcon class="h-4 w-4 text-icon-default" />
                    <span>Project manager</span>
                </DropdownMenuSubTrigger>
                <DropdownMenuSubContent class="max-h-[300px] overflow-y-auto">
                    <ProjectManagerFilterOptions
                        :model-value="filters.projectManagerIds"
                        @update:model-value="
                            emit('update:filters', { ...filters, projectManagerIds: $event })
                        " />
                </DropdownMenuSubContent>
            </DropdownMenuSub>

            <!-- Client Filter -->
            <DropdownMenuSub v-if="clients.length > 0">
                <DropdownMenuSubTrigger class="gap-2">
                    <UserGroupIcon class="h-4 w-4 text-icon-default" />
                    <span>Client</span>
                </DropdownMenuSubTrigger>
                <DropdownMenuSubContent class="max-h-[300px] overflow-y-auto">
                    <DropdownMenuCheckboxItem
                        :model-value="filters.clientIds.includes(NO_CLIENT_ID)"
                        @select.prevent="toggleNoClient">
                        No client
                    </DropdownMenuCheckboxItem>
                    <DropdownMenuSeparator />
                    <DropdownMenuCheckboxItem
                        v-for="client in clients"
                        :key="client.id"
                        :model-value="filters.clientIds.includes(client.id)"
                        @select.prevent="toggleClient(client.id)">
                        {{ client.name }}
                    </DropdownMenuCheckboxItem>
                </DropdownMenuSubContent>
            </DropdownMenuSub>
        </DropdownMenuContent>
    </DropdownMenu>
</template>
