import type { Member, Project } from '@/packages/api/src';

/**
 * No selected managers is no filter
 */
export function hasProjectManager(project: Project, projectManagerIds: string[]) {
    if (projectManagerIds.length === 0) return true;
    return (
        project.project_manager_id !== null &&
        projectManagerIds.includes(project.project_manager_id)
    );
}

/**
 * Members that can be chosen as project manager. Members without an account (for example after
 * an import) can be chosen too, but come last.
 */
export function searchProjectManagers(members: Member[], searchTerm: string) {
    const term = searchTerm.toLowerCase().trim();
    return members
        .filter((member) => `${member.name} ${member.email}`.toLowerCase().includes(term))
        .sort(
            (a, b) =>
                Number(a.is_placeholder) - Number(b.is_placeholder) || a.name.localeCompare(b.name)
        );
}

/**
 * Members to choose from in a filter: everybody who manages a project. Selected members stay in
 * the list, so that they can always be deselected.
 */
export function getProjectManagers(projects: Project[], members: Member[], selectedIds: string[]) {
    const managerIds = new Set([
        ...projects.map((project) => project.project_manager_id),
        ...selectedIds,
    ]);
    return members
        .filter((member) => managerIds.has(member.id))
        .sort((a, b) => a.name.localeCompare(b.name));
}
