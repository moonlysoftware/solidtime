import { describe, expect, test } from 'vitest';
import { sortReportingRows, type ReportingSortColumn } from './reportingSort';

const rows = [
    { key: '1', description: 'project 10', seconds: 60, cost: 500 },
    { key: null, description: 'No Project', seconds: 90, cost: 0 },
    { key: '2', description: 'Project 2', seconds: 60, cost: 900 },
    { key: '3', description: 'Alpha', seconds: 30, cost: null },
];
const sorted = (column: ReportingSortColumn, direction: 'asc' | 'desc') =>
    sortReportingRows(rows, 'project', column, direction).map((row) => row.description);

describe('sortReportingRows', () => {
    test('sorts names with numbers, and keeps the row without a name last', () => {
        expect(sorted('name', 'asc')).toEqual(['Alpha', 'Project 2', 'project 10', 'No Project']);
        expect(sorted('name', 'desc')).toEqual(['project 10', 'Project 2', 'Alpha', 'No Project']);
    });

    test('sorts equal durations by name', () => {
        expect(sorted('duration', 'desc')).toEqual([
            'No Project',
            'Project 2',
            'project 10',
            'Alpha',
        ]);
        expect(sorted('duration', 'asc')).toEqual([
            'Alpha',
            'Project 2',
            'project 10',
            'No Project',
        ]);
    });

    test('sorts by cost', () => {
        expect(sorted('cost', 'desc')).toEqual(['Project 2', 'project 10', 'Alpha', 'No Project']);
        expect(sorted('cost', 'asc')).toEqual(['Alpha', 'No Project', 'project 10', 'Project 2']);
    });

    test('sorts dates by time instead of by their label', () => {
        const days = [
            { key: '2026-12-01', description: '01-12-2026', seconds: 1, cost: 0 },
            { key: '2026-11-30', description: '30-11-2026', seconds: 1, cost: 0 },
        ];
        expect(sortReportingRows(days, 'day', 'name', 'asc').map((day) => day.key)).toEqual([
            '2026-11-30',
            '2026-12-01',
        ]);
    });

    test('does not change the original rows', () => {
        const before = [...rows];
        sorted('duration', 'desc');
        expect(rows).toEqual(before);
    });
});
