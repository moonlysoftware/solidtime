import { describe, expect, it } from 'vitest';
import type { Project, Task } from '@/packages/api/src';
import { splitFilterTasks } from './taskFilterOptions';

const task = (id: string, projectId: string, isDone = false) =>
    ({ id, name: 'Design', project_id: projectId, is_done: isDone }) as Task;
const project = (id: string, isArchived = false) =>
    [id, { id, name: id, is_archived: isArchived } as Project] as const;

const projects = new Map([project('website'), project('webshop'), project('old', true)]);
const tasks = [
    task('website-design', 'website'),
    task('website-done', 'website', true),
    task('webshop-design', 'webshop'),
    task('old-design', 'old'),
];

function split(selectedProjectIds: string[], selectedTaskIds: string[]) {
    const { visible, hidden } = splitFilterTasks(
        tasks,
        projects,
        selectedProjectIds,
        selectedTaskIds
    );
    return { visible: visible.map(({ id }) => id), hidden: hidden.map(({ id }) => id) };
}

describe('splitFilterTasks', () => {
    it('hides done tasks and tasks of archived projects', () => {
        expect(split([], [])).toEqual({
            visible: ['website-design', 'webshop-design'],
            hidden: ['website-done', 'old-design'],
        });
    });

    it('leaves out the tasks of other projects when projects are selected', () => {
        expect(split(['website'], [])).toEqual({
            visible: ['website-design'],
            hidden: ['website-done'],
        });
        expect(split(['none'], [])).toEqual({ visible: [], hidden: [] });
    });

    it('always shows the selected tasks', () => {
        expect(split(['website'], ['webshop-design', 'website-done'])).toEqual({
            visible: ['website-design', 'website-done', 'webshop-design'],
            hidden: [],
        });
    });

    it('shows the tasks while the projects are loading', () => {
        const { visible } = splitFilterTasks(tasks, new Map(), [], []);
        expect(visible).toHaveLength(3);
    });
});
