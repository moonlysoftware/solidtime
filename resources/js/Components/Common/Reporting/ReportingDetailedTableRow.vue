<script setup lang="ts">
import { computed, ref } from 'vue';
import { DocumentDuplicateIcon, PencilIcon, PlayIcon, TrashIcon } from '@heroicons/vue/20/solid';
import MainContainer from '@/packages/ui/src/MainContainer.vue';
import TimeTrackerStartStop from '@/packages/ui/src/TimeTrackerStartStop.vue';
import TimeEntryRangeSelector from '@/packages/ui/src/TimeEntry/TimeEntryRangeSelector.vue';
import TimeEntryDescriptionInput from '@/packages/ui/src/TimeEntry/TimeEntryDescriptionInput.vue';
import TimeEntryRowDurationInput from '@/packages/ui/src/TimeEntry/TimeEntryRowDurationInput.vue';
import TimeEntryMoreOptionsDropdown from '@/packages/ui/src/TimeEntry/TimeEntryMoreOptionsDropdown.vue';
import BreakLabel from '@/packages/ui/src/TimeEntry/BreakLabel.vue';
import BillableToggleButton from '@/packages/ui/src/Input/BillableToggleButton.vue';
import TagDropdown from '@/packages/ui/src/Tag/TagDropdown.vue';
import TimeTrackerProjectTaskDropdown from '@/packages/ui/src/TimeTracker/TimeTrackerProjectTaskDropdown.vue';
import {
    Checkbox,
    ContextMenu,
    ContextMenuContent,
    ContextMenuItem,
    ContextMenuSeparator,
    ContextMenuTrigger,
    TimeEntryEditModal,
} from '@/packages/ui/src';
import { useBreaksEnabled } from '@/packages/ui/src/utils/useBreaksEnabled';
import { suggestProjectsAndTasks } from '@/utils/projectTaskSuggestions';
import type {
    Client,
    CreateClientBody,
    CreateProjectBody,
    Member,
    Project,
    Tag,
    Task,
    TimeEntry,
} from '@/packages/api/src';

const props = defineProps<{
    timeEntry: TimeEntry;
    projects: Project[];
    tasks: Task[];
    tags: Tag[];
    clients: Client[];
    members: Member[];
    createTag: (name: string) => Promise<Tag | undefined>;
    createProject: (project: CreateProjectBody) => Promise<Project | undefined>;
    createClient: (client: CreateClientBody) => Promise<Client | undefined>;
    onStartStopClick: () => void;
    deleteTimeEntry: () => void;
    duplicateTimeEntry: () => void;
    updateTimeEntry: (timeEntry: TimeEntry) => void;
    currency: string;
    organizationBillableRate: number | null;
    canCreateProject: boolean;
    enableEstimatedTime: boolean;
    showMember: boolean;
    selected: boolean;
}>();

const emit = defineEmits<{ selected: []; unselected: [] }>();

const showEditModal = ref(false);

const breaksEnabled = useBreaksEnabled();
const isBreak = computed(() => props.timeEntry.type === 'break');
// The server rejects new breaks when breaks are disabled for the organization
const canRecreate = computed(() => !isBreak.value || breaksEnabled.value);

const project = computed(() =>
    props.projects.find((project) => project.id === props.timeEntry.project_id)
);
const task = computed(() => props.tasks.find((task) => task.id === props.timeEntry.task_id));
const client = computed(() =>
    props.clients.find((client) => client.id === project.value?.client_id)
);
const memberName = computed(
    () => props.members.find((member) => member.user_id === props.timeEntry.user_id)?.name ?? ''
);
const projectTitle = computed(() =>
    [project.value?.name, client.value?.name].filter(Boolean).join(' • ')
);
const tagNames = computed(() =>
    props.tags
        .filter((tag) => props.timeEntry.tags.includes(tag.id))
        .map((tag) => tag.name)
        .join(', ')
);

const projectTaskDropdownProps = computed(() => ({
    description: props.timeEntry.description,
    timeEntryId: props.timeEntry.id,
    suggest: suggestProjectsAndTasks,
    createProject: props.createProject,
    createClient: props.createClient,
    canCreateProject: props.canCreateProject,
    clients: props.clients,
    projects: props.projects,
    tasks: props.tasks,
    project: props.timeEntry.project_id,
    task: props.timeEntry.task_id,
    currency: props.currency,
    organizationBillableRate: props.organizationBillableRate,
    enableEstimatedTime: props.enableEstimatedTime,
    align: 'start' as const,
}));

const cellButtonClass =
    'flex w-full min-w-0 items-center rounded-lg px-1.5 py-1 text-left text-sm transition hover:bg-card-background-separator focus:outline-none focus-visible:ring-2 focus-visible:ring-ring';

function update(changes: Partial<TimeEntry>) {
    props.updateTimeEntry({ ...props.timeEntry, ...changes });
}

function updateProjectAndTask(projectId: string, taskId: string) {
    const newProject = props.projects.find((project) => project.id === projectId);
    update({
        project_id: projectId,
        task_id: taskId,
        billable: newProject ? newProject.is_billable : props.timeEntry.billable,
    });
}

function onSelectChange(checked: boolean) {
    if (checked) {
        emit('selected');
    } else {
        emit('unselected');
    }
}

async function handleUpdateTimeEntry(updatedEntry: TimeEntry) {
    props.updateTimeEntry(updatedEntry);
    showEditModal.value = false;
}

async function handleDeleteTimeEntry() {
    props.deleteTimeEntry();
    showEditModal.value = false;
}
</script>

<template>
    <ContextMenu>
        <ContextMenuTrigger as-child>
            <div
                role="row"
                class="border-b border-default-background-separator bg-row-background transition"
                data-testid="time_entry_row">
                <MainContainer>
                    <div
                        class="group grid items-center gap-x-3 py-1.5 [grid-template-columns:var(--detailed-columns)]">
                        <div role="cell" class="flex">
                            <Checkbox :checked="selected" @update:checked="onSelectChange" />
                        </div>
                        <div role="cell" class="min-w-0" :title="timeEntry.description ?? ''">
                            <div v-if="isBreak" class="flex min-w-0 items-center space-x-2">
                                <BreakLabel class="shrink-0" />
                                <span class="truncate text-sm text-text-secondary">
                                    {{ timeEntry.description }}
                                </span>
                            </div>
                            <TimeEntryDescriptionInput
                                v-else
                                class="[&_input]:!pl-0 [&_input]:text-ellipsis"
                                :model-value="timeEntry.description"
                                @changed="
                                    (description: string) => update({ description })
                                "></TimeEntryDescriptionInput>
                        </div>
                        <div role="cell">
                            <TimeEntryRowDurationInput
                                class="!mr-0 !w-full"
                                :start="timeEntry.start"
                                :end="timeEntry.end"
                                is-report
                                @changed="
                                    (start, end) => update({ start, end })
                                "></TimeEntryRowDurationInput>
                        </div>
                        <div role="cell">
                            <BillableToggleButton
                                v-if="!isBreak"
                                :model-value="timeEntry.billable"
                                size="small"
                                faded
                                @changed="
                                    (billable: boolean) => update({ billable })
                                "></BillableToggleButton>
                        </div>
                        <div
                            v-if="showMember"
                            role="cell"
                            class="truncate text-sm"
                            :title="memberName">
                            {{ memberName }}
                        </div>
                        <div role="cell" class="min-w-0">
                            <TimeTrackerProjectTaskDropdown
                                v-if="!isBreak"
                                v-bind="projectTaskDropdownProps"
                                @changed="updateProjectAndTask">
                                <template #trigger>
                                    <button :class="cellButtonClass" :title="projectTitle">
                                        <span
                                            class="mr-2 h-2.5 w-2.5 shrink-0 rounded-full"
                                            :style="{
                                                backgroundColor:
                                                    project?.color ??
                                                    'var(--theme-color-icon-default)',
                                            }"></span>
                                        <span v-if="project" class="min-w-0">
                                            <span
                                                class="block truncate font-medium text-text-primary"
                                                >{{ project.name }}</span
                                            >
                                            <span
                                                v-if="client"
                                                class="block truncate text-xs text-text-tertiary"
                                                >{{ client.name }}</span
                                            >
                                        </span>
                                        <span v-else class="truncate text-text-tertiary"
                                            >No Project</span
                                        >
                                    </button>
                                </template>
                            </TimeTrackerProjectTaskDropdown>
                        </div>
                        <div role="cell" class="min-w-0">
                            <TimeTrackerProjectTaskDropdown
                                v-if="!isBreak"
                                v-bind="projectTaskDropdownProps"
                                @changed="updateProjectAndTask">
                                <template #trigger>
                                    <button
                                        :class="cellButtonClass"
                                        :title="task?.name"
                                        :aria-label="task ? undefined : 'Select a task'">
                                        <span v-if="task" class="truncate text-text-primary">{{
                                            task.name
                                        }}</span>
                                        <span v-else class="text-text-tertiary">–</span>
                                    </button>
                                </template>
                            </TimeTrackerProjectTaskDropdown>
                        </div>
                        <div role="cell" class="min-w-0">
                            <TagDropdown
                                v-if="!isBreak"
                                :model-value="timeEntry.tags"
                                :tags="tags"
                                :show-no-tag-option="false"
                                :create-tag="createTag"
                                @update:model-value="(tags: string[]) => update({ tags })">
                                <template #trigger>
                                    <button
                                        data-testid="time_entry_tag_dropdown"
                                        :class="cellButtonClass"
                                        :title="tagNames"
                                        :aria-label="tagNames ? undefined : 'Add tags'">
                                        <span v-if="tagNames" class="truncate text-text-secondary">
                                            {{ tagNames }}
                                        </span>
                                        <span v-else class="text-text-tertiary">–</span>
                                    </button>
                                </template>
                            </TagDropdown>
                        </div>
                        <div role="cell" class="flex justify-center">
                            <TimeEntryRangeSelector
                                :start="timeEntry.start"
                                :end="timeEntry.end"
                                show-date
                                @changed="
                                    (start, end) => update({ start, end })
                                "></TimeEntryRangeSelector>
                        </div>
                        <div role="cell" class="flex items-center justify-end space-x-1">
                            <TimeTrackerStartStop
                                v-if="canRecreate"
                                :active="!!(timeEntry.start && !timeEntry.end)"
                                variant="secondary"
                                class="flex opacity-60 focus-visible:opacity-100 group-hover:opacity-100"
                                @changed="onStartStopClick"></TimeTrackerStartStop>
                            <TimeEntryMoreOptionsDropdown
                                :show-duplicate="canRecreate"
                                @edit="showEditModal = true"
                                @duplicate="duplicateTimeEntry"
                                @delete="deleteTimeEntry"></TimeEntryMoreOptionsDropdown>
                        </div>
                    </div>
                </MainContainer>
            </div>
        </ContextMenuTrigger>
        <ContextMenuContent class="min-w-[160px]">
            <ContextMenuItem v-if="canRecreate" class="space-x-3" @select="onStartStopClick()">
                <PlayIcon class="w-4 h-4 text-icon-default" />
                <span>Continue</span>
            </ContextMenuItem>
            <ContextMenuItem class="space-x-3" @select="showEditModal = true">
                <PencilIcon class="w-4 h-4 text-icon-default" />
                <span>Edit</span>
            </ContextMenuItem>
            <ContextMenuItem v-if="canRecreate" class="space-x-3" @select="duplicateTimeEntry()">
                <DocumentDuplicateIcon class="w-4 h-4 text-icon-default" />
                <span>Duplicate</span>
            </ContextMenuItem>
            <ContextMenuSeparator />
            <ContextMenuItem class="space-x-3 text-destructive" @select="deleteTimeEntry()">
                <TrashIcon class="w-4 h-4 text-icon-default" />
                <span>Delete</span>
            </ContextMenuItem>
        </ContextMenuContent>
    </ContextMenu>

    <TimeEntryEditModal
        v-if="showEditModal"
        v-model:show="showEditModal"
        :time-entry="timeEntry"
        :enable-estimated-time="enableEstimatedTime"
        :update-time-entry="handleUpdateTimeEntry"
        :delete-time-entry="handleDeleteTimeEntry"
        :create-client="createClient"
        :create-project="createProject"
        :create-tag="createTag"
        :tags="tags"
        :projects="projects"
        :tasks="tasks"
        :clients="clients"
        :currency="currency"
        :organization-billable-rate="organizationBillableRate"
        :can-create-project="canCreateProject" />
</template>
