const steps: [Intl.RelativeTimeFormatUnit, number][] = [
    ['year', 31_536_000],
    ['month', 2_592_000],
    ['day', 86_400],
    ['hour', 3600],
    ['minute', 60],
];

/** "3 hours ago", in the language of the reader. */
export function when(seconds: number, locale: string, now = Date.now() / 1000): string {
    const past = Math.min(0, seconds - now);
    const format = new Intl.RelativeTimeFormat(locale, { numeric: 'auto' });
    const [unit, size] = steps.find(([, size]) => -past >= size) ?? ['second', 1];
    return unit === 'second' ? format.format(0, 'second') : format.format(Math.trunc(past / size), unit);
}

/** The month as a word: 10/12 is not the same day everywhere. */
export const exactly = (seconds: number, locale: string) => new Intl.DateTimeFormat(locale, { day: 'numeric', month: 'short', year: 'numeric', hour: 'numeric', minute: '2-digit' }).format(new Date(seconds * 1000));

/** Times out of a log have no zone. They are shown as they stand there. */
const plain = (text: string) => new Date(`${text}Z`);
export const clock = (text: string, locale: string) => new Intl.DateTimeFormat(locale, { timeStyle: 'short', timeZone: 'UTC' }).format(plain(text));
export const dayName = (day: string, locale: string, year = true) => new Intl.DateTimeFormat(locale, { weekday: 'long', day: 'numeric', month: 'long', year: year ? 'numeric' : undefined, timeZone: 'UTC' }).format(plain(`${day}T00:00:00`));
export const shortDay = (text: string, locale: string) => new Intl.DateTimeFormat(locale, { day: 'numeric', month: 'short', timeZone: 'UTC' }).format(plain(text));
export const secondsOf = (text: string) => plain(text).getTime() / 1000;

/** "5 hr 20 min", from the browser's own words. */
export function length(seconds: number, locale: string): string {
    const part = (value: number, unit: string) => new Intl.NumberFormat(locale, { style: 'unit', unit, unitDisplay: 'short' }).format(value);
    const minutes = Math.round(seconds / 60);
    const hours = Math.floor(minutes / 60);
    if (hours >= 100) return part(hours, 'hour');
    return [hours && part(hours, 'hour'), (minutes % 60 || !hours) && part(minutes % 60, 'minute')].filter(Boolean).join(' ');
}

/** A date as the server's lists hold it, "2026-12-18 19:42:10 +0000", or as it stands there when it is something else. */
export function written(text: string, locale: string): string {
    const part = /^(\d{4}-\d\d-\d\d) (\d\d:\d\d:\d\d) ([+-]\d\d)(\d\d)$/.exec(text);
    return part ? exactly(new Date(`${part[1]}T${part[2]}${part[3]}:${part[4]}`).getTime() / 1000, locale) : text;
}
