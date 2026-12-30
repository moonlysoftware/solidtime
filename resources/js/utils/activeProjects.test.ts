import { expect, test } from 'vitest';
import type { Project } from '@/packages/api/src';
import { splitArchivedProjects } from './activeProjects';

const projects = [
    { id: 'active', is_archived: false },
    { id: 'archived', is_archived: true },
    { id: 'archived-selected', is_archived: true },
] as Project[];

test('hides archived projects, unless they are selected', () => {
    const { visible, hidden } = splitArchivedProjects(projects, ['archived-selected']);
    expect(visible.map((project) => project.id)).toEqual(['active', 'archived-selected']);
    expect(hidden.map((project) => project.id)).toEqual(['archived']);
});
