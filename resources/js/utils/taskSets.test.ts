import { describe, expect, it } from 'vitest';
import { getCopyName, getMissingTaskNames } from './taskSets';

describe('getMissingTaskNames', () => {
    it('returns only the names that the project does not have', () => {
        const taskSet = {
            tasks: [
                { name: 'Design', estimated_time: null },
                { name: 'Testing', estimated_time: 3600 },
            ],
        };
        const tasks = [
            { name: 'Design', project_id: 'project' },
            { name: 'Testing', project_id: 'other-project' },
        ];

        expect(getMissingTaskNames(taskSet, tasks, 'project')).toEqual(['Testing']);
    });
});

describe('getCopyName', () => {
    it('returns the first name that is not used yet', () => {
        expect(getCopyName('Website', ['Website'])).toBe('Website (copy)');
        expect(getCopyName('Website', ['Website', 'Website (copy)'])).toBe('Website (copy 2)');
    });

    it('keeps the name within the maximum length', () => {
        const copyName = getCopyName('a'.repeat(255), []);

        expect(copyName).toHaveLength(255);
        expect(copyName.endsWith(' (copy)')).toBe(true);
    });
});
