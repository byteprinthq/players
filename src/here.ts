import { http } from '@pterodactyl/sdk';

/** Whether this server has the page, and for a game other than Minecraft which one. The menu and the page ask the same once. */
export interface Here {
    here: boolean;
    other?: string;
}

export const hereKey = (uuid: string | undefined, open: boolean) => ['players', uuid, 'here', open];

export const askHere = async (uuid: string) => (await http.get<Here>(`/api/client/servers/${uuid}/extensions/players/here`)).data;
