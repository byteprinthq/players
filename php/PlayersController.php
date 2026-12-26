<?php

declare(strict_types=1);

namespace Players;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Players\Others\OthersController;
use Players\Others\Profiles;
use Pterodactyl\Contracts\Servers\ReadsServerState;
use Pterodactyl\Exceptions\Http\Connection\DaemonConnectionException;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;
use RuntimeException;
use Throwable;

/** What the page shows. Nothing here changes anything on the server. */
final class PlayersController
{
    private const int PAGE = 50;

    /** Whether the menu shows the page at all: only for servers that look like Minecraft. */
    public function here(Request $request, Server $server): JsonResponse
    {
        abort_unless(Rights::sees($request->user(), $server), 403);
        if (($known = self::known($request->user(), $server)) !== null) {
            return new JsonResponse($known);
        }
        try {
            $here = Game::of($server)->kind !== null;
        } catch (Throwable) {
            $here = true;
        }

        return new JsonResponse(['here' => $here]);
    }

    /** What is certain without asking the node; null where only the files of the server tell. */
    public static function known(User $user, Server $server): ?array
    {
        if (! Allowed::open($server)) {
            // Where the owner described the game and Plans keeps it closed, an administrator still sees the page: it says where to open it.
            return ['here' => $user->root_admin && ! empty(Profiles::of($server)['own'])];
        }
        if (! Rights::sees($user, $server)) {
            return ['here' => false];
        }
        if (($profile = Profiles::of($server)) !== null) {
            return ['here' => true, 'other' => $profile['name']];
        }

        // An egg for Minecraft asks for its licence; before the first start there are no files yet.
        return in_array('eula', (array) ($server->egg?->inherit_features ?? []), true) ? ['here' => true] : null;
    }

    public function index(Request $request, Server $server, ReadsServerState $states): JsonResponse
    {
        $user = $request->user();
        abort_unless(Rights::sees($user, $server), 403);
        $asked = $request->validate(['search' => 'nullable|string|max:64', 'show' => 'nullable|in:all,online,offline,allowed,ops,banned', 'sort' => 'nullable|in:seen,name', 'page' => 'nullable|integer|min:1|max:10000']);
        if (($profile = Profiles::of($server)) !== null) {
            return OthersController::index($request, $server, $profile);
        }
        $game = Game::of($server);
        $state = $states->read($server)->state;
        if ($game->kind === null) {
            return new JsonResponse(['game' => null, 'state' => $state]);
        }
        $known = People::of($server, $game);
        $online = Online::of($server, $game, $state);
        $people = self::together($known['people'], $online['people'], $game->bedrock());
        $is = ['all' => fn (array $one): bool => true, 'online' => fn (array $one): bool => $one['online'], 'offline' => fn (array $one): bool => ! $one['online'], 'allowed' => fn (array $one): bool => $one['allowed'],
            'ops' => fn (array $one): bool => $one['op'] !== null, 'banned' => fn (array $one): bool => $one['ban'] !== null];
        $counts = array_map(fn (callable $test): int => count(array_filter($people, $test)), $is);
        $search = mb_strtolower(trim((string) ($asked['search'] ?? '')));
        $found = array_values(array_filter($people, fn (array $one): bool => $is[$asked['show'] ?? 'all']($one)
            && ($search === '' || str_contains(mb_strtolower((string) $one['name']), $search) || str_contains((string) $one['id'], $search) || $one['xuid'] === $search)));
        $byName = ($asked['sort'] ?? 'seen') === 'name';
        usort($found, fn (array $a, array $b): int => ($byName ? 0 : ($b['online'] <=> $a['online'] ?: ($b['seen'] ?? 0) <=> ($a['seen'] ?? 0)))
            ?: ($a['name'] === null) <=> ($b['name'] === null) ?: strcasecmp((string) $a['name'], (string) $b['name']) ?: strcmp((string) $a['id'], (string) $b['id']));
        $pages = max(1, (int) ceil(count($found) / self::PAGE));
        $page = min($pages, (int) ($asked['page'] ?? 1));

        return new JsonResponse([
            'game' => $game->kind, 'state' => $state,
            'online' => ['source' => $online['source'], 'count' => $online['count'], 'max' => $online['max'], 'whole' => $online['whole'], 'names' => array_values(array_filter(array_column($online['people'], 'name')))],
            'allowlist' => $game->allowlist(), 'level' => $game->level(), 'spawn' => $game->start($server)['spawn'] !== null,
            'counts' => $counts, 'cut' => $known['cut'], 'problems' => (object) (($game->problem === null ? [] : ['server.properties' => $game->problem]) + $known['problems']),
            'people' => $this->named(array_slice($found, ($page - 1) * self::PAGE, self::PAGE), $server, $game),
            'found' => count($found), 'page' => $page, 'pages' => $pages,
            'can' => Rights::of($user, $server, $state),
        ]);
    }

    public function person(Request $request, Server $server, ReadsServerState $states): JsonResponse
    {
        $user = $request->user();
        abort_unless(Rights::sees($user, $server), 403);
        $asked = $request->validate(['who' => 'required|string|max:64']);
        abort_if(Profiles::of($server) !== null, 404);
        $game = Game::of($server);
        $state = $states->read($server)->state;
        abort_if($game->kind === null, 404);
        $online = Online::of($server, $game, $state);
        $known = People::of($server, $game);
        $person = self::pick(self::together($known['people'], $online['people'], $game->bedrock()), $asked['who']);
        abort_if($person === null, 404);

        $items = Rights::may($user, $server, 'inventory');
        $files = new Files($server);
        $body = $statistics = $problem = null;
        // Only for those who have a file: the node writes an error into its log for each one asked for in vain.
        if ($person['id'] !== null && ($person['played'] || $known['cut'])) {
            foreach (['data' => 'dat', 'stats' => 'json'] as $what => $ending) {
                try {
                    $file = $files->newest($game->folders($what), "{$person['id']}.$ending", 2_000_000);
                    if ($file !== null) {
                        $what === 'data' ? $body = Body::read($file) : $statistics = Body::statistics($file) ?? throw new RuntimeException('Not statistics');
                    }
                } catch (DaemonConnectionException $lost) {
                    throw $lost;
                } catch (RuntimeException) {
                    $problem = true;
                }
            }
        }
        if ($person['name'] === null && $person['id'] !== null) {
            $person['name'] = $body['name'] ?? Mojang::look($person['id'])['name'] ?? null;
            $person['name'] !== null && People::learn($server, $person['id'], $person['name']);
        }
        if ($body !== null) {
            $body = array_diff_key($body, ['name' => 1, 'version' => 1], $items ? [] : ['worn' => 1, 'hotbar' => 1, 'pack' => 1, 'ender' => 1]);
        }

        $start = $game->start($server);
        $can = Rights::of($user, $server, $state);
        // Only where the server has a plugin for it: the game has no command that lets people fly.
        if (! $start['fly']) {
            $can['actions'] = array_values(array_diff($can['actions'], ['fly']));
            $can['closed'] = array_values(array_diff($can['closed'], ['fly']));
        }

        return new JsonResponse([
            'desk' => self::desk($game, $start), 'game' => $game->kind, 'state' => $state, 'person' => $person, 'body' => $body, 'statistics' => $statistics, 'unreadable' => $problem === true,
            'visits' => $person['name'] !== null && ! $game->bedrock() ? (new History($server))->person($person['name'], $state === 'running') : [],
            'level' => $game->level(), 'spawn' => $start['spawn'] !== null, 'names' => array_values(array_filter(array_column($online['people'], 'name'))),
            'can' => $can,
        ]);
    }

    /**
     * What this version of the game can do, so that the page offers nothing else.
     *
     * @param  array<string, mixed>  $start
     * @return array<string, mixed>
     */
    private static function desk(Game $game, array $start): array
    {
        [$bedrock, $version] = [$game->bedrock(), $start['version']];

        return [
            // Whether the server can be asked how somebody is now.
            'live' => ! $bedrock && $version >= 1519 && Rules::get('live'),
            'worlds' => $start['worlds'], 'border' => $start['border'], 'low' => $bedrock || $version >= 2860 ? -64 : 0,
            // Damage by any number, or only in the three steps of the effect.
            'exact' => $bedrock || Commands::hurts($version),
            'points' => ! $bedrock && $version >= 1519,
            'forever' => ! $bedrock && $version >= 3337,
            // The number of a named or enchanted thing can only be changed since 1.20.5.
            'counts' => $version >= 3837, 'plugins' => $game->plugins,
        ];
    }

    /** How somebody is right now. Asks the server's console, so only while the page is open and looked at. */
    public function live(Request $request, Server $server, ReadsServerState $states): JsonResponse
    {
        $user = $request->user();
        abort_unless(Rights::sees($user, $server), 403);
        $asked = $request->validate(['who' => 'required|string|max:64', 'fresh' => 'nullable|boolean']);
        abort_if(Profiles::of($server) !== null, 404);
        $game = Game::of($server);
        abort_if($game->kind === null, 404);
        if ($states->read($server)->state !== 'running') {
            return new JsonResponse(['why' => 'offline']);
        }
        $name = $asked['who'];
        if (! Names::fits($name, false)) {
            // By the id: only a name goes into a command.
            $name = self::pick(People::of($server, $game)['people'], $name)['name'] ?? '';
        }
        if (! Names::fits((string) $name, false)) {
            return new JsonResponse(['why' => 'name']);
        }
        $items = Rights::may($user, $server, 'inventory');
        $state = Live::of($server, $game, $name, $items, (bool) ($asked['fresh'] ?? false));
        if (is_string($state)) {
            return new JsonResponse(['why' => $state]);
        }
        // What the console was not asked stays as the file says it.
        $state['body'] = array_diff_key($state['body'], array_flip(['name', 'version', 'first', 'last', 'health_most', ...($items ? [] : ['worn', 'hotbar', 'pack', 'ender'])]));

        return new JsonResponse($state);
    }

    /** Faces for the people on the page. New ones a few at a time; the page asks again for the rest. */
    public function faces(Request $request, Server $server): JsonResponse
    {
        abort_unless(Rights::sees($request->user(), $server), 403);
        $ids = $request->validate(['ids' => 'required|array|min:1|max:50', 'ids.*' => 'required|string|size:36'])['ids'];
        $until = microtime(true) + 6;
        $new = 0;
        $faces = [];
        $more = false;
        foreach (array_unique($ids) as $id) {
            $id = strtolower((string) $id);
            $look = Mojang::look($id, false);
            if ($look === null && Rules::get('mojang')) {
                // Only people of this server are asked for, so that nobody uses the panel to look up others.
                if ($new < 10 && microtime(true) < $until) {
                    $known ??= array_column(People::of($server, Game::of($server))['people'], 'id');
                    $new++;
                    $look = in_array($id, $known, true) ? Mojang::look($id) : ['face' => null];
                } else {
                    $more = true;
                }
            }
            if ($look !== null) {
                $faces[$id] = $look['face'];
            }
        }

        return new JsonResponse(['faces' => (object) $faces, 'more' => $more]);
    }

    public function history(Request $request, Server $server, ReadsServerState $states): JsonResponse
    {
        abort_unless(Rights::sees($request->user(), $server), 403);
        $asked = $request->validate(['day' => 'nullable|date_format:Y-m-d']);
        if (Profiles::of($server) !== null || Game::of($server)->kind !== 'java') {
            return new JsonResponse(['day' => null, 'days' => [], 'visits' => [], 'most' => 0, 'whole' => true]);
        }

        return new JsonResponse((new History($server))->day($asked['day'] ?? null, $states->read($server)->state === 'running'));
    }

    /**
     * Puts those who are there now into the list of those who are known.
     *
     * @param  list<array<string, mixed>>  $people
     * @param  list<array{name: string, id: string|null}>  $online
     * @return list<array<string, mixed>>
     */
    public static function together(array $people, array $online, bool $bedrock): array
    {
        $ids = $names = [];
        foreach ($people as $n => $one) {
            $people[$n]['online'] = false;
            $one['id'] !== null && $ids[$one['id']] = $n;
            $one['name'] !== null && $names[mb_strtolower($one['name'])] ??= $n;
        }
        foreach ($online as $one) {
            $n = $ids[$one['id'] ?? ''] ?? $names[mb_strtolower($one['name'])] ?? null;
            if ($n === null) {
                $people[] = ['id' => $one['id'], 'xuid' => null, 'name' => $one['name'], 'seen' => null, 'allowed' => false, 'op' => null, 'ban' => null, 'played' => false, 'online' => true];
            } else {
                $people[$n]['online'] = true;
                $people[$n]['name'] ??= $one['name'];
            }
        }

        return $people;
    }

    /**
     * @param  list<array<string, mixed>>  $people
     * @return array<string, mixed>|null
     */
    public static function pick(array $people, string $who): ?array
    {
        return array_find($people, fn (array $one): bool => $one['id'] === strtolower($who) || $one['xuid'] === $who)
            ?? array_find($people, fn (array $one): bool => $one['name'] !== null && mb_strtolower($one['name']) === mb_strtolower($who));
    }

    /** Somebody without a name is looked up in their own file, a few at a time. @param  list<array<string, mixed>>  $people @return list<array<string, mixed>> */
    private function named(array $people, Server $server, Game $game): array
    {
        $left = 8;
        foreach ($people as $n => $one) {
            if ($one['name'] === null && $one['played'] && $left-- > 0) {
                try {
                    $file = (new Files($server))->newest($game->folders('data'), "{$one['id']}.dat", 2_000_000);
                    $name = $file === null ? null : Body::read($file)['name'];
                } catch (RuntimeException) {
                    continue;
                }
                if ($name !== null) {
                    $people[$n]['name'] = $name;
                    People::learn($server, $one['id'], $name);
                }
            }
        }

        return $people;
    }
}
