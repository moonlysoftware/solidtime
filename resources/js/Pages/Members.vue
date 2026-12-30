<script setup lang="ts">
import MainContainer from '@/packages/ui/src/MainContainer.vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import { PlusIcon } from '@heroicons/vue/16/solid';
import { UserGroupIcon } from '@heroicons/vue/20/solid';
import SecondaryButton from '@/packages/ui/src/Buttons/SecondaryButton.vue';
import { TabBar, TabBarItem } from '@/packages/ui/src';
import { ref } from 'vue';
import MemberTable from '@/Components/Common/Member/MemberTable.vue';
import MemberInviteModal from '@/Components/Common/Member/MemberInviteModal.vue';
import type { Role } from '@/types/jetstream';
import PageTitle from '@/Components/Common/PageTitle.vue';
import InvitationTable from '@/Components/Common/Invitation/InvitationTable.vue';
import MemberTeamTable from '@/Components/Common/MemberTeam/MemberTeamTable.vue';
import MemberTeamEditModal from '@/Components/Common/MemberTeam/MemberTeamEditModal.vue';
import {
    canCreateInvitations,
    canCreateMemberTeams,
    canViewMemberTeams,
} from '@/utils/permissions';
import { useTableSortState } from '@/utils/useTableSortState';
import type { SortColumn } from '@/Components/Common/Member/MemberTable.vue';

const inviteMember = ref(false);
const createMemberTeam = ref(false);

defineProps<{
    availableRoles: Role[];
}>();

const activeTab = ref<'active' | 'archived' | 'teams' | 'invitations'>('active');

const { tableState, handleSort } = useTableSortState<SortColumn>('member-table-state', {
    sortColumn: 'name',
    sortDirection: 'asc',
});
</script>

<template>
    <AppLayout title="Members" data-testid="members_view">
        <MainContainer
            class="py-5 border-b border-default-background-separator flex justify-between items-center">
            <div class="flex items-center space-x-4 sm:space-x-6">
                <PageTitle :icon="UserGroupIcon" title="Members"> </PageTitle>
                <TabBar v-model="activeTab">
                    <TabBarItem value="active">Active</TabBarItem>
                    <TabBarItem value="archived">Archived</TabBarItem>
                    <TabBarItem v-if="canViewMemberTeams()" value="teams">Teams</TabBarItem>
                    <TabBarItem value="invitations">Invitations</TabBarItem>
                </TabBar>
            </div>
            <SecondaryButton
                v-if="activeTab === 'teams' && canCreateMemberTeams()"
                :icon="PlusIcon"
                @click="createMemberTeam = true"
                >Create team</SecondaryButton
            >
            <SecondaryButton
                v-else-if="canCreateInvitations()"
                :icon="PlusIcon"
                @click="inviteMember = true"
                >Invite member</SecondaryButton
            >
            <MemberTeamEditModal v-model:show="createMemberTeam" />
            <MemberInviteModal
                v-model:show="inviteMember"
                :available-roles="availableRoles"
                @close="activeTab = 'invitations'"></MemberInviteModal>
        </MainContainer>
        <MemberTable
            v-if="activeTab === 'active' || activeTab === 'archived'"
            :archived="activeTab === 'archived'"
            :sort-column="tableState.sortColumn"
            :sort-direction="tableState.sortDirection"
            @sort="handleSort"></MemberTable>
        <MemberTeamTable v-if="activeTab === 'teams'" />
        <InvitationTable v-if="activeTab === 'invitations'"></InvitationTable>
    </AppLayout>
</template>
