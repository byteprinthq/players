import { http, httpErrorToHuman, queryClient, useCurrentServerRequired, usePanelLocation, usePanelNavigate } from '@pterodactyl/sdk';
import { useEffect } from 'react';
import { keepPreviousData, useQuery } from '@tanstack/react-query';

export type Action = 'message' | 'kick' | 'ban' | 'unban' | 'allow' | 'disallow' | 'whitelist' | 'op' | 'deop' | 'mode' | 'to' | 'spawn' | 'heal' | 'feed' | 'give' | 'clear';
export type Show = 'all' | 'online' | 'allowed' | 'ops' | 'banned';

export interface Person {
    id: string | null;
    xuid: string | null;
    name: string | null;
    seen: number | null;
    allowed: boolean;
    op: number | null;
    ban: { reason: string; source: string; created: string; expires: string } | null;
    played: boolean;
    online: boolean;
}
export interface Can {
    /** What this person may do on this server, after rights and the plan. */
    actions: Action[];
    /** What the person could do here, but the plan of this server does not have. */
    closed?: Action[];
    items: boolean;
    moderate: boolean;
    operator: boolean;
    inventory: boolean;
}
export interface Known {
    game: 'java' | 'bedrock';
    state: string;
    online: { source: 'ping' | 'console' | 'log' | 'off'; count: number; max: number | null; whole: boolean; names: string[] };
    allowlist: boolean | null;
    level: number;
    spawn: boolean;
    counts: Record<Show, number>;
    cut: boolean;
    /** Files that could not be read, and why. */
    problems: Record<string, 'large' | 'broken' | 'unread'>;
    people: Person[];
    found: number;
    page: number;
    pages: number;
    can: Can;
}
export type List = Known | { game: 'other'; state: string } | { game: null; state: string };

export interface Item {
    id: string;
    /** Missing for an old number nobody knows. */
    name?: string;
    count: number;
    called?: string;
    damage?: number;
    enchantments?: { id: string; name: string | null; level: number }[];
    inside?: Item[];
    slot?: number;
    on?: 'head' | 'chest' | 'legs' | 'feet' | 'offhand';
}
export interface Spot {
    world: string;
    x: number;
    y: number;
    z: number;
}
export interface Visit {
    name: string;
    from: string;
    to: string;
    end: 'left' | 'stopped' | 'open' | 'cut';
    before?: boolean;
    after?: boolean;
}
export interface Card {
    game: 'java' | 'bedrock';
    state: string;
    person: Person;
    body: {
        first: number | null;
        last: number | null;
        health: number | null;
        health_most: number;
        food: number | null;
        level: number | null;
        mode: string | null;
        place: Spot | null;
        died: Spot | null;
        worn?: Item[];
        hotbar?: Item[];
        pack?: Item[];
        ender?: Item[];
    } | null;
    statistics: { played: number | null; deaths: number; monsters: number; people: number; jumps: number; metres: number; mined: number; most_mined: { name: string; count: number }[] } | null;
    unreadable: boolean;
    visits: Visit[];
    level: number;
    spawn: boolean;
    names: string[];
    can: Can;
}
export interface Day {
    day: string | null;
    days: string[];
    visits: Visit[];
    most: number;
    whole: boolean;
}

export const address = (uuid: string) => `/api/client/servers/${uuid}/extensions/players`;
export const useUuid = () => useCurrentServerRequired().attributes.uuid;
export const keyOf = (one: Person) => one.id ?? one.xuid ?? one.name ?? '';

/** Which part of the page is open stands in the address, so that back, reload and a link work. */
export interface Place {
    tab?: 'history';
    who?: string;
    show?: Show;
    q?: string;
    sort?: 'name';
    page?: number;
    day?: string;
    /** A server of another game than Minecraft, and which of its lists is open. */
    other?: number;
    list?: string;
}
export function usePlace(): [Place, (next: Place, replace?: boolean) => void, (next: Place) => { extension: string; screen: string; params: { id: string }; search: Record<string, string | number> }] {
    const { search: raw, params } = usePanelLocation();
    const search = (raw ?? {}) as Record<string, unknown>;
    const navigate = usePanelNavigate();
    const text = (name: string) => (search[name] === undefined || search[name] === null || search[name] === '' ? undefined : String(search[name]));
    const place: Place = {
        tab: text('tab') === 'history' ? 'history' : undefined,
        // An id of seventeen digits must not be read as a number: it would lose its last ones. It stands with a "~" before it,
        // and one that was already read as too large a number is not taken at all.
        who: typeof search.who === 'number' && !Number.isSafeInteger(search.who) ? undefined : text('who')?.replace(/^~/, ''),
        show: text('show') as Show | undefined,
        q: text('q'),
        sort: text('sort') === 'name' ? 'name' : undefined,
        page: Number(text('page')) || undefined,
        day: text('day'),
        other: text('other') ? 1 : undefined,
        list: text('list'),
    };
    const to = (next: Place) => ({ extension: 'players', screen: 'main', params: { id: params.id ?? '' }, search: Object.fromEntries(Object.entries(next.who && /^\d+$/.test(next.who) ? { ...next, who: `~${next.who}` } : next).filter(([, value]) => value !== undefined && value !== '')) as Record<string, string | number> });
    return [place, (next, replace = false) => void navigate({ ...to(next), replace }), to];
}

/** Whoever comes back from a person goes on where they left the list. */
let last: string | undefined;
export const remember = (who: string) => void (last = who);
export function useReturn() {
    useEffect(() => {
        if (last && document.activeElement === document.body) document.querySelector<HTMLElement>(`[data-who="${CSS.escape(last)}"]`)?.focus();
        last = undefined;
    }, []);
}

export function useList(place: Place, off = false) {
    const uuid = useUuid();
    const { show, q, sort, page } = place;
    return useQuery({
        queryKey: ['players', uuid, 'list', show, q, sort, page],
        queryFn: async () => (await http.get<List>(address(uuid), { params: { show, search: q, sort, page } })).data,
        placeholderData: keepPreviousData,
        refetchInterval: 30_000,
        enabled: !off && !place.who && !place.other && place.tab !== 'history',
    });
}

export function useCard(who: string) {
    const uuid = useUuid();
    return useQuery({
        queryKey: ['players', uuid, 'person', who],
        queryFn: async () => (await http.get<Card>(`${address(uuid)}/person`, { params: { who } })).data,
        refetchInterval: 30_000,
        retry: false,
    });
}

export function useDay(day?: string) {
    const uuid = useUuid();
    return useQuery({
        queryKey: ['players', uuid, 'day', day],
        queryFn: async () => (await http.get<Day>(`${address(uuid)}/history`, { params: { day }, timeout: 40_000 })).data,
        placeholderData: keepPreviousData,
        retry: false,
    });
}

/** Faces come a few at a time; until all are there the panel is asked again. */
export function useFaces(ids: string[]) {
    const uuid = useUuid();
    const wanted = [...new Set(ids)].sort();
    return useQuery({
        queryKey: ['players', uuid, 'faces', wanted.join()],
        queryFn: async () => (await http.get<{ faces: Record<string, string | null>; more: boolean }>(`${address(uuid)}/faces`, { params: { ids: wanted } })).data,
        enabled: wanted.length > 0,
        staleTime: 3_600_000,
        placeholderData: keepPreviousData,
        retry: false,
        refetchInterval: ({ state }) => (state.data?.more && state.dataUpdateCount < 12 ? 5000 : false),
    }).data?.faces;
}

export interface Doing {
    action: Action;
    name?: string;
    id?: string;
    text?: string;
    on?: boolean;
    level?: number;
    mode?: string;
    other?: string;
    item?: string;
    count?: number;
    /** How long a ban lasts; without it for good. */
    hours?: number;
}
export interface Done {
    how: 'command' | 'file';
    ok: boolean | null;
    said: string | null;
}
/** What was done is seen at once; what the server says follows. */
function show(uuid: string, { action, name, id, text, on, level, hours }: Doing, { how }: Done) {
    const now = Date.now();
    const date = (at: number) => `${new Date(at).toISOString().slice(0, 19).replace('T', ' ')} +0000`;
    const fresh: Partial<Person> | undefined = {
        allow: { allowed: true },
        disallow: { allowed: false },
        op: { op: level ?? 4 },
        deop: { op: null },
        ban: { online: false, ban: { reason: text ?? '', source: how === 'file' ? 'Panel' : 'Server', created: date(now), expires: hours ? date(now + hours * 3_600_000) : 'forever' } },
        unban: { ban: null },
        kick: { online: false },
    }[action as string];
    const same = (one: Person) => (id ? one.id === id || one.xuid === id : one.name?.toLowerCase() === name?.toLowerCase());
    queryClient.setQueriesData<List>({ queryKey: ['players', uuid, 'list'] }, (old) => {
        if (!old?.game || old.game === 'other') return old;
        if (action === 'whitelist') return { ...old, allowlist: on ?? old.allowlist };
        return fresh ? { ...old, people: old.people.map((one) => (same(one) ? { ...one, ...fresh } : one)) } : old;
    });
    if (fresh) queryClient.setQueriesData<Card>({ queryKey: ['players', uuid, 'person'] }, (old) => (old && same(old.person) ? { ...old, person: { ...old.person, ...fresh } } : old));
}

export async function act(uuid: string, doing: Doing): Promise<Done> {
    try {
        const done = (await http.post<Done>(`${address(uuid)}/do`, doing, { timeout: 40_000 })).data;
        if (done.ok) show(uuid, doing, done);
        return done;
    } finally {
        void queryClient.invalidateQueries({ queryKey: ['players', uuid, 'list'] });
        void queryClient.invalidateQueries({ queryKey: ['players', uuid, 'person'] });
    }
}

type Words = (key: string, values?: Record<string, string | number>) => string;

/** Our own refusals come as a word the page has a sentence for. */
export function why(error: unknown, t: Words): string {
    const answer = (error as { response?: { status?: number; data?: { stop?: unknown; about?: unknown } } } | null)?.response;
    const data = answer?.data;
    if (typeof data?.stop === 'string') return t(`stop.${data.stop}`, { about: String(data.about ?? '') });
    if (answer?.status === 404) return t('stop.gone');
    // The panel's own words can be empty.
    return httpErrorToHuman(error) || t('stop.failed');
}
