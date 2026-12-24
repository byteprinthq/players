<?php

declare(strict_types=1);

namespace Players;

use Illuminate\Support\Facades\DB;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Facades\Daemon;
use Pterodactyl\Models\Server;
use Throwable;

/**
 * Bans for a time. The game's own command knows no end, and a running server does not look at its file again, so the panel lifts them:
 * the end stands in the database and is looked for every minute, also after the panel was away.
 */
final class Timed
{
    public const string FILE = 'banned-players.json';

    /** @param  array{id: string|null, name: string|null}  $who */
    public static function keep(Server $server, array $who, int $until, string $created): void
    {
        self::forget($server, $who);
        DB::table('plrs_bans')->insert(['server_id' => $server->id, 'uuid' => $who['id'], 'name' => mb_strtolower((string) ($who['name'] ?? $who['id'])), 'created' => $created, 'asked_at' => time(), 'until' => $until, 'next_at' => $until]);
    }

    /** After the command: what the server wrote about it. */
    public static function after(Server $server, string $name, int $until): void
    {
        $who = ['id' => null, 'xuid' => null, 'name' => $name];
        $row = null;
        for ($try = 0; $try < 4 && $row === null; $try++) {
            $try > 0 && usleep(300_000);
            try {
                $row = self::row($server, $who);
            } catch (Throwable) {
                break;
            }
        }
        $fresh = $row !== null && self::same('', time(), (string) ($row['created'] ?? ''));
        self::keep($server, ['id' => Names::id($row['uuid'] ?? null), 'name' => $name], $until, $fresh ? (string) $row['created'] : '');
    }

    /** @param  array{id: string|null, name: string|null}  $who */
    public static function forget(Server $server, array $who): void
    {
        DB::table('plrs_bans')->where('server_id', $server->id)->where(function ($query) use ($who): void {
            $query->where('name', mb_strtolower((string) ($who['name'] ?? $who['id'])));
            $who['id'] !== null && $query->orWhere('uuid', $who['id']);
        })->delete();
    }

    /**
     * Puts our ends to the bans of a server.
     *
     * @param  list<array<string, mixed>>  $people
     * @return list<array<string, mixed>>
     */
    public static function shown(Server $server, array $people): array
    {
        $rows = DB::table('plrs_bans')->where('server_id', $server->id)->get();
        foreach ($rows as $row) {
            foreach ($people as $n => $one) {
                if (is_array($one['ban']) && ($one['id'] !== null && $one['id'] === $row->uuid || mb_strtolower((string) $one['name']) === $row->name) && self::same($row->created, (int) $row->asked_at, $one['ban']['created'])) {
                    $people[$n]['ban']['expires'] = self::date((int) $row->until);
                }
            }
        }

        return $people;
    }

    /** Every minute. */
    public static function lift(): void
    {
        $until = microtime(true) + 45;
        foreach (DB::table('plrs_bans')->where('next_at', '<=', time())->orderBy('next_at')->limit(100)->get() as $row) {
            if (microtime(true) > $until) {
                return;
            }
            // Later and later, up to every 15 minutes, as long as the node is away. It is never given up.
            DB::table('plrs_bans')->where('id', $row->id)->update(['next_at' => time() + min(900, 60 * 2 ** min(4, (int) $row->tries)), 'tries' => min(1000, $row->tries + 1)]);
            try {
                $server = Server::query()->find($row->server_id);
                if ($server !== null && self::over($server, $row)) {
                    DB::table('plrs_bans')->where('id', $row->id)->delete();
                }
            } catch (Refused) {
                // Starting, stopping, or a damaged list: at another time.
            } catch (Throwable $problem) {
                (int) $row->tries === 0 && report($problem);
            }
        }
    }

    /** Whether there is nothing left to do. */
    private static function over(Server $server, object $row): bool
    {
        $who = ['id' => $row->uuid, 'xuid' => null, 'name' => $row->name];
        $ban = self::row($server, $who);
        if ($ban === null || ! self::same($row->created, (int) $row->asked_at, (string) ($ban['created'] ?? ''))) {
            return true;
        }
        $state = Daemon::server($server)->details()['state'] ?? 'offline';
        if ($state === 'running') {
            (new Console($server))->run((new Commands(false))->line('unban', (string) ($ban['name'] ?? $row->name)));
            if (self::row($server, $who) !== null) {
                return false;
            }
        } elseif ($state === 'offline') {
            $lists = new Lists($server, Game::of($server, true));
            $lists->change('unban', $who);
            if ($lists->started) {
                return false;
            }
        } else {
            return false;
        }
        People::forget($server);
        Activity::event('server:players.lifted')->anonymous()->subject($server)->property(['name' => (string) ($ban['name'] ?? $row->name)])->log();

        return true;
    }

    /** @param  array{id: string|null, xuid: string|null, name: string|null}  $who @return array<string, mixed>|null */
    private static function row(Server $server, array $who): ?array
    {
        $rows = Lists::rows((new Files($server))->read('/'.self::FILE, Lists::MOST)) ?? throw new Refused('broken', 409, self::FILE);
        $at = Lists::find($rows, $who) ?? Lists::find($rows, ['id' => null] + $who);

        return $at === null ? null : $rows[$at];
    }

    /** Whether the file speaks of the ban we made. When it was not seen then, the time has to fit. */
    private static function same(string $known, int $asked, string $created): bool
    {
        if ($known !== '') {
            return $known === $created;
        }
        $at = strtotime($created);

        return $at !== false && abs($at - $asked) <= 300;
    }

    public static function date(int $at): string
    {
        return gmdate('Y-m-d H:i:s', $at).' +0000';
    }
}
