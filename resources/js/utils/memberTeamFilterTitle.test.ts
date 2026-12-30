import { expect, test } from 'vitest';
import { getMemberTeamFilterTitle } from './memberTeamFilterTitle';

test('shows the names of the selected teams', () => {
    expect(getMemberTeamFilterTitle([])).toBe('Teams');
    expect(getMemberTeamFilterTitle(['Support'])).toBe('Support');
    expect(getMemberTeamFilterTitle(['Support', 'Sales'])).toBe('Support, Sales');
});

test('counts the teams that do not fit', () => {
    expect(getMemberTeamFilterTitle(['Support', 'Sales', 'Interns', 'Board'])).toBe(
        'Support, Sales +2'
    );
});
