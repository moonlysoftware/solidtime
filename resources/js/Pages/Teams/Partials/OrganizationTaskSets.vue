<script setup lang="ts">
import { ref } from 'vue';
import {
    DocumentDuplicateIcon,
    PencilSquareIcon,
    PlusIcon,
    TrashIcon,
} from '@heroicons/vue/20/solid';
import type { TaskSet } from '@/packages/api/src';
import FormSection from '@/Components/FormSection.vue';
import TaskSetDeleteModal from '@/Components/Common/TaskSet/TaskSetDeleteModal.vue';
import TaskSetEditModal from '@/Components/Common/TaskSet/TaskSetEditModal.vue';
import { Badge, Button } from '@/packages/ui/src';
import SecondaryButton from '@/packages/ui/src/Buttons/SecondaryButton.vue';
import { useTaskSetsQuery } from '@/utils/useTaskSetsQuery';

const { taskSets, isSuccess } = useTaskSetsQuery();

const showEditModal = ref(false);
const showDeleteModal = ref(false);
const selectedTaskSet = ref<TaskSet>();
const duplicate = ref(false);

function openEditModal(taskSet?: TaskSet, asCopy = false) {
    selectedTaskSet.value = taskSet;
    duplicate.value = asCopy;
    showEditModal.value = true;
}

function openDeleteModal(taskSet: TaskSet) {
    selectedTaskSet.value = taskSet;
    showDeleteModal.value = true;
}
</script>

<template>
    <div data-testid="task_sets">
        <FormSection>
            <template #title>Task Sets</template>
            <template #description>
                Lists of tasks that can be added to a project. The default task set is preselected
                for new projects. Changes do not affect tasks that were already added to projects.
            </template>

            <template #form>
                <div class="col-span-6 space-y-4">
                    <p
                        v-if="isSuccess && taskSets.length === 0"
                        class="text-sm text-text-secondary">
                        No task sets yet.
                    </p>
                    <ul
                        v-if="taskSets.length > 0"
                        class="divide-y divide-card-background-separator">
                        <li
                            v-for="taskSet in taskSets"
                            :key="taskSet.id"
                            class="flex items-center justify-between space-x-4 py-3 first:pt-0">
                            <div class="min-w-0">
                                <div class="flex items-center space-x-2">
                                    <span
                                        class="text-sm font-medium text-text-primary break-words min-w-0"
                                        >{{ taskSet.name }}</span
                                    >
                                    <Badge v-if="taskSet.is_default">Default</Badge>
                                </div>
                                <p class="text-sm text-text-secondary line-clamp-2">
                                    {{ taskSet.tasks.map((task) => task.name).join(', ') }}
                                </p>
                            </div>
                            <div class="flex items-center space-x-1 text-text-secondary">
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="icon"
                                    title="Edit"
                                    :aria-label="'Edit Task Set ' + taskSet.name"
                                    @click="openEditModal(taskSet)">
                                    <PencilSquareIcon class="w-5" />
                                </Button>
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="icon"
                                    title="Duplicate"
                                    :aria-label="'Duplicate Task Set ' + taskSet.name"
                                    @click="openEditModal(taskSet, true)">
                                    <DocumentDuplicateIcon class="w-5" />
                                </Button>
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="icon"
                                    title="Delete"
                                    :aria-label="'Delete Task Set ' + taskSet.name"
                                    @click="openDeleteModal(taskSet)">
                                    <TrashIcon class="w-5" />
                                </Button>
                            </div>
                        </li>
                    </ul>
                    <SecondaryButton
                        :icon="PlusIcon"
                        :disabled="!isSuccess"
                        @click="openEditModal()"
                        >Create Task Set</SecondaryButton
                    >
                </div>
            </template>
        </FormSection>
        <TaskSetEditModal
            v-model:show="showEditModal"
            :task-set="selectedTaskSet"
            :duplicate="duplicate" />
        <TaskSetDeleteModal
            v-if="selectedTaskSet"
            v-model:show="showDeleteModal"
            :task-set="selectedTaskSet" />
    </div>
</template>
