import { expect, test } from 'vitest';
import type { Member, Project } from '@/packages/api/src';
import { getProjectManagers, hasProjectManager, searchProjectManagers } from './projectManagers';

const members = [
    { id: 'zoe', name: 'Zoe', email: 'zoe@example.com', is_placeholder: false },
    { id: 'anna-old', name: 'Anna', email: 'old@example.com', is_placeholder: true },
    { id: 'anna', name: 'Anna', email: 'anna@example.com', is_placeholder: false },
] as Member[];
const project = (project_manager_id: string | null) => ({ project_manager_id }) as Project;

test('filters projects by project manager', () => {
    expect(hasProjectManager(project('zoe'), [])).toBe(true);
    expect(hasProjectManager(project('zoe'), ['anna', 'zoe'])).toBe(true);
    expect(hasProjectManager(project('zoe'), ['anna'])).toBe(false);
    expect(hasProjectManager(project(null), ['anna'])).toBe(false);
    expect(hasProjectManager(project(null), [])).toBe(true);
});

test('searches members by name and email, members without an account come last', () => {
    const ids = (term: string) => searchProjectManagers(members, term).map((member) => member.id);
    expect(ids('')).toEqual(['anna', 'zoe', 'anna-old']);
    expect(ids(' ANNA ')).toEqual(['anna', 'anna-old']);
    expect(ids('old@')).toEqual(['anna-old']);
});

test('offers members that manage a project or are selected', () => {
    const projects = [project('zoe'), project('anna'), project('zoe'), project(null)];
    const ids = (selected: string[]) =>
        getProjectManagers(projects, members, selected).map((member) => member.id);
    expect(ids([])).toEqual(['anna', 'zoe']);
    expect(ids(['anna-old'])).toHaveLength(3);
});
