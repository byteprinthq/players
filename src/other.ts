import { http, queryClient } from '@pterodactyl/sdk';
import { useQuery } from '@tanstack/react-query';
import { address, useUuid } from './api';

export type Act = 'message' | 'kick' | 'ban' | 'unban' | 'allow' | 'disallow' | 'op' | 'deop';
export type ListName = 'bans' | 'allow' | 'admins';

export interface Feature {
    state: 'on' | 'closed' | 'offline' | 'wait_off' | 'setup';
    by: 'name' | 'id' | 'slot';
    reason: boolean;
}
export interface OnNow {
    who: string;
    name: string;
    id: string | null;
    slot: string | null;
    ping: number | null;
    character: string | null;
    account?: string;
}
export interface Entry {
    id: string | null;
    name: string | null;
    reason: string | null;
    until: string | null;
}
export interface Logged {
    number: number;
    who: string;
    name: string;
    id: string | null;
    action: string;
    text: string;
    by: string;
    at: number;
    until: number | null;
}
export interface Other {
    game: 'other';
    state: string;
    profile: { id: string; name: string; way: string; idLabel: string | null };
    read: { how: 'ok' | 'raw' | 'silent' | 'none' | 'off' | 'setup' | 'asking'; problem: { code: string; about: string } | null; raw: string[] };
    count: number | null;
    people: OnNow[];
    known: { who: string; name: string; id: string | null; last: number }[];
    lists: Partial<Record<ListName, { entries: Entry[] | null; raw: string[]; problem: string | null; from: string | null }>>;
    banned: Logged[];
    features: Partial<Record<Act, Feature>>;
    missing: Record<string, string>;
    notes: string[];
    page?: string;
    times: number[];
    can: { note: boolean };
}
export interface About {
    who: string;
    name: string | null;
    id: string | null;
    first: number | null;
    last: number | null;
    history: Logged[];
    can: { note: boolean };
}
export interface Ask {
    action: Act;
    name?: string;
    id?: string;
    slot?: string;
    account?: string;
    text?: string;
    hours?: number;
}

/**
 * Asking the game takes a while on some servers, so there are two questions: what the panel knows at once, and the game's own answer.
 * The page shows the first until the second is here.
 */
export function useOther() {
    const uuid = useUuid();
    const ask = async (quick: boolean) => {
        const { data } = await http.get<Other>(address(uuid), { timeout: 40_000, params: quick ? { quick: 1 } : undefined });
        // A made-up address may ask this of a Minecraft server: that answer is another shape and is not one of these.
        if (data.game !== 'other') throw new Error('not this view');
        return data;
    };
    const full = useQuery({ queryKey: ['players', uuid, 'other'], queryFn: () => ask(false), retry: false, refetchInterval: 30_000 });
    const quick = useQuery({ queryKey: ['players', uuid, 'other', 'quick'], queryFn: () => ask(true), retry: false, enabled: full.data === undefined });
    const data = full.data ?? quick.data;
    return { data, error: full.error ?? quick.error, isPending: data === undefined && full.isPending, refetch: full.refetch, failed: full.isError };
}

export function useRecord(who: string) {
    const uuid = useUuid();
    return useQuery({
        queryKey: ['players', uuid, 'record', who],
        queryFn: async () => (await http.get<About>(`${address(uuid)}/record`, { params: { who } })).data,
        retry: false,
    });
}

const again = (uuid: string) => void queryClient.invalidateQueries({ queryKey: ['players', uuid] });

export async function act(uuid: string, what: Ask) {
    try {
        return (await http.post<{ how: 'command' | 'file' | 'rest'; ok: boolean | null; said: string | null }>(`${address(uuid)}/do`, what, { timeout: 40_000 })).data;
    } finally {
        again(uuid);
    }
}

export async function writeNote(uuid: string, note: { who: string; name: string; id?: string; text: string }) {
    await http.post(`${address(uuid)}/note`, note);
    again(uuid);
}

export async function forgetNote(uuid: string, number: number) {
    await http.delete(`${address(uuid)}/note`, { data: { number } });
    again(uuid);
}
