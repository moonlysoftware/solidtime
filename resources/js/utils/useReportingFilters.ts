import type { Ref } from 'vue';
import { toRefs, until, useSessionStorage } from '@vueuse/core';
import type { TagMatchType } from '@/types/reporting';
import { useClientsQuery } from '@/utils/useClientsQuery';
import { useMembersQuery } from '@/utils/useMembersQuery';
import { useMemberTeamsQuery } from '@/utils/useMemberTeamsQuery';
import { useProjectsQuery } from '@/utils/useProjectsQuery';
import { useTagsQuery } from '@/utils/useTagsQuery';
import { useTasksQuery } from '@/utils/useTasksQuery';
import { getCurrentMembershipId } from '@/utils/useUser';

// Filter value for time entries without a project, task, client or tag
const NONE_ID = 'none';

interface ReportingFilters {
    selectedMembers: string[];
    selectedMemberTeams: string[];
    selectedProjectManagers: string[];
    descriptionContains: string;
    selectedProjects: string[];
    selectedTasks: string[];
    selectedClients: string[];
    selectedTags: string[];
    tagMatchType: TagMatchType;
    billable: 'true' | 'false' | null;
    entryType: 'work' | 'break' | null;
    roundingEnabled: boolean;
    roundingType: 'up' | 'down' | 'nearest';
    roundingMinutes: number;
}

/**
 * The filters that the reporting overview and the detailed report share. They are kept for the
 * browser session, like the period. A membership is one user in one organization, so nobody gets
 * the filters of another organization or of the user that was logged in before.
 */
export function useReportingFilters() {
    const filters = useSessionStorage<ReportingFilters>(
        `reporting-filters-${getCurrentMembershipId()}`,
        () => ({
            selectedMembers: [],
            selectedMemberTeams: [],
            selectedProjectManagers: [],
            descriptionContains: '',
            selectedProjects: [],
            selectedTasks: [],
            selectedClients: [],
            selectedTags: [],
            tagMatchType: 'contains',
            billable: null,
            entryType: 'work',
            roundingEnabled: false,
            roundingType: 'nearest',
            roundingMinutes: 15,
        }),
        { mergeDefaults: true }
    );
    const refs = toRefs<ReportingFilters>(filters);

    const membersQuery = useMembersQuery();
    removeDeletedItems(refs.selectedMembers, membersQuery);
    removeDeletedItems(refs.selectedProjectManagers, membersQuery);
    removeDeletedItems(refs.selectedMemberTeams, useMemberTeamsQuery());
    removeDeletedItems(refs.selectedProjects, useProjectsQuery());
    removeDeletedItems(refs.selectedTasks, useTasksQuery());
    removeDeletedItems(refs.selectedClients, useClientsQuery());
    removeDeletedItems(refs.selectedTags, useTagsQuery());

    return refs;
}

/**
 * The API rejects the id of a deleted item, and the dropdowns do not list it, so the user could not
 * remove it. Only runs once, when the page opens: a tag that is created in the filter is selected
 * before the list contains it.
 */
async function removeDeletedItems(
    selectedIds: Ref<string[]>,
    query: {
        data: Ref<{ data: { id: string }[] } | undefined>;
        isSuccess: Ref<boolean>;
        isFetching: Ref<boolean>;
    }
) {
    if (selectedIds.value.length === 0) return;
    await until(() => query.isSuccess.value && !query.isFetching.value).toBe(true);

    const existingIds = new Set(query.data.value?.data.map((item) => item.id));
    const remainingIds = selectedIds.value.filter((id) => id === NONE_ID || existingIds.has(id));
    if (remainingIds.length !== selectedIds.value.length) {
        selectedIds.value = remainingIds;
    }
}
