<script setup lang="ts">
import { computed, ref } from 'vue';
import { PencilSquareIcon, TrashIcon } from '@heroicons/vue/20/solid';
import type { Member, MemberTeam } from '@/packages/api/src';
import { Button } from '@/packages/ui/src';
import TableRow from '@/Components/TableRow.vue';
import MemberTeamDeleteModal from '@/Components/Common/MemberTeam/MemberTeamDeleteModal.vue';
import MemberTeamEditModal from '@/Components/Common/MemberTeam/MemberTeamEditModal.vue';
import { canDeleteMemberTeams, canUpdateMemberTeams } from '@/utils/permissions';

const props = defineProps<{
    memberTeam: MemberTeam;
    membersById: Map<string, Member>;
}>();

const showEditModal = ref(false);
const showDeleteModal = ref(false);

const memberNames = computed(() =>
    props.memberTeam.member_ids
        .map((memberId) => props.membersById.get(memberId)?.name)
        .filter((name) => name !== undefined)
        .sort((a, b) => a.localeCompare(b))
        .join(', ')
);
</script>

<template>
    <TableRow>
        <div
            class="py-4 pr-3 text-sm font-medium text-text-primary pl-4 sm:pl-6 lg:pl-8 3xl:pl-12 min-w-0 break-words">
            {{ memberTeam.name }}
        </div>
        <div class="px-3 py-4 text-sm text-text-primary min-w-0">
            <span class="font-medium">{{ memberTeam.member_ids.length }}</span>
            <span class="pl-3 text-text-secondary">{{ memberNames }}</span>
        </div>
        <div
            class="flex items-center justify-end space-x-1 pl-3 pr-4 sm:pr-6 lg:pr-8 3xl:pr-12 text-text-secondary">
            <Button
                v-if="canUpdateMemberTeams()"
                variant="ghost"
                size="icon"
                :aria-label="'Edit Team ' + memberTeam.name"
                @click="showEditModal = true">
                <PencilSquareIcon class="w-5" />
            </Button>
            <Button
                v-if="canDeleteMemberTeams()"
                variant="ghost"
                size="icon"
                :aria-label="'Delete Team ' + memberTeam.name"
                @click="showDeleteModal = true">
                <TrashIcon class="w-5" />
            </Button>
        </div>
        <MemberTeamEditModal v-model:show="showEditModal" :member-team="memberTeam" />
        <MemberTeamDeleteModal v-model:show="showDeleteModal" :member-team="memberTeam" />
    </TableRow>
</template>
