<script setup lang="ts">
import { computed, nextTick, ref, watch, type Component } from 'vue';
import { useBreaksEnabled } from '@/packages/ui/src/utils/useBreaksEnabled';
import {
    ArrowsUpDownIcon,
    CheckCircleIcon,
    LockClosedIcon,
    MagnifyingGlassIcon,
    TagIcon,
    UserGroupIcon,
    UserIcon,
    UsersIcon,
} from '@heroicons/vue/20/solid';
import { FolderIcon } from '@heroicons/vue/16/solid';
import { Check, Coffee, Plus, X } from '@lucide/vue';
import { RadioGroupIndicator, RadioGroupItem, RadioGroupRoot, type AcceptableValue } from 'reka-ui';
import BillableIcon from '@/packages/ui/src/Icons/BillableIcon.vue';
import { useBillableRatesLock } from '@/packages/ui/src/utils/useBillableRatesLock';
import ReportingRoundingControls from '@/Components/Common/Reporting/ReportingRoundingControls.vue';
import TaskMultiselectDropdown from '@/Components/Common/Task/TaskMultiselectDropdown.vue';
import ClientMultiselectDropdown from '@/Components/Common/Client/ClientMultiselectDropdown.vue';
import MemberMultiselectDropdown from '@/Components/Common/Member/MemberMultiselectDropdown.vue';
import ReportingMemberTeamFilter from '@/Components/Common/MemberTeam/ReportingMemberTeamFilter.vue';
import ReportingDescriptionFilter from '@/Components/Common/Reporting/ReportingDescriptionFilter.vue';
import ReportingFilterBadge from '@/Components/Common/Reporting/ReportingFilterBadge.vue';
import ProjectMultiselectDropdown from '@/Components/Common/Project/ProjectMultiselectDropdown.vue';
import ReportingProjectManagerFilter from '@/Components/Common/Project/ReportingProjectManagerFilter.vue';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/packages/ui/src';
import { Button } from '@/packages/ui/src/Buttons';
import MainContainer from '@/packages/ui/src/MainContainer.vue';
import DateRangePicker from '@/packages/ui/src/Input/DateRangePicker.vue';
import TagDropdown from '@/packages/ui/src/Tag/TagDropdown.vue';
import { useTagsQuery } from '@/utils/useTagsQuery';
import { useTagsStore } from '@/utils/useTags';
import { canViewAllTimeEntries, canViewMembers, canViewMemberTeams } from '@/utils/permissions';
import type { TagMatchType } from '@/types/reporting';

type TimeEntryRoundingType = 'up' | 'down' | 'nearest';

const selectedMembers = defineModel<string[]>('selectedMembers', { required: true });
const selectedMemberTeams = defineModel<string[]>('selectedMemberTeams', { required: true });
const descriptionContains = defineModel<string>('descriptionContains', { required: true });
const selectedProjects = defineModel<string[]>('selectedProjects', { required: true });
const selectedProjectManagers = defineModel<string[]>('selectedProjectManagers', {
    required: true,
});
const selectedTasks = defineModel<string[]>('selectedTasks', { required: true });
const selectedClients = defineModel<string[]>('selectedClients', { required: true });
const selectedTags = defineModel<string[]>('selectedTags', { required: true });
const tagMatchType = defineModel<TagMatchType>('tagMatchType', { required: true });
const billable = defineModel<'true' | 'false' | null>('billable', { required: true });
const entryType = defineModel<'work' | 'break' | null>('entryType', { required: true });
const roundingEnabled = defineModel<boolean>('roundingEnabled', { required: true });
const roundingType = defineModel<TimeEntryRoundingType>('roundingType', { required: true });
const roundingMinutes = defineModel<number>('roundingMinutes', { required: true });
const startDate = defineModel<string>('startDate', { required: true });
const endDate = defineModel<string>('endDate', { required: true });

const { locked: billableRatesLocked, requestUpgrade } = useBillableRatesLock();

const emit = defineEmits<{
    submit: [];
}>();

const breaksEnabled = useBreaksEnabled();

const { tags } = useTagsQuery();

const tagMatchOptions: { value: TagMatchType; label: string }[] = [
    { value: 'contains', label: 'Contains' },
    { value: 'not_contains', label: 'Does Not Contain' },
];

function selectTagMatchType(value: AcceptableValue) {
    tagMatchType.value = value as TagMatchType;
    emit('submit');
}

type FilterKey =
    | 'members'
    | 'memberTeams'
    | 'projectManagers'
    | 'projects'
    | 'tasks'
    | 'clients'
    | 'tags'
    | 'description'
    | 'billable'
    | 'rounding';

interface FilterOption {
    key: FilterKey;
    label: string;
    icon: Component;
    active: boolean;
    available?: boolean;
}

const filterOptions = computed(() => {
    const options: FilterOption[] = [
        {
            key: 'members',
            label: 'Members',
            icon: UserGroupIcon,
            active: selectedMembers.value.length > 0,
        },
        {
            key: 'memberTeams',
            label: 'Teams',
            icon: UsersIcon,
            active: selectedMemberTeams.value.length > 0,
            available: canViewMemberTeams(),
        },
        {
            key: 'projects',
            label: 'Projects',
            icon: FolderIcon,
            active: selectedProjects.value.length > 0,
        },
        {
            key: 'projectManagers',
            label: 'Project managers',
            icon: UserIcon,
            active: selectedProjectManagers.value.length > 0,
            available: canViewMembers(),
        },
        {
            key: 'tasks',
            label: 'Tasks',
            icon: CheckCircleIcon,
            active: selectedTasks.value.length > 0,
        },
        {
            key: 'clients',
            label: 'Clients',
            icon: FolderIcon,
            active: selectedClients.value.length > 0,
        },
        { key: 'tags', label: 'Tags', icon: TagIcon, active: selectedTags.value.length > 0 },
        {
            key: 'description',
            label: 'Description',
            icon: MagnifyingGlassIcon,
            active: descriptionContains.value !== '',
        },
        {
            key: 'billable',
            label: 'Billable',
            icon: BillableIcon,
            active: billable.value !== null,
        },
        {
            key: 'rounding',
            label: 'Rounding',
            icon: ArrowsUpDownIcon,
            active: roundingEnabled.value,
        },
    ];
    return options.filter((option) => option.available !== false);
});

// Always in the bar. More of them do not fit on one row next to the period.
const defaultFilters: FilterKey[] = canViewAllTimeEntries()
    ? ['members', 'projects', 'clients']
    : ['projects', 'clients'];

// The bar also shows the filters that are used, the others are in the "Add filter" menu. A filter
// stays when its last value is removed, so that its dropdown does not disappear while it is open.
const shownFilters = ref(new Set(defaultFilters));
watch(
    () => filterOptions.value.filter((option) => option.active).map((option) => option.key),
    (activeKeys) => activeKeys.forEach((key) => shownFilters.value.add(key)),
    { immediate: true }
);
const canClearFilters = computed(
    () =>
        filterOptions.value.some((option) => option.active) ||
        shownFilters.value.size > defaultFilters.length ||
        entryType.value !== 'work'
);
const hiddenFilters = computed(() =>
    filterOptions.value.filter((option) => !shownFilters.value.has(option.key))
);

const filterBar = ref<HTMLElement | null>(null);
const billableOpen = ref(false);
let addedFilter: FilterKey | null = null;

function addFilter(key: FilterKey) {
    if (key === 'billable' && billableRatesLocked.value) {
        requestUpgrade();
        return;
    }
    addedFilter = key;
    shownFilters.value.add(key);
}

// Opens the added filter once the menu is closed. Before that, the menu would take the focus back.
async function openAddedFilter(event: Event) {
    if (!addedFilter) return;
    event.preventDefault();
    const key = addedFilter;
    addedFilter = null;
    await nextTick();
    if (key === 'billable') {
        // A select does not open on a click event
        billableOpen.value = true;
        return;
    }
    const filter = filterBar.value?.querySelector<HTMLElement>(`[data-filter="${key}"]`);
    (filter?.querySelector('button') ?? filter)?.click();
}

// Back to the defaults of useReportingFilters. The period is not a filter, so it stays.
function clearFilters() {
    selectedMembers.value = [];
    selectedMemberTeams.value = [];
    selectedProjectManagers.value = [];
    selectedProjects.value = [];
    selectedTasks.value = [];
    selectedClients.value = [];
    selectedTags.value = [];
    tagMatchType.value = 'contains';
    descriptionContains.value = '';
    billable.value = null;
    entryType.value = 'work';
    roundingEnabled.value = false;
    shownFilters.value = new Set(defaultFilters);
    emit('submit');
}

async function createTag(name: string) {
    return await useTagsStore().createTag(name);
}
</script>

<template>
    <div class="py-2.5 w-full border-b border-default-background-separator">
        <MainContainer class="sm:flex space-y-4 sm:space-y-0 justify-between">
            <div ref="filterBar" class="flex flex-wrap items-center gap-x-3 gap-y-2">
                <div class="text-sm font-medium">Filters</div>
                <MemberMultiselectDropdown
                    v-if="shownFilters.has('members')"
                    v-model="selectedMembers"
                    data-filter="members"
                    @submit="emit('submit')">
                    <template #trigger>
                        <ReportingFilterBadge
                            :count="selectedMembers.length"
                            :active="selectedMembers.length > 0"
                            title="Members"
                            :icon="UserGroupIcon" />
                    </template>
                </MemberMultiselectDropdown>
                <ReportingMemberTeamFilter
                    v-if="shownFilters.has('memberTeams')"
                    v-model="selectedMemberTeams"
                    data-filter="memberTeams"
                    @submit="emit('submit')" />
                <ProjectMultiselectDropdown
                    v-if="shownFilters.has('projects')"
                    v-model="selectedProjects"
                    data-filter="projects"
                    @submit="emit('submit')">
                    <template #trigger>
                        <ReportingFilterBadge
                            :count="selectedProjects.length"
                            :active="selectedProjects.length > 0"
                            title="Projects"
                            :icon="FolderIcon" />
                    </template>
                </ProjectMultiselectDropdown>
                <ReportingProjectManagerFilter
                    v-if="shownFilters.has('projectManagers')"
                    v-model="selectedProjectManagers"
                    data-filter="projectManagers"
                    @submit="emit('submit')" />
                <TaskMultiselectDropdown
                    v-if="shownFilters.has('tasks')"
                    v-model="selectedTasks"
                    :project-ids="selectedProjects"
                    data-filter="tasks"
                    @submit="emit('submit')">
                    <template #trigger>
                        <ReportingFilterBadge
                            :count="selectedTasks.length"
                            :active="selectedTasks.length > 0"
                            title="Tasks"
                            :icon="CheckCircleIcon" />
                    </template>
                </TaskMultiselectDropdown>
                <ClientMultiselectDropdown
                    v-if="shownFilters.has('clients')"
                    v-model="selectedClients"
                    data-filter="clients"
                    @submit="emit('submit')">
                    <template #trigger>
                        <ReportingFilterBadge
                            :count="selectedClients.length"
                            :active="selectedClients.length > 0"
                            title="Clients"
                            :icon="FolderIcon" />
                    </template>
                </ClientMultiselectDropdown>
                <TagDropdown
                    v-if="shownFilters.has('tags')"
                    v-model="selectedTags"
                    :create-tag
                    :tags="tags"
                    @submit="emit('submit')">
                    <template #trigger>
                        <ReportingFilterBadge
                            :count="selectedTags.length"
                            :active="selectedTags.length > 0"
                            title="Tags"
                            data-filter="tags"
                            :icon="TagIcon" />
                    </template>
                    <template #content-before-list>
                        <div class="mt-2 border-b border-card-background-separator pb-2">
                            <div
                                id="tag-match-type-label"
                                class="mb-1.5 px-2 text-xs font-medium text-text-tertiary uppercase">
                                Match
                            </div>
                            <RadioGroupRoot
                                :model-value="tagMatchType"
                                aria-labelledby="tag-match-type-label"
                                class="space-y-1"
                                @update:model-value="selectTagMatchType">
                                <RadioGroupItem
                                    v-for="option in tagMatchOptions"
                                    :key="option.value"
                                    :value="option.value"
                                    class="relative flex w-full items-center rounded-md py-1.5 pl-2 pr-8 text-left text-sm font-medium text-text-secondary hover:bg-card-background-active data-[state=checked]:text-text-primary">
                                    {{ option.label }}
                                    <span
                                        class="absolute right-2 flex h-3.5 w-3.5 items-center justify-center">
                                        <RadioGroupIndicator>
                                            <Check class="h-4 w-4" />
                                        </RadioGroupIndicator>
                                    </span>
                                </RadioGroupItem>
                            </RadioGroupRoot>
                        </div>
                    </template>
                </TagDropdown>
                <ReportingDescriptionFilter
                    v-if="shownFilters.has('description')"
                    v-model="descriptionContains"
                    data-filter="description" />

                <Button
                    v-if="shownFilters.has('billable') && billableRatesLocked"
                    variant="outline"
                    size="sm"
                    data-testid="billable_filter_locked"
                    @click="requestUpgrade">
                    <BillableIcon class="h-4 text-text-quaternary" />
                    <span class="text-text-secondary">Billable</span>
                    <LockClosedIcon class="!w-3 text-text-tertiary" />
                </Button>
                <Select
                    v-else-if="shownFilters.has('billable')"
                    v-model="billable"
                    v-model:open="billableOpen"
                    @update:model-value="emit('submit')">
                    <SelectTrigger
                        data-filter="billable"
                        size="sm"
                        variant="outline"
                        :active="billable !== null"
                        :show-chevron="false">
                        <SelectValue class="flex items-center gap-2">
                            <BillableIcon
                                class="h-4"
                                :class="
                                    billable !== null
                                        ? 'dark:text-accent-300/80 text-accent-400/80'
                                        : 'text-text-quaternary'
                                " />
                            <span class="text-text-secondary">{{
                                billable === 'false' ? 'Non Billable' : 'Billable'
                            }}</span>
                        </SelectValue>
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem :value="null">Both</SelectItem>
                        <SelectItem value="true">Billable</SelectItem>
                        <SelectItem value="false">Non Billable</SelectItem>
                    </SelectContent>
                </Select>
                <Select
                    v-if="breaksEnabled"
                    v-model="entryType"
                    @update:model-value="emit('submit')">
                    <SelectTrigger
                        size="sm"
                        variant="outline"
                        :active="entryType !== null"
                        :show-chevron="false">
                        <SelectValue class="flex items-center gap-2">
                            <Coffee
                                class="h-4 w-4"
                                :class="
                                    entryType !== null
                                        ? 'dark:text-accent-300/80 text-accent-400/80'
                                        : 'text-text-quaternary'
                                " />
                            <span class="text-text-secondary">{{
                                entryType === null
                                    ? 'Type'
                                    : entryType === 'break'
                                      ? 'Breaks'
                                      : 'Work time'
                            }}</span>
                        </SelectValue>
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem :value="null">Both</SelectItem>
                        <SelectItem value="work">Work time</SelectItem>
                        <SelectItem value="break">Breaks</SelectItem>
                    </SelectContent>
                </Select>
                <ReportingRoundingControls
                    v-if="shownFilters.has('rounding')"
                    v-model:enabled="roundingEnabled"
                    v-model:type="roundingType"
                    v-model:minutes="roundingMinutes"
                    data-filter="rounding"
                    @change="emit('submit')" />
                <DropdownMenu v-if="hiddenFilters.length > 0">
                    <DropdownMenuTrigger as-child>
                        <Button variant="outline" size="sm" class="border-dashed">
                            <Plus class="-ml-0.5 h-4 w-4 text-text-quaternary" />
                            <span class="text-nowrap">Add filter</span>
                        </Button>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent
                        align="start"
                        class="min-w-48"
                        @close-auto-focus="openAddedFilter">
                        <DropdownMenuItem
                            v-for="option in hiddenFilters"
                            :key="option.key"
                            class="gap-2"
                            @select="addFilter(option.key)">
                            <component :is="option.icon" class="h-4 w-4 text-icon-default" />
                            <span>{{ option.label }}</span>
                            <LockClosedIcon
                                v-if="option.key === 'billable' && billableRatesLocked"
                                class="ml-auto !w-3 text-text-tertiary" />
                        </DropdownMenuItem>
                    </DropdownMenuContent>
                </DropdownMenu>
                <Button
                    v-if="canClearFilters"
                    variant="ghost"
                    size="sm"
                    class="gap-1 px-2"
                    aria-label="Clear filters"
                    @click="clearFilters">
                    <X class="h-4 w-4 text-text-quaternary" />
                    <span class="text-text-secondary">Clear</span>
                </Button>
            </div>
            <div>
                <DateRangePicker
                    v-model:start="startDate"
                    v-model:end="endDate"
                    @submit="emit('submit')" />
            </div>
        </MainContainer>
    </div>
</template>
