import type { Project } from '@/packages/api/src';

/**
 * Splits the projects into those to choose from and the archived ones that are hidden. Selected
 * projects are never hidden, so that they can always be deselected.
 */
export function splitArchivedProjects(projects: Project[], selectedIds: string[]) {
    const isHidden = (project: Project) => project.is_archived && !selectedIds.includes(project.id);
    return {
        visible: projects.filter((project) => !isHidden(project)),
        hidden: projects.filter(isHidden),
    };
}
