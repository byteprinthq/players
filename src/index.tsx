import './styles.css';
import { definePterodactylExtension, http, type ScreenContext } from '@pterodactyl/sdk';
import { useSuspenseQuery } from '@tanstack/react-query';
import { askHere, hereKey, type Here } from './here';
import { useOpen, useSaid } from './plans';

/** The menu shows Players only for servers that look like Minecraft. */
function useIsHere({ server, user }: ScreenContext): boolean {
    const uuid = server?.attributes.uuid;
    // Where Plans has closed Players, its own question would be refused: it is not asked.
    const open = useOpen('players', server);
    // Mostly the panel has said it with the server. The two questions below are for where it has not.
    const said = useSaid<Here>('players', uuid);

    // Where the owner described the game and Plans keeps it closed, an administrator still sees the page: it says where to open it.
    const told = useSuspenseQuery({
        queryKey: ['players', uuid, 'closed', !said && !open && user.rootAdmin],
        queryFn: async () => (uuid && !said && !open && user.rootAdmin ? (await http.get<{ here: boolean }>(`/api/client/extensions/players/closed/${uuid}`)).data.here : false),
        staleTime: 600_000,
        retry: false,
    }).data;

    const here = useSuspenseQuery({
        queryKey: hereKey(uuid, open && !said),
        queryFn: async () => (uuid && open && !said ? await askHere(uuid) : { here: false }),
        staleTime: 600_000,
        retry: false,
    }).data.here;

    return said ? said.here : here || told;
}

export default definePterodactylExtension({
    setup({ screens }) {
        screens.register('main', () => import('./Page'), { visible: useIsHere });
    },
});
