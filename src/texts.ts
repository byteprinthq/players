export type Texts = { [key: string]: string | Texts };

/** The panel's route for words knows two letters: "zh-Hans" is asked for as "zh". */
export const short = (locale: string): string => locale.toLowerCase().slice(0, 2);

export const rightToLeft = (locale: string): boolean => ['ar', 'he', 'fa', 'ur'].includes(short(locale));

/** One text ("stop.name" is in a group) with its values put in; empty as long as nothing is loaded. */
export function fill(texts: Texts | undefined, key: string, values: Record<string, string | number> = {}): string {
    if (!texts) return '';
    const found = key.split('.').reduce<string | Texts | undefined>((at, part) => (typeof at === 'object' ? at[part] : undefined), texts);
    return typeof found === 'string' ? found.replace(/\{\{([\w.-]+)\}\}/g, (all, name: string) => (name in values ? String(values[name]) : all)) : key;
}
