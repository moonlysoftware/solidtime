<script setup lang="ts">
import { computed } from 'vue';
import { UsersIcon } from '@heroicons/vue/20/solid';
import MemberTeamMultiselectDropdown from '@/Components/Common/MemberTeam/MemberTeamMultiselectDropdown.vue';
import ReportingFilterBadge from '@/Components/Common/Reporting/ReportingFilterBadge.vue';
import { getMemberTeamFilterTitle } from '@/utils/memberTeamFilterTitle';
import { canViewMemberTeams } from '@/utils/permissions';
import { useMemberTeamsQuery } from '@/utils/useMemberTeamsQuery';

const model = defineModel<string[]>({ required: true });

const emit = defineEmits<{
    submit: [];
}>();

const { memberTeams } = useMemberTeamsQuery();

const title = computed(() =>
    getMemberTeamFilterTitle(
        memberTeams.value
            .filter((memberTeam) => model.value.includes(memberTeam.id))
            .map((memberTeam) => memberTeam.name)
    )
);
</script>

<template>
    <MemberTeamMultiselectDropdown
        v-if="canViewMemberTeams()"
        v-model="model"
        @submit="emit('submit')">
        <template #trigger>
            <ReportingFilterBadge
                class="max-w-72 [&>span]:truncate"
                data-testid="member_team_filter"
                :active="model.length > 0"
                :title="title"
                :icon="UsersIcon" />
        </template>
    </MemberTeamMultiselectDropdown>
</template>
