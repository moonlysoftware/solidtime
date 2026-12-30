import { afterEach, beforeEach, describe, expect, it } from 'vitest';
import { skipDuplicatePrefetch } from './skipDuplicatePrefetch';

function fire(name: 'before' | 'start' | 'finish', path: string, prefetch = false): boolean {
    return document.dispatchEvent(
        new CustomEvent(`inertia:${name}`, {
            cancelable: name === 'before',
            detail: {
                visit: { url: new URL(path, 'http://localhost'), prefetch, async: prefetch },
            },
        })
    );
}

const prefetchIsAllowed = (path: string) => fire('before', path, true);

describe('skipDuplicatePrefetch', () => {
    let stop: () => void;
    beforeEach(() => {
        stop = skipDuplicatePrefetch();
    });
    afterEach(() => stop());

    it('allows a prefetch when no visit is running', () => {
        expect(prefetchIsAllowed('/time')).toBe(true);
    });

    it('skips only the prefetch of the page that is being visited', () => {
        fire('start', '/time');
        expect(prefetchIsAllowed('/time')).toBe(false);
        expect(prefetchIsAllowed('/goals')).toBe(true);
    });

    it('never blocks the visit itself', () => {
        fire('start', '/time');
        expect(fire('before', '/time')).toBe(true);
    });

    it('allows the prefetch again after the visit has finished', () => {
        fire('start', '/time');
        fire('finish', '/time');
        expect(prefetchIsAllowed('/time')).toBe(true);
    });

    it('keeps the newest visit when an interrupted visit finishes later', () => {
        fire('start', '/time');
        fire('start', '/goals');
        fire('finish', '/time');
        expect(prefetchIsAllowed('/goals')).toBe(false);
    });
});
