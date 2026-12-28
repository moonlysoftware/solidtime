import { dateFormatMap, type DateFormat } from './time';

const DEFAULT_FORMAT: DateFormat = 'point-separated-d-m-yyyy';

/** The date format as a hint for the user, e.g. "DD-MM-YYYY". */
export function getDateInputHint(format: DateFormat = DEFAULT_FORMAT): string {
    return dateFormatMap[format];
}

/**
 * Parses a typed date into 'YYYY-MM-DD', or returns null when it is not an existing date.
 * Day, month and year follow the order of the given format. Any separator, a missing leading
 * zero and a two-digit year are accepted, and so is the ISO order (2026-12-28).
 */
export function parseDateInput(value: string, format: DateFormat = DEFAULT_FORMAT): string | null {
    const parts = value.trim().split(/\s*[-./\s]\s*/);
    if (parts.length !== 3 || !parts.every((part) => /^\d+$/.test(part))) return null;

    const order =
        parts[0]!.length === 4
            ? ['Y', 'M', 'D']
            : dateFormatMap[format].split(/[^A-Z]/).map((token) => token[0]!);
    const part = (token: string) => parts[order.indexOf(token)]!;

    const [day, month] = [part('D'), part('M')];
    const year = part('Y').length === 2 ? `20${part('Y')}` : part('Y');
    if (day.length > 2 || month.length > 2 || !/^[12]\d{3}$/.test(year)) return null;

    // Date rolls over dates that do not exist, February 30 becomes March 2
    const date = new Date(Date.UTC(Number(year), Number(month) - 1, Number(day)));
    if (date.getUTCMonth() !== Number(month) - 1 || date.getUTCDate() !== Number(day)) return null;

    return date.toISOString().slice(0, 10);
}
