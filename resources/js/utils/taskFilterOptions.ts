import type { Project, Task } from '@/packages/api/src';

/**
 * Splits the tasks of the task filter into those to choose from and those that are hidden. With
 * projects selected, only the tasks of those projects can give results, so the others are left out.
 * Done tasks and tasks of archived projects are hidden. Selected tasks are always visible, so that
 * they can be deselected.
 */
export function splitFilterTasks(
    tasks: Task[],
    projectsById: Map<string, Project>,
    selectedProjectIds: string[],
    selectedTaskIds: string[]
) {
    const isSelected = (task: Task) => selectedTaskIds.includes(task.id);
    const isHidden = (task: Task) =>
        !isSelected(task) && (task.is_done || !!projectsById.get(task.project_id)?.is_archived);

    const available = tasks.filter(
        (task) =>
            selectedProjectIds.length === 0 ||
            selectedProjectIds.includes(task.project_id) ||
            isSelected(task)
    );
    return {
        available,
        visible: available.filter((task) => !isHidden(task)),
        hidden: available.filter(isHidden),
    };
}
