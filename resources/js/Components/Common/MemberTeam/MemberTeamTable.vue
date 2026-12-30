<script setup lang="ts">
import { computed } from 'vue';
import { UserGroupIcon } from '@heroicons/vue/24/solid';
import TableHeading from '@/Components/Common/TableHeading.vue';
import MemberTeamTableRow from '@/Components/Common/MemberTeam/MemberTeamTableRow.vue';
import { indexBy } from '@/utils/indexBy';
import { useMembersQuery } from '@/utils/useMembersQuery';
import { useMemberTeamsQuery } from '@/utils/useMemberTeamsQuery';

const { memberTeams, isPending } = useMemberTeamsQuery();
const { members } = useMembersQuery();

const membersById = computed(() => indexBy(members.value, 'id'));
</script>

<template>
    <div
        data-testid="member_team_table"
        class="grid min-w-full"
        style="grid-template-columns: minmax(120px, 1fr) minmax(0, 3fr) 130px">
        <TableHeading>
            <div class="py-1.5 pr-3 pl-4 sm:pl-6 lg:pl-8 3xl:pl-12 text-text-tertiary">Name</div>
            <div class="px-3 py-1.5 text-text-tertiary">Members</div>
            <div class="py-1.5"><span class="sr-only">Actions</span></div>
        </TableHeading>
        <div v-if="!isPending && memberTeams.length === 0" class="col-span-3 py-24 text-center">
            <UserGroupIcon class="w-8 text-icon-default inline pb-2" />
            <h3 class="text-text-primary font-semibold">No teams found</h3>
            <p class="text-text-secondary">Put members in a team to filter reports by that team.</p>
        </div>
        <MemberTeamTableRow
            v-for="memberTeam in memberTeams"
            :key="memberTeam.id"
            :member-team="memberTeam"
            :members-by-id="membersById" />
    </div>
</template>
