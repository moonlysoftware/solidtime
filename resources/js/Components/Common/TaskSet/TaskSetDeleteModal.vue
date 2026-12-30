<script setup lang="ts">
import { ref } from 'vue';
import type { TaskSet } from '@/packages/api/src';
import DangerButton from '@/packages/ui/src/Buttons/DangerButton.vue';
import SecondaryButton from '@/packages/ui/src/Buttons/SecondaryButton.vue';
import DialogModal from '@/packages/ui/src/DialogModal.vue';
import { useTaskSets } from '@/utils/useTaskSets';

const show = defineModel<boolean>('show', { default: false });

const props = defineProps<{
    taskSet: TaskSet;
}>();

const { deleteTaskSet } = useTaskSets();
const deleting = ref(false);

async function submit() {
    if (deleting.value) return;
    deleting.value = true;
    try {
        await deleteTaskSet(props.taskSet.id);
        show.value = false;
    } catch {
        // The notification tells what went wrong
    } finally {
        deleting.value = false;
    }
}
</script>

<template>
    <DialogModal closeable max-width="md" :show="show" @close="show = false" @submit="submit">
        <template #title>Delete Task Set</template>
        <template #content>
            <p>
                Are you sure you want to delete {{ taskSet.name }}? Tasks that were already added to
                projects stay.
            </p>
        </template>
        <template #footer>
            <SecondaryButton @click="show = false">Cancel</SecondaryButton>
            <DangerButton class="ms-3" :disabled="deleting" @click="submit">
                Delete Task Set
            </DangerButton>
        </template>
    </DialogModal>
</template>
