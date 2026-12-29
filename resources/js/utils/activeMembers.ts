import type { Member } from '@/packages/api/src';

/**
 * Splits the members into those to choose from and those that are hidden. Placeholders have no
 * account: they were imported, or left the organization. Selected members are never hidden, so
 * that they can always be deselected.
 */
export function splitFormerMembers(members: Member[], selectedIds: string[]) {
    const isHidden = (member: Member) => member.is_placeholder && !selectedIds.includes(member.id);
    return {
        visible: members.filter((member) => !isHidden(member)),
        hidden: members.filter(isHidden),
    };
}
