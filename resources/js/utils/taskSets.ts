import type { Task, TaskSet } from '@/packages/api/src';

/** The names of the task set that the project does not have yet, done tasks count too. */
export function getMissingTaskNames(
    taskSet: Pick<TaskSet, 'tasks'>,
    tasks: Pick<Task, 'name' | 'project_id'>[],
    projectId: string
): string[] {
    const existingNames = new Set(
        tasks.filter((task) => task.project_id === projectId).map((task) => task.name)
    );
    return taskSet.tasks.map((task) => task.name).filter((name) => !existingNames.has(name));
}

/** A name for a copy that is not used yet: "Website (copy)", "Website (copy 2)", ... */
export function getCopyName(name: string, existingNames: string[]): string {
    const maxLength = 255;
    for (let number = 1; ; number++) {
        const suffix = number === 1 ? ' (copy)' : ` (copy ${number})`;
        const copyName = name.slice(0, maxLength - suffix.length) + suffix;
        if (!existingNames.includes(copyName)) return copyName;
    }
}
