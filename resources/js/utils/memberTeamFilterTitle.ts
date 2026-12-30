const MAX_NAMES = 2;

/**
 * Label of the team filter. Shows which teams are selected, so that a filtered report is
 * recognizable without opening the filter.
 */
export function getMemberTeamFilterTitle(selectedNames: string[]) {
    if (selectedNames.length === 0) return 'Teams';
    const hiddenCount = selectedNames.length - MAX_NAMES;
    const names = selectedNames.slice(0, MAX_NAMES).join(', ');
    return hiddenCount > 0 ? `${names} +${hiddenCount}` : names;
}
