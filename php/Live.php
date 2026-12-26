<?php

declare(strict_types=1);

namespace Players;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Pterodactyl\Exceptions\Http\Connection\DaemonConnectionException;
use Pterodactyl\Models\Server;
use RuntimeException;

/**
 * How somebody is right now, asked with "data get entity", which changes nothing. Minecraft 1.13 and newer; the page falls back to the saved file.
 * Everybody who may see the page can ask, so the console hears little of it: one question at a time for a server, only about people who are on, and
 * so many a minute for all together. Nobody waits in a line for it.
 */
final class Live
{
    /** Questions a minute for one server, whoever asks. */
    public const int MOST = 60;

    /**
     * @return array{at: int, body: array<string, mixed>}|string the state, or why it is not known: off, old, away, slow, node, left, cut, often, busy,
     *                                                           offline, or asking when somebody else is just being asked about
     */
    public static function of(Server $server, Game $game, string $name, bool $items, bool $fresh = false): array|string
    {
        if (! Rules::get('live')) {
            return 'off';
        }
        if ($game->bedrock()) {
            return 'old';
        }
        // Names have a place of their own: somebody may be called Turn or Silent.
        $control = "players:$server->uuid:live:control";
        $key = self::key($server, $items ? 'items' : 'state', $name);
        $known = function () use ($server, $control, $key, $name, $fresh): array|string|null {
            // A game that hangs does not hold up everybody again, not even those who press for it.
            $silent = Cache::get("$control:silent");
            if (is_array($silent) && (! $fresh || $silent['at'] > microtime(true) - 4)) {
                return $silent['why'];
            }
            $last = Cache::get($key);
            // Whoever wants it anew gets what was asked for within the last second, but never from before something was done to the person.
            $since = max($fresh ? microtime(true) - 1 : 0, (float) Cache::get(self::key($server, 'changed', $name)));

            return is_array($last) && $last['asked'] >= $since ? $last['state'] : null;
        };
        if (($state = $known()) !== null) {
            return $state;
        }
        $people = Online::known($server);
        if ($people !== null && self::spelled($people, $name) === null) {
            return 'away';
        }
        $turn = Cache::lock("$control:turn", 60);
        if (! $turn->get()) {
            return 'asking';
        }
        try {
            if (($state = $known()) !== null) {
                return $state;
            }
            $spelled = self::spelled($people ?? Online::of($server, $game, 'running'), $name);
            if ($spelled === null) {
                return 'away';
            }
            if (RateLimiter::tooManyAttempts("$control:minute", self::MOST)) {
                return 'often';
            }
            RateLimiter::hit("$control:minute");
            $asked = microtime(true);
            $state = self::ask($server, $game, $spelled, $items);
            if (in_array($state, ['slow', 'node', 'busy'], true)) {
                Cache::put("$control:silent", ['why' => $state, 'at' => microtime(true)], 10);
            } else {
                Cache::put($key, ['asked' => $asked, 'state' => $state], 5);
            }

            return $state;
        } finally {
            $turn->release();
        }
    }

    /** Something was done to somebody: what was known before is not shown again. */
    public static function forget(Server $server, string $name): void
    {
        Cache::put(self::key($server, 'changed', $name), microtime(true), 60);
    }

    private static function key(Server $server, string $kind, string $name): string
    {
        return "players:$server->uuid:live:who:$kind:".mb_strtolower($name);
    }

    /** The name as the game writes it, when somebody of that name is on. @param  array{people: list<array{name: string, ...}>, ...}  $online */
    private static function spelled(array $online, string $name): ?string
    {
        foreach ($online['people'] as $one) {
            if (strcasecmp($one['name'], $name) === 0) {
                return $one['name'];
            }
        }

        return null;
    }

    /** @return array{at: int, body: array<string, mixed>}|string */
    private static function ask(Server $server, Game $game, string $name, bool $items): array|string
    {
        try {
            $start = $game->start($server);
            if ($start['version'] < 1519) {
                return 'old';
            }
            $paths = self::paths($start['version'], $items, $start['fly']);
            $commands = new Commands(false, true, $start['version'], $game->plugins);
            $said = (new Talk($server, $start['version']))->say(array_map(fn (string $path): string => $commands->own("data get entity $name $path"), array_keys($paths)));
            if ($said === null) {
                return 'slow';
            }
            if (Answers::left($said)) {
                return 'left';
            }

            return ['at' => time(), 'body' => Body::of(self::tags($said, $name, $paths))];
        } catch (Refused $problem) {
            return $problem->getMessage();
        } catch (DaemonConnectionException) {
            return 'node';
        } catch (RuntimeException) {
            return 'cut';
        }
    }

    /** What is asked for, and what kind of value each answer has to be. @return array<string, string> */
    private static function paths(int $version, bool $items, bool $fly): array
    {
        return ['Pos' => 'array', 'Health' => 'double', 'foodLevel' => 'integer', 'Dimension' => 'world', 'XpLevel' => 'integer', 'XpP' => 'double', 'playerGameType' => 'integer']
            + ($version >= 3105 ? ['LastDeathLocation' => 'array'] : [])
            + ($version >= 3578 ? ['active_effects' => 'array'] : ['ActiveEffects' => 'array'])
            + ($fly ? ['abilities' => 'array'] : [])
            + ($items ? ['Inventory' => 'array', 'EnderItems' => 'array'] + ($version >= 4325 ? ['equipment' => 'array'] : []) : []);
    }

    /**
     * The answers do not repeat the question, so they count only when all are there, in their order and each of its kind.
     *
     * @param  list<string>  $said
     * @param  array<string, string>  $paths
     * @return array<string, mixed>
     */
    public static function tags(array $said, string $name, array $paths): array
    {
        $answers = Answers::values($said);
        if (count($answers) !== count($paths)) {
            throw new RuntimeException('Not all answers are there.');
        }
        $tags = [];
        foreach (array_keys($paths) as $n => $path) {
            $value = Answers::value($answers[$n], $name);
            if ($value === null) {
                if (! str_ends_with($answers[$n], " $path")) {
                    throw new RuntimeException('An answer to something else.');
                }

                continue;
            }
            if ($paths[$path] === 'world' ? ! is_string($value) && ! is_int($value) : gettype($value) !== $paths[$path]) {
                throw new RuntimeException('An answer to something else.');
            }
            $tags[$path] = $value;
        }

        return $tags;
    }
}
