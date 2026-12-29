import { describe, expect, test } from 'vitest';
import type { Project, Task } from '@/packages/api/src';
import { getTaskProjectLink } from './taskProjectLink';

const tasks = [
    { id: 'task-1', name: 'Design', project_id: 'project-1' },
    { id: 'task-2', name: 'Build', project_id: 'project-2' },
] as Task[];
const projects = [{ id: 'project-1', name: 'Website' }] as Project[];

describe('getTaskProjectLink', () => {
    test('returns the project of the task', () => {
        expect(getTaskProjectLink('task-1', tasks, projects)).toEqual({ projectId: 'project-1' });
    });

    test('gives a reason when the project is not accessible', () => {
        expect(getTaskProjectLink('task-2', tasks, projects)).toEqual({
            taskName: 'Build',
            unavailableReason: 'You do not have access to this project',
        });
    });

    test('gives a reason when the task is not accessible', () => {
        expect(getTaskProjectLink('task-3', tasks, projects)).toEqual({
            taskName: 'Unknown Task',
            unavailableReason: 'You do not have access to this project',
        });
    });

    test('returns nothing without a task', () => {
        expect(getTaskProjectLink(null, tasks, projects)).toBeNull();
    });

    test('returns nothing while the tasks or projects are loading', () => {
        expect(getTaskProjectLink('task-1', undefined, projects)).toBeNull();
        expect(getTaskProjectLink('task-1', tasks, undefined)).toBeNull();
    });
});
