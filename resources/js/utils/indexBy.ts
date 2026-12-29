import { toRaw } from 'vue';

/**
 * Index for looking up many items of a long list, e.g. the names of all rows of a report. Searching
 * the reactive list for every row blocks the browser noticeably with thousands of tasks.
 */
export function indexBy<Key extends string, T extends Record<Key, string>>(
    items: T[],
    key: Key
): Map<string, T> {
    return new Map(toRaw(items).map((item) => [item[key], item]));
}
