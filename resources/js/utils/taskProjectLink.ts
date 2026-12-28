import type { Project, Task } from '@/packages/api/src';

export type TaskProjectLink =
    { projectId: string } | { taskName: string; unavailableReason: string } | null;

/**
 * Finds the project to open for a task in a report. The API only returns tasks and projects that
 * the user can access, but a report can still contain time entries of the others. Those get a
 * reason why the project can not be opened. Returns null when there is no task, or while loading.
 */
export function getTaskProjectLink(
    taskId: string | null,
    tasks: Task[] | undefined,
    projects: Project[] | undefined
): TaskProjectLink {
    if (taskId === null || !tasks || !projects) return null;

    const task = tasks.find((task) => task.id === taskId);
    if (task && projects.some((project) => project.id === task.project_id)) {
        return { projectId: task.project_id };
    }
    return {
        taskName: task?.name ?? 'Unknown Task',
        unavailableReason: 'You do not have access to this project',
    };
}
