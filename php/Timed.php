<?php

declare(strict_types=1);

namespace Players;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Players\Others\Games;
use Pterodactyl\Exceptions\Http\Connection\DaemonConnectionException;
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

    /** So many of each kind are looked at in one go. */
    private const int MOST = 2000;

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

    /** Whether a ban of any game is over and has to be lifted. */
    public static function waits(): bool
    {
        return rescue(fn (): bool => DB::selectOne('select exists(select 1 from plrs_bans where next_at <= ?) or exists(select 1 from plrs_log where lift_at <= ?) as waits', [time(), time()])->waits == 1, false, false);
    }

    /**
     * What is over now, of all games: those that wait for the first time before those that failed already, so that a node that is away never
     * stands in front of the others. Whatever is not reached within the time is still there a minute later.
     */
    public static function run(int $seconds = 30): void
    {
        $end = microtime(true) + $seconds;
        $due = [];
        foreach (['plrs_bans' => 'next_at', 'plrs_log' => 'lift_at'] as $table => $column) {
            foreach (DB::table($table)->where($column, '<=', time())->orderByRaw('tries > 0')->orderBy($column)->orderBy('id')->limit(self::MOST)->get() as $row) {
                $due[] = [$table, $column, $row];
            }
        }
        usort($due, fn (array $a, array $b): int => [$a[2]->tries > 0, $a[2]->{$a[1]}] <=> [$b[2]->tries > 0, $b[2]->{$b[1]}]);
        $silent = $spent = [];
        foreach ($due as [$table, $column, $row]) {
            $start = microtime(true);
            if ($start >= $end) {
                return;
            }
            $server = Server::query()->find($row->server_id);
            $node = (int) $server?->node_id;
            // One node may not use up the time of all: the rest of its bans comes in the next minute.
            if (($spent[$node] ?? 0) > $seconds / 3) {
                continue;
            }
            // Later and later, up to every 15 minutes, as long as it does not work. It is never given up. Written before the work and only by
            // whoever finds it as it was: neither a worker that dies nor a second one does it twice.
            $later = time() + min(900, 60 * 2 ** min(4, (int) $row->tries));
            $mine = DB::table($table)->where('id', $row->id)->where($column, $row->{$column})->update([$column => $later, 'tries' => min(1000, $row->tries + 1)]);
            if ($mine === 0 || $server === null || isset($silent[$node])) {
                continue;
            }
            // More time for what did not get done in the time before.
            Files::$until = min($end, $start + 10 * min(3, 1 + $row->tries));
            try {
                if ($table === 'plrs_log') {
                    Games::lift($server, $row);
                } elseif (self::over($server, $row)) {
                    DB::table('plrs_bans')->where('id', $row->id)->delete();
                }
            } catch (Refused) {
                // Starting, stopping, too slow, or a damaged list: at another time.
            } catch (DaemonConnectionException $problem) {
                // No answer at all: its other bans do not wait for the same silence again.
                if ($problem->getPrevious() instanceof ConnectionException) {
                    $silent[$node] = true;
                }
                (int) $row->tries === 0 && report($problem);
            } catch (Throwable $problem) {
                (int) $row->tries === 0 && report($problem);
            } finally {
                Files::$until = null;
                $spent[$node] = ($spent[$node] ?? 0) + microtime(true) - $start;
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
