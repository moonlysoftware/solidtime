<script setup lang="ts">
import { computed, nextTick, ref, watch } from 'vue';
import { PlusIcon, TrashIcon } from '@heroicons/vue/20/solid';
import type { TaskSet } from '@/packages/api/src';
import { Button, Checkbox } from '@/packages/ui/src';
import PrimaryButton from '@/packages/ui/src/Buttons/PrimaryButton.vue';
import SecondaryButton from '@/packages/ui/src/Buttons/SecondaryButton.vue';
import DialogModal from '@/packages/ui/src/DialogModal.vue';
import EstimatedTimeInput from '@/packages/ui/src/Input/EstimatedTimeInput.vue';
import TextInput from '@/packages/ui/src/Input/TextInput.vue';
import { Field, FieldLabel } from '@/packages/ui/src/field';
import { isAllowedToPerformPremiumAction } from '@/utils/billing';
import { getCopyName } from '@/utils/taskSets';
import { useTaskSets } from '@/utils/useTaskSets';
import { useTaskSetsQuery } from '@/utils/useTaskSetsQuery';

const show = defineModel<boolean>('show', { default: false });

// Without a task set, the modal creates a new one. With "duplicate" it starts as a copy of the task set.
const props = defineProps<{
    taskSet?: TaskSet;
    duplicate?: boolean;
}>();

const { createTaskSet, updateTaskSet } = useTaskSets();
const { taskSets } = useTaskSetsQuery();

interface TaskRow {
    key: number;
    name: string;
    estimated_time: number | null;
}

let nextKey = 0;
const name = ref('');
const isDefault = ref(false);
const rows = ref<TaskRow[]>([]);
const taskNameInputs = ref<InstanceType<typeof TextInput>[]>([]);
const saving = ref(false);

const isUpdate = computed(() => props.taskSet !== undefined && !props.duplicate);

function createRow(taskName = '', estimatedTime: number | null = null): TaskRow {
    return { key: nextKey++, name: taskName, estimated_time: estimatedTime };
}

watch(
    show,
    (isShown) => {
        if (!isShown) return;
        if (props.taskSet === undefined) {
            name.value = '';
            // The first task set is most likely the one that every project needs
            isDefault.value = taskSets.value.length === 0;
            rows.value = [createRow()];
            return;
        }
        name.value = props.duplicate
            ? getCopyName(
                  props.taskSet.name,
                  taskSets.value.map((taskSet) => taskSet.name)
              )
            : props.taskSet.name;
        isDefault.value = props.taskSet.is_default && !props.duplicate;
        rows.value = props.taskSet.tasks.map((task) => createRow(task.name, task.estimated_time));
    },
    { immediate: true }
);

// Rows without a name are ignored
const tasks = computed(() =>
    rows.value
        .map((row) => ({ name: row.name.trim(), estimated_time: row.estimated_time }))
        .filter((task) => task.name !== '')
);
const canSave = computed(() => !saving.value && name.value.trim() !== '' && tasks.value.length > 0);
const submitLabel = computed(() => (isUpdate.value ? 'Update Task Set' : 'Create Task Set'));

async function addRow() {
    rows.value.push(createRow());
    await nextTick();
    taskNameInputs.value.at(-1)?.focus();
}

function removeRow(key: number) {
    rows.value = rows.value.filter((row) => row.key !== key);
}

async function submit() {
    if (!canSave.value) return;
    saving.value = true;
    const body = { name: name.value.trim(), is_default: isDefault.value, tasks: tasks.value };
    try {
        if (props.taskSet && isUpdate.value) {
            await updateTaskSet(props.taskSet.id, body);
        } else {
            await createTaskSet(body);
        }
        show.value = false;
    } catch {
        // The notification tells what went wrong, the modal stays open to correct it
    } finally {
        saving.value = false;
    }
}
</script>

<template>
    <DialogModal closeable :show="show" @close="show = false" @submit="submit">
        <template #title>{{ submitLabel }}</template>
        <template #content>
            <div class="space-y-5 pb-3 pt-2">
                <Field>
                    <FieldLabel for="taskSetName">Task set name</FieldLabel>
                    <TextInput
                        id="taskSetName"
                        v-model="name"
                        type="text"
                        placeholder="Website"
                        class="block w-full"
                        maxlength="255"
                        autofocus
                        autocomplete="off" />
                </Field>
                <Field orientation="horizontal">
                    <Checkbox id="taskSetIsDefault" v-model:checked="isDefault" />
                    <FieldLabel for="taskSetIsDefault">Use for new projects by default</FieldLabel>
                </Field>
                <Field>
                    <FieldLabel>Tasks</FieldLabel>
                    <div class="space-y-2">
                        <div v-for="row in rows" :key="row.key" class="flex items-center space-x-2">
                            <TextInput
                                ref="taskNameInputs"
                                v-model="row.name"
                                aria-label="Task name"
                                placeholder="Task name"
                                class="flex-1 min-w-0"
                                maxlength="255"
                                autocomplete="off"
                                @keydown.enter.prevent.stop="addRow" />
                            <EstimatedTimeInput
                                v-if="isAllowedToPerformPremiumAction()"
                                v-model="row.estimated_time"
                                aria-label="Estimated time"
                                class="w-44" />
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon"
                                :aria-label="'Remove task ' + row.name"
                                @click="removeRow(row.key)">
                                <TrashIcon class="w-4 h-4 text-icon-default" />
                            </Button>
                        </div>
                        <SecondaryButton :icon="PlusIcon" @click="addRow">Add task</SecondaryButton>
                    </div>
                </Field>
            </div>
        </template>
        <template #footer>
            <SecondaryButton @click="show = false">Cancel</SecondaryButton>
            <PrimaryButton
                class="ms-3"
                :class="{ 'opacity-25': !canSave }"
                :disabled="!canSave"
                @click="submit">
                {{ submitLabel }}
            </PrimaryButton>
        </template>
    </DialogModal>
</template>
