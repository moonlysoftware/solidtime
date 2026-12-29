import type { Project, Task } from '@/packages/api/src';

export type TaskReportLink =
    { taskId: string } | { taskName: string; unavailableReason: string } | null;

/**
 * Finds the task to filter the detailed report by. The API only returns tasks and projects that
 * the user can access, but a report can still contain time entries of the others. Those can not be
 * chosen in the filter, and get a reason instead. Returns null without a task, or while loading.
 */
export function getTaskReportLink(
    taskId: string | null,
    tasksById: Map<string, Task> | undefined,
    projectsById: Map<string, Project> | undefined
): TaskReportLink {
    if (taskId === null || !tasksById || !projectsById) return null;

    const task = tasksById.get(taskId);
    if (task && projectsById.has(task.project_id)) {
        return { taskId };
    }
    return {
        taskName: task?.name ?? 'Unknown Task',
        unavailableReason: 'You do not have access to this project',
    };
}
