import { describe, expect, it } from 'vitest';
import type { DayEvent, SuggestionBox } from './calendarTypes';
import { placeSuggestionsBesideEvents } from './suggestionLayout';

function event(top: number, height: number, left = '0%', width = '100%'): DayEvent {
    return { top, height, left, width } as DayEvent;
}

function box(id: string, top: number, height: number): SuggestionBox {
    return {
        dateStr: '2026-12-10',
        top,
        height,
        suggestion: { id, description: id, start: '', end: '' },
    };
}

describe('placeSuggestionsBesideEvents', () => {
    it('keeps the entries as they are without suggestions', () => {
        const events = [event(0, 60)];
        expect(placeSuggestionsBesideEvents(events, []).dayEvents).toBe(events);
    });

    it('uses the full width without overlap, also when they touch', () => {
        const result = placeSuggestionsBesideEvents([event(0, 60)], [box('a', 60, 60)]);
        expect(result.dayEvents).toMatchObject([{ left: '0%', width: '100%' }]);
        expect(result.suggestionBoxes).toMatchObject([{ left: '0%', width: '100%' }]);
    });

    it('places a suggestion next to the entry that covers it', () => {
        const result = placeSuggestionsBesideEvents([event(0, 60)], [box('a', 0, 60)]);
        expect(result.dayEvents).toMatchObject([{ left: '0%', width: '60%' }]);
        expect(result.suggestionBoxes).toMatchObject([{ left: '60%', width: '40%' }]);
    });

    it('scales all columns of overlapping entries, so they do not cover each other', () => {
        const result = placeSuggestionsBesideEvents(
            [event(0, 60, '0%', '50%'), event(30, 60, '50%', '50%')],
            [box('a', 0, 20)]
        );
        expect(result.dayEvents).toMatchObject([
            { left: '0%', width: '30%' },
            { left: '30%', width: '30%' },
        ]);
    });

    it('places overlapping suggestions next to each other and reuses free lanes', () => {
        const result = placeSuggestionsBesideEvents(
            [],
            [box('a', 0, 60), box('b', 30, 60), box('c', 60, 60)]
        );
        expect(result.suggestionBoxes).toMatchObject([
            { left: '0%', width: '50%' },
            { left: '50%', width: '50%' },
            { left: '0%', width: '50%' },
        ]);
    });
});
