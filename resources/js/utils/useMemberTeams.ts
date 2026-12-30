import { useQueryClient } from '@tanstack/vue-query';
import { api, type CreateMemberTeamBody, type UpdateMemberTeamBody } from '@/packages/api/src';
import { useNotificationsStore } from '@/utils/notification';
import { getCurrentOrganizationId } from '@/utils/useUser';

export function useMemberTeams() {
    const { handleApiRequestNotifications } = useNotificationsStore();
    const queryClient = useQueryClient();

    function getOrganizationId() {
        const organizationId = getCurrentOrganizationId();
        if (!organizationId) throw new Error('No organization');
        return organizationId;
    }

    // The members of a team decide which time entries a report shows
    function invalidateQueries() {
        queryClient.invalidateQueries({ queryKey: ['memberTeams'] });
        queryClient.invalidateQueries({ queryKey: ['aggregatedTimeEntries'] });
        queryClient.invalidateQueries({ queryKey: ['timeEntries', 'detailed-report'] });
    }

    async function createMemberTeam(body: CreateMemberTeamBody) {
        await handleApiRequestNotifications(
            () => api.createMemberTeam(body, { params: { organization: getOrganizationId() } }),
            'Team created successfully',
            'Failed to create team'
        );
        invalidateQueries();
    }

    async function updateMemberTeam(memberTeamId: string, body: UpdateMemberTeamBody) {
        await handleApiRequestNotifications(
            () =>
                api.updateMemberTeam(body, {
                    params: { organization: getOrganizationId(), memberTeam: memberTeamId },
                }),
            'Team updated successfully',
            'Failed to update team'
        );
        invalidateQueries();
    }

    async function deleteMemberTeam(memberTeamId: string) {
        await handleApiRequestNotifications(
            () =>
                api.deleteMemberTeam(undefined, {
                    params: { organization: getOrganizationId(), memberTeam: memberTeamId },
                }),
            'Team deleted successfully',
            'Failed to delete team'
        );
        invalidateQueries();
    }

    return { createMemberTeam, updateMemberTeam, deleteMemberTeam };
}
