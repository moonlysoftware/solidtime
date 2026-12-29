import { describe, expect, test } from 'vitest';
import type { Project, Task } from '@/packages/api/src';
import { indexBy } from './indexBy';
import { getTaskReportLink } from './taskReportLink';

const taskList = [
    { id: 'task-1', name: 'Design', project_id: 'project-1' },
    { id: 'task-2', name: 'Build', project_id: 'project-2' },
] as Task[];
const tasks = indexBy(taskList, 'id');
const projects = indexBy([{ id: 'project-1', name: 'Website' }] as Project[], 'id');

describe('getTaskReportLink', () => {
    test('returns the task when its project is accessible', () => {
        expect(getTaskReportLink('task-1', tasks, projects)).toEqual({ taskId: 'task-1' });
    });

    test('gives a reason when the project is not accessible', () => {
        expect(getTaskReportLink('task-2', tasks, projects)).toEqual({
            taskName: 'Build',
            unavailableReason: 'You do not have access to this project',
        });
    });

    test('gives a reason when the task is not accessible', () => {
        expect(getTaskReportLink('task-3', tasks, projects)).toEqual({
            taskName: 'Unknown Task',
            unavailableReason: 'You do not have access to this project',
        });
    });

    test('returns nothing without a task', () => {
        expect(getTaskReportLink(null, tasks, projects)).toBeNull();
    });

    test('returns nothing while the tasks or projects are loading', () => {
        expect(getTaskReportLink('task-1', undefined, projects)).toBeNull();
        expect(getTaskReportLink('task-1', tasks, undefined)).toBeNull();
    });
});
