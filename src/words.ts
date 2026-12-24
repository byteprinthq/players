import { http, useExtensionTranslation } from '@pterodactyl/sdk';
import { useQuery } from '@tanstack/react-query';
import { fill, rightToLeft, short, type Texts } from './texts';

type Values = Record<string, string | number>;

const NAME = 'ext-players::ui';

const load = async (language: string): Promise<Texts> => {
    try {
        const { data } = await http.get<Record<string, Record<string, Texts>>>('/locales/locale.json', { params: { locale: language, namespace: NAME } });
        return data[language]?.[NAME] ?? {};
    } catch {
        return {};
    }
};

/**
 * The words of resources/lang/<language>/ui.php. Text for people never stands in the code.
 *
 * With any language but English the panel asks for two languages in one request ("de+en"), and its own route refuses that.
 * Nothing is loaded then and people would read the names of the words. In that case they are asked for one language at a time.
 */
export function useWords() {
    const { t, locale, ready } = useExtensionTranslation('ui');
    // Also true for the moment until the words are there: better nothing than the names of the words.
    const missing = t('title') === 'title';
    const language = short(locale);
    const { data } = useQuery({
        queryKey: ['ext', 'players', 'words', language],
        queryFn: async () => {
            const all = { ...(await load('en')), ...(language === 'en' ? {} : await load(language)) };
            if (!all.title) throw new Error('No words');
            return all;
        },
        enabled: ready && missing,
        // Until they are here the page waits. It never shows the names of the words.
        retry: true,
        retryDelay: 2500,
        staleTime: Infinity,
        gcTime: Infinity,
    });
    // The panel itself knows no direction, so the parts of this extension say their own.
    const dir = rightToLeft(locale) ? ('rtl' as const) : undefined;
    // Names, files and dates keep their own direction inside a right-to-left sentence.
    const whole = (values?: Values) => (dir && values ? Object.fromEntries(Object.entries(values).map(([name, value]) => [name, typeof value === 'string' ? `\u2068${value}\u2069` : value])) : values);
    return { locale, dir, loaded: !missing || data !== undefined, t: (key: string, values?: Values) => (missing ? fill(data, key, whole(values)) : t(key, whole(values))) };
}
