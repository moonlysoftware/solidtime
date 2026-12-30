import { useQuery } from '@tanstack/vue-query';
import { computed } from 'vue';
import { api, type MemberTeam } from '@/packages/api/src';
import { fetchAllPages } from '@/utils/fetchAllPages';
import { canViewMemberTeams } from '@/utils/permissions';
import { getCurrentOrganizationId } from '@/utils/useUser';

async function fetchAllMemberTeams(organizationId: string): Promise<MemberTeam[]> {
    return fetchAllPages((page) =>
        api.getMemberTeams({
            params: { organization: organizationId },
            queries: { page },
        })
    );
}

// Without a stale time: teams also change when members are deleted or merged
export function useMemberTeamsQuery() {
    const query = useQuery({
        queryKey: computed(() => ['memberTeams', getCurrentOrganizationId()]),
        queryFn: async () => {
            const organizationId = getCurrentOrganizationId();
            if (!organizationId) throw new Error('No organization');
            return { data: await fetchAllMemberTeams(organizationId) };
        },
        enabled: () => !!getCurrentOrganizationId() && canViewMemberTeams(),
    });

    const memberTeams = computed<MemberTeam[]>(() => query.data.value?.data ?? []);

    return { ...query, memberTeams };
}
