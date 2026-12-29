import type { DayEvent, SuggestionBox } from './calendarTypes';

// Share of the day column for suggestions that overlap with time entries
const SUGGESTION_SHARE = 0.4;

type Item =
    | { type: 'event'; top: number; bottom: number; event: DayEvent }
    | { type: 'suggestion'; top: number; bottom: number; box: SuggestionBox };

/** Groups items that transitively overlap, touching items do not overlap. */
function groupOverlapping(items: Item[]): Item[][] {
    const groups: Item[][] = [];
    let groupBottom = -Infinity;
    for (const item of [...items].sort((a, b) => a.top - b.top)) {
        if (groups.length === 0 || item.top >= groupBottom) {
            groups.push([item]);
            groupBottom = item.bottom;
        } else {
            groups[groups.length - 1]!.push(item);
            groupBottom = Math.max(groupBottom, item.bottom);
        }
    }
    return groups;
}

/**
 * Places suggestions next to the time entries they overlap with, and next to each other.
 * Without this a time entry would cover the suggestion completely. Entries and suggestions
 * without overlap keep the full width.
 */
export function placeSuggestionsBesideEvents(
    dayEvents: DayEvent[],
    suggestionBoxes: SuggestionBox[]
): { dayEvents: DayEvent[]; suggestionBoxes: SuggestionBox[] } {
    if (suggestionBoxes.length === 0) return { dayEvents, suggestionBoxes };

    const placedEvents = new Map<DayEvent, DayEvent>();
    const placedBoxes = new Map<SuggestionBox, SuggestionBox>();
    const groups = groupOverlapping([
        ...dayEvents.map((event): Item => ({
            type: 'event',
            top: event.top,
            bottom: event.top + event.height,
            event,
        })),
        ...suggestionBoxes.map((box): Item => ({
            type: 'suggestion',
            top: box.top,
            bottom: box.top + box.height,
            box,
        })),
    ]);

    for (const group of groups) {
        const suggestions = group.filter((item) => item.type === 'suggestion');
        const events = group.filter((item) => item.type === 'event');
        if (suggestions.length === 0) continue;

        const eventShare = events.length > 0 ? 1 - SUGGESTION_SHARE : 1;
        for (const { event } of events) {
            placedEvents.set(event, {
                ...event,
                left: `${parseFloat(event.left) * eventShare}%`,
                width: `${parseFloat(event.width) * eventShare}%`,
            });
        }

        // Each suggestion goes in the first lane where it fits
        const laneBottoms: number[] = [];
        const lanes = suggestions.map((item) => {
            const free = laneBottoms.findIndex((bottom) => bottom <= item.top);
            const lane = free === -1 ? laneBottoms.length : free;
            laneBottoms[lane] = item.bottom;
            return lane;
        });
        const start = events.length > 0 ? eventShare * 100 : 0;
        const laneWidth = (100 - start) / laneBottoms.length;
        suggestions.forEach(({ box }, index) => {
            placedBoxes.set(box, {
                ...box,
                left: `${start + lanes[index]! * laneWidth}%`,
                width: `${laneWidth}%`,
            });
        });
    }

    return {
        dayEvents: dayEvents.map((event) => placedEvents.get(event) ?? event),
        suggestionBoxes: suggestionBoxes.map((box) => placedBoxes.get(box) ?? box),
    };
}
