import type { SortDirection } from '@/utils/useSortableTable';

export type ReportingSortColumn = 'name' | 'duration' | 'cost';

/** The first click on these columns sorts highest first, the same as in the other tables */
export const REPORTING_DESC_FIRST_COLUMNS: ReadonlySet<ReportingSortColumn> = new Set([
    'duration',
    'cost',
]);

type SortableRow = {
    key: string | null;
    seconds: number;
    cost: number | null;
    description?: string | null;
};

const TIME_GROUPS = ['day', 'week', 'month', 'year'];
const collator = new Intl.Collator(undefined, { numeric: true, sensitivity: 'base' });

/**
 * Sorts the rows of one level of the report table. Equal rows are sorted by name, and rows without
 * a value (like "No Project" when sorting by name) are last in both directions.
 */
export function sortReportingRows<T extends SortableRow>(
    rows: T[],
    groupedType: string | null,
    column: ReportingSortColumn,
    direction: SortDirection
): T[] {
    // A formatted date like 29-12-2026 does not sort by time, but its key does
    const nameOf = (row: T) =>
        row.key === null
            ? null
            : TIME_GROUPS.includes(groupedType ?? '')
              ? row.key
              : (row.description ?? null);
    const compareNames = (a: T, b: T, sign: number) => {
        const [nameA, nameB] = [nameOf(a), nameOf(b)];
        if (nameA === null || nameB === null) {
            return Number(nameA === null) - Number(nameB === null);
        }
        return sign * collator.compare(nameA, nameB);
    };
    const sign = direction === 'asc' ? 1 : -1;

    return [...rows].sort((a, b) => {
        if (column === 'name') return compareNames(a, b, sign);
        const difference =
            column === 'duration' ? a.seconds - b.seconds : (a.cost ?? 0) - (b.cost ?? 0);
        return sign * difference || compareNames(a, b, 1);
    });
}
