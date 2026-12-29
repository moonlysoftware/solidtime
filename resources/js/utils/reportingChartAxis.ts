import { formatNumber } from '@/packages/ui/src/utils/number';

const MINUTE = 60;
const HOUR = 3600;
const MAX_STEPS = 5;

/**
 * Returns a y-axis (in seconds) with steps of whole minutes or hours. The chart library would pick
 * round numbers of seconds, which are no round numbers of hours.
 */
export function getDurationAxis(maxSeconds: number): { max: number; interval: number } {
    if (maxSeconds <= 0) return { max: HOUR, interval: HOUR };

    const interval = getStep(maxSeconds / MAX_STEPS);
    return { max: Math.ceil(maxSeconds / interval) * interval, interval };
}

function getStep(minimum: number): number {
    const step = [5 * MINUTE, 10 * MINUTE, 15 * MINUTE, 30 * MINUTE].find((el) => el >= minimum);
    if (step) return step;

    for (let factor = HOUR; ; factor *= 10) {
        const step = [1, 2, 5].map((el) => el * factor).find((el) => el >= minimum);
        if (step) return step;
    }
}

export function formatAxisDuration(seconds: number, numberFormat?: string): string {
    return seconds % HOUR === 0
        ? `${formatHours(seconds / HOUR, 0, numberFormat)}h`
        : `${formatHours(seconds / HOUR, 2, numberFormat)}h`;
}

/**
 * Short total above a bar, e.g. "83.1 h". The tooltip of the chart shows the exact duration.
 */
export function formatBarTotal(seconds: number, numberFormat?: string): string {
    if (seconds <= 0) return '';

    const hours = seconds / HOUR;
    if (hours < 0.05) return `<${formatHours(0.1, 1, numberFormat)} h`;
    return `${formatHours(hours, hours >= 100 ? 0 : 1, numberFormat)} h`;
}

function formatHours(hours: number, decimals: number, numberFormat?: string): string {
    // formatNumber always adds two decimals, drop the zeros at the end
    return formatNumber(Number(hours.toFixed(decimals)), numberFormat)
        .replace(/[.,]00$/, '')
        .replace(/([.,]\d)0$/, '$1');
}
