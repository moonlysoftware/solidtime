<script setup lang="ts">
import { ref } from 'vue';
import type { MemberTeam } from '@/packages/api/src';
import DangerButton from '@/packages/ui/src/Buttons/DangerButton.vue';
import SecondaryButton from '@/packages/ui/src/Buttons/SecondaryButton.vue';
import DialogModal from '@/packages/ui/src/DialogModal.vue';
import { useMemberTeams } from '@/utils/useMemberTeams';

const show = defineModel<boolean>('show', { default: false });

const props = defineProps<{
    memberTeam: MemberTeam;
}>();

const { deleteMemberTeam } = useMemberTeams();
const deleting = ref(false);

async function submit() {
    if (deleting.value) return;
    deleting.value = true;
    try {
        await deleteMemberTeam(props.memberTeam.id);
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
        <template #title>Delete Team</template>
        <template #content>
            <p>
                Are you sure you want to delete {{ memberTeam.name }}? The members and their time
                entries stay. Saved reports that filter by only this team will be empty.
            </p>
        </template>
        <template #footer>
            <SecondaryButton @click="show = false">Cancel</SecondaryButton>
            <DangerButton class="ms-3" :disabled="deleting" @click="submit">
                Delete Team
            </DangerButton>
        </template>
    </DialogModal>
</template>
