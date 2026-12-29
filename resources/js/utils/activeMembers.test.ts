import { expect, test } from 'vitest';
import type { Member } from '@/packages/api/src';
import { splitFormerMembers } from './activeMembers';

const members = [
    { id: 'active', is_placeholder: false },
    { id: 'former', is_placeholder: true },
    { id: 'former-selected', is_placeholder: true },
] as Member[];
const ids = (list: Member[]) => list.map((member) => member.id);

test('hides members without an account, unless they are selected', () => {
    const { visible, hidden } = splitFormerMembers(members, ['former-selected']);
    expect(ids(visible)).toEqual(['active', 'former-selected']);
    expect(ids(hidden)).toEqual(['former']);
});
