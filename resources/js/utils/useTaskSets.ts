import { useQueryClient } from '@tanstack/vue-query';
import { api, type CreateTaskSetBody, type UpdateTaskSetBody } from '@/packages/api/src';
import { useNotificationsStore } from '@/utils/notification';
import { getCurrentOrganizationId } from '@/utils/useUser';

export function useTaskSets() {
    const { handleApiRequestNotifications } = useNotificationsStore();
    const queryClient = useQueryClient();

    function getOrganizationId() {
        const organizationId = getCurrentOrganizationId();
        if (!organizationId) throw new Error('No organization');
        return organizationId;
    }

    async function createTaskSet(body: CreateTaskSetBody) {
        await handleApiRequestNotifications(
            () => api.createTaskSet(body, { params: { organization: getOrganizationId() } }),
            'Task set created successfully',
            'Failed to create task set'
        );
        queryClient.invalidateQueries({ queryKey: ['taskSets'] });
    }

    async function updateTaskSet(taskSetId: string, body: UpdateTaskSetBody) {
        await handleApiRequestNotifications(
            () =>
                api.updateTaskSet(body, {
                    params: { organization: getOrganizationId(), taskSet: taskSetId },
                }),
            'Task set updated successfully',
            'Failed to update task set'
        );
        queryClient.invalidateQueries({ queryKey: ['taskSets'] });
    }

    async function deleteTaskSet(taskSetId: string) {
        await handleApiRequestNotifications(
            () =>
                api.deleteTaskSet(undefined, {
                    params: { organization: getOrganizationId(), taskSet: taskSetId },
                }),
            'Task set deleted successfully',
            'Failed to delete task set'
        );
        queryClient.invalidateQueries({ queryKey: ['taskSets'] });
    }

    async function addTaskSetToProject(taskSetId: string, projectId: string) {
        await handleApiRequestNotifications(
            () =>
                api.addTaskSetToProject(undefined, {
                    params: {
                        organization: getOrganizationId(),
                        project: projectId,
                        taskSet: taskSetId,
                    },
                }),
            'Tasks added successfully',
            'Failed to add tasks'
        );
        await queryClient.invalidateQueries({ queryKey: ['tasks'] });
    }

    return { createTaskSet, updateTaskSet, deleteTaskSet, addTaskSetToProject };
}
