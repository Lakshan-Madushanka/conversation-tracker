const units: ReadonlyArray<[Intl.RelativeTimeFormatUnit, number]> = [
    ['year', 31_536_000_000],
    ['month', 2_592_000_000],
    ['week', 604_800_000],
    ['day', 86_400_000],
    ['hour', 3_600_000],
    ['minute', 60_000],
];

/**
 * Turns an ISO timestamp into a quiet, human phrase like "2 hours ago".
 * Returns an empty string when the timestamp cannot be read.
 */
export function relativeTime(iso: string, now: number = Date.now()): string {
    const time = Date.parse(iso);

    if (Number.isNaN(time)) {
        return '';
    }

    const formatter = new Intl.RelativeTimeFormat(undefined, {
        numeric: 'auto',
    });
    const delta = time - now;

    for (const [unit, milliseconds] of units) {
        if (Math.abs(delta) >= milliseconds) {
            return formatter.format(Math.round(delta / milliseconds), unit);
        }
    }

    return formatter.format(Math.round(delta / 1000), 'second');
}

/**
 * The first moment of the day a timestamp falls on, in the learner's own
 * timezone. Comparing these tells us whether something happened on a later
 * calendar day, not merely a later moment.
 */
function startOfDay(time: number): number {
    const date = new Date(time);

    return new Date(
        date.getFullYear(),
        date.getMonth(),
        date.getDate(),
    ).getTime();
}

/** Whether an ISO timestamp falls on a calendar day after another one. */
export function isLaterDay(iso: string, thanIso: string): boolean {
    const time = Date.parse(iso);
    const thanTime = Date.parse(thanIso);

    if (Number.isNaN(time) || Number.isNaN(thanTime)) {
        return false;
    }

    return startOfDay(time) > startOfDay(thanTime);
}

/**
 * Turns an ISO timestamp into a short date such as "12 Oct", keeping the year
 * only when it is not the current one. Returns an empty string when the
 * timestamp cannot be read.
 */
export function shortDate(iso: string): string {
    const time = Date.parse(iso);

    if (Number.isNaN(time)) {
        return '';
    }

    const date = new Date(time);
    const sameYear = date.getFullYear() === new Date().getFullYear();

    return new Intl.DateTimeFormat(undefined, {
        day: 'numeric',
        month: 'short',
        ...(sameYear ? {} : { year: 'numeric' }),
    }).format(date);
}

/**
 * Turns an ISO timestamp into a local date and time such as "12 Oct, 14:30",
 * keeping the year only when it is not the current one. Returns an empty
 * string when the timestamp cannot be read.
 */
export function shortDateTime(iso: string): string {
    const time = Date.parse(iso);

    if (Number.isNaN(time)) {
        return '';
    }

    const date = new Date(time);
    const sameYear = date.getFullYear() === new Date().getFullYear();

    return new Intl.DateTimeFormat(undefined, {
        day: 'numeric',
        month: 'short',
        ...(sameYear ? {} : { year: 'numeric' }),
        hour: '2-digit',
        minute: '2-digit',
    }).format(date);
}

/**
 * A money amount the reports store as integer cents, shown as currency.
 * The default currency matches the one billing configures.
 */
export function formatCurrency(cents: number, currency = 'usd'): string {
    return new Intl.NumberFormat(undefined, {
        style: 'currency',
        currency: currency.toUpperCase(),
    }).format(cents / 100);
}

/** Shows small recorded costs without rounding them to zero cents. */
export function formatDollarCurrency(
    dollars: string,
    currency = 'usd',
): string {
    const amount = Number(dollars);

    return new Intl.NumberFormat(undefined, {
        style: 'currency',
        currency: currency.toUpperCase(),
        minimumFractionDigits: 2,
        maximumFractionDigits: 8,
    }).format(amount);
}

/**
 * A credit amount stored as a decimal string, shown with grouping and at most
 * two decimals. Credits are precision-preserving in the database; the screen
 * only ever needs a readable number.
 */
export function formatCredits(credits: string | number): string {
    const value =
        typeof credits === 'number' ? credits : Number.parseFloat(credits);

    if (!Number.isFinite(value)) {
        return '0';
    }

    return new Intl.NumberFormat(undefined, {
        maximumFractionDigits: 2,
    }).format(value);
}

/** Removes insignificant trailing zeroes from a decimal rate string. */
export function formatAiRate(rate: string | null): string {
    if (rate === null || rate === '') {
        return '';
    }

    const [integer, fraction] = rate.split('.');

    if (fraction === undefined) {
        return rate;
    }

    const trimmedFraction = fraction.replace(/0+$/, '');

    return trimmedFraction === '' ? integer : `${integer}.${trimmedFraction}`;
}

/** A fraction such as 0.62 shown as a percentage, or 0 when it is not one. */
export function formatPercent(fraction: number): string {
    if (!Number.isFinite(fraction)) {
        return '0%';
    }

    return new Intl.NumberFormat(undefined, {
        style: 'percent',
        maximumFractionDigits: 1,
    }).format(fraction);
}
