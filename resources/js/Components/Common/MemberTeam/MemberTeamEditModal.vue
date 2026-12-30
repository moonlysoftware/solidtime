<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { UserGroupIcon } from '@heroicons/vue/20/solid';
import type { MemberTeam } from '@/packages/api/src';
import { Button } from '@/packages/ui/src';
import PrimaryButton from '@/packages/ui/src/Buttons/PrimaryButton.vue';
import SecondaryButton from '@/packages/ui/src/Buttons/SecondaryButton.vue';
import DialogModal from '@/packages/ui/src/DialogModal.vue';
import TextInput from '@/packages/ui/src/Input/TextInput.vue';
import { Field, FieldLabel } from '@/packages/ui/src/field';
import MemberMultiselectDropdown from '@/Components/Common/Member/MemberMultiselectDropdown.vue';
import { useMembersQuery } from '@/utils/useMembersQuery';
import { useMemberTeams } from '@/utils/useMemberTeams';

const show = defineModel<boolean>('show', { default: false });

// Without a team, the modal creates a new one
const props = defineProps<{
    memberTeam?: MemberTeam;
}>();

const { createMemberTeam, updateMemberTeam } = useMemberTeams();
const { members } = useMembersQuery();

const name = ref('');
const memberIds = ref<string[]>([]);
const saving = ref(false);

watch(
    show,
    (isShown) => {
        if (!isShown) return;
        name.value = props.memberTeam?.name ?? '';
        memberIds.value = [...(props.memberTeam?.member_ids ?? [])];
    },
    { immediate: true }
);

const selectedMemberNames = computed(() =>
    members.value
        .filter((member) => memberIds.value.includes(member.id))
        .map((member) => member.name)
        .sort((a, b) => a.localeCompare(b))
        .join(', ')
);
const canSave = computed(
    () => !saving.value && name.value.trim() !== '' && memberIds.value.length > 0
);
const submitLabel = computed(() => (props.memberTeam ? 'Update Team' : 'Create Team'));

async function submit() {
    if (!canSave.value) return;
    saving.value = true;
    const body = { name: name.value.trim(), member_ids: memberIds.value };
    try {
        if (props.memberTeam) {
            await updateMemberTeam(props.memberTeam.id, body);
        } else {
            await createMemberTeam(body);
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
                    <FieldLabel for="memberTeamName">Team name</FieldLabel>
                    <TextInput
                        id="memberTeamName"
                        v-model="name"
                        type="text"
                        placeholder="Team Name"
                        class="block w-full"
                        maxlength="255"
                        autofocus
                        autocomplete="off"
                        @keydown.enter="submit" />
                </Field>
                <Field>
                    <FieldLabel>Members</FieldLabel>
                    <div>
                        <MemberMultiselectDropdown v-model="memberIds">
                            <template #trigger>
                                <Button variant="outline" size="sm" type="button">
                                    <UserGroupIcon class="-ml-0.5 h-4 w-4 text-text-quaternary" />
                                    {{
                                        memberIds.length === 0
                                            ? 'Select members'
                                            : `${memberIds.length} selected`
                                    }}
                                </Button>
                            </template>
                        </MemberMultiselectDropdown>
                    </div>
                    <p
                        v-if="selectedMemberNames"
                        class="text-sm text-text-secondary"
                        data-testid="member_team_selected_members">
                        {{ selectedMemberNames }}
                    </p>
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
