import { type QueryClient, useQuery } from '@tanstack/vue-query';
import { computed } from 'vue';
import { api, type TaskSet } from '@/packages/api/src';
import { fetchAllPages } from '@/utils/fetchAllPages';
import { canCreateTasksInAllProjects } from '@/utils/permissions';
import { getCurrentOrganizationId } from '@/utils/useUser';

const STALE_TIME = 1000 * 30; // 30 seconds

async function fetchAllTaskSets(organizationId: string): Promise<{ data: TaskSet[] }> {
    const data = await fetchAllPages((page) =>
        api.getTaskSets({ params: { organization: organizationId }, queries: { page } })
    );
    return { data };
}

export function useTaskSetsQuery() {
    const query = useQuery({
        queryKey: computed(() => ['taskSets', getCurrentOrganizationId()]),
        queryFn: () => {
            const organizationId = getCurrentOrganizationId();
            if (!organizationId) throw new Error('No organization');
            return fetchAllTaskSets(organizationId);
        },
        enabled: () => !!getCurrentOrganizationId() && canCreateTasksInAllProjects(),
        staleTime: STALE_TIME,
    });

    const taskSets = computed<TaskSet[]>(() => query.data.value?.data ?? []);
    const defaultTaskSet = computed(() => taskSets.value.find((taskSet) => taskSet.is_default));

    return { ...query, taskSets, defaultTaskSet };
}

export async function fetchDefaultTaskSetId(
    queryClient: QueryClient,
    organizationId: string
): Promise<string | null> {
    if (!canCreateTasksInAllProjects()) return null;
    const { data } = await queryClient.fetchQuery({
        queryKey: ['taskSets', organizationId],
        queryFn: () => fetchAllTaskSets(organizationId),
        staleTime: STALE_TIME,
    });
    return data.find((taskSet) => taskSet.is_default)?.id ?? null;
}
