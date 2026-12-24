<?php

declare(strict_types=1);

namespace Players;

use Illuminate\Support\Facades\Cache;
use Pterodactyl\Facades\Daemon;
use Pterodactyl\Models\Server;

/**
 * Changes the lists of a server in its files, only while it is off: a running server keeps them in its memory and would write over it.
 * Rows and fields we do not know stay as they are, and a file that cannot be read is never written.
 */
final class Lists
{
    public const int MOST = 4_000_000;

    /** Whether the server was started while a file was written. It may have read the old one. */
    public bool $started = false;

    /** What the last ban has as its date in the file. */
    public string $created = '';

    private readonly Files $files;

    public function __construct(private readonly Server $server, private readonly Game $game)
    {
        $this->files = new Files($server);
    }

    /**
     * @param  array{id: string|null, xuid: string|null, name: string|null}  $who
     * @param  int|null  $until  when a ban ends; null: never
     */
    public function change(string $action, array $who, string $reason = '', ?int $level = null, ?int $until = null): void
    {
        $bedrock = $this->game->bedrock();
        $named = $who['name'] !== null ? ['name' => $who['name']] : [];
        match ($action) {
            'allow' => $this->put($bedrock ? 'allowlist.json' : 'whitelist.json', $who, $bedrock
                ? ['ignoresPlayerLimit' => false, 'name' => $who['name'] ?? throw new Refused('name', 422)] + ($who['xuid'] !== null ? ['xuid' => $who['xuid']] : [])
                : ['uuid' => $this->id($who)] + $named),
            'disallow' => $this->drop($bedrock ? 'allowlist.json' : 'whitelist.json', $who),
            'op' => $bedrock
                ? $this->put('permissions.json', $who, ['permission' => 'operator', 'xuid' => $who['xuid'] ?? throw new Refused('xuid')])
                : $this->put('ops.json', $who, ['uuid' => $this->id($who)] + $named + ['level' => $level ?? $this->game->level(), 'bypassesPlayerLimit' => false], keep: ['bypassesPlayerLimit']),
            'deop' => $this->drop($bedrock ? 'permissions.json' : 'ops.json', $who),
            'ban' => $bedrock ? throw new Refused('bedrock', 422) : $this->put('banned-players.json', $who, ['uuid' => $this->id($who)] + $named
                + ['created' => $this->created = Timed::date(time()), 'source' => 'Panel', 'expires' => $until === null ? 'forever' : Timed::date($until), 'reason' => $reason === '' ? 'Banned by an operator.' : $reason]),
            'unban' => $bedrock ? throw new Refused('bedrock', 422) : $this->drop('banned-players.json', $who),
            default => throw new Refused('input', 422),
        };
    }

    public function allowlist(bool $on): void
    {
        $this->edit('server.properties', function (?string $old) use ($on): string {
            $old ?? throw new Refused('no_file', 409, 'server.properties');
            Game::damaged($old) && throw new Refused('broken', 409, 'server.properties');

            return Game::set($old, $this->game->allowlistKey(), $on ? 'true' : 'false');
        });
    }

    /** @return list<array<string, mixed>>|null null: this is not a list */
    public static function rows(?string $json): ?array
    {
        if (trim((string) $json) === '') {
            return [];
        }
        $rows = json_decode((string) $json, true, 32);

        return is_array($rows) && array_is_list($rows) && array_all($rows, fn (mixed $row): bool => is_array($row)) ? $rows : null;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  array{id: string|null, xuid: string|null, name: string|null}  $who
     */
    public static function find(array $rows, array $who): ?int
    {
        foreach (['uuid' => $who['id'], 'xuid' => $who['xuid'], 'name' => $who['name']] as $field => $value) {
            foreach ($value === null ? [] : $rows as $n => $row) {
                $there = is_scalar($row[$field] ?? null) ? (string) $row[$field] : '';
                // Two different ids with the same name are two people.
                if (mb_strtolower($there) === mb_strtolower($value) && ! ($field === 'name' && $who['id'] !== null && isset($row['uuid']))) {
                    return $n;
                }
            }
        }

        return null;
    }

    /**
     * @param  array{id: string|null, xuid: string|null, name: string|null}  $who
     * @param  array<string, mixed>  $row
     * @param  list<string>  $keep  fields that stay as they were
     */
    private function put(string $file, array $who, array $row, array $keep = []): void
    {
        $this->rewrite($file, function (array $rows) use ($who, $row, $keep): array {
            $at = self::find($rows, $who);
            if ($at === null) {
                return [...$rows, $row];
            }
            $rows[$at] = array_diff_key($row, array_intersect_key(array_flip($keep), $rows[$at])) + $rows[$at];

            return $rows;
        });
    }

    /** @param  array{id: string|null, xuid: string|null, name: string|null}  $who */
    private function drop(string $file, array $who): void
    {
        $this->rewrite($file, function (array $rows) use ($who): array {
            while (($at = self::find($rows, $who)) !== null) {
                array_splice($rows, $at, 1);
            }

            return $rows;
        });
    }

    /** @param  callable(list<array<string, mixed>>): list<array<string, mixed>>  $change */
    private function rewrite(string $file, callable $change): void
    {
        $this->edit($file, function (?string $old) use ($file, $change): string {
            $rows = self::rows($old) ?? throw new Refused('broken', 409, $file);

            return json_encode($change($rows), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR);
        });
    }

    /**
     * The server may start at any moment, and nothing can hold it back. So its state is asked right before the write and again after it.
     *
     * @param  callable(string|null): string  $change
     */
    private function edit(string $file, callable $change): void
    {
        Cache::lock("players:{$this->server->uuid}:write", 60)->block(15, function () use ($file, $change): void {
            $this->files->forget();
            $old = $this->files->read("/$file", $file === 'server.properties' ? Game::MOST : self::MOST);
            $new = $change($old);
            if ($new === $old) {
                return;
            }
            if (! $this->off()) {
                throw new Refused('between');
            }
            // Once it runs the file is the server's: old contents are not put back over what it wrote.
            $this->files->replace("/$file", $new, $old, function (): void {
                // Running by now, it holds the lists in memory and would write over ours. The next press goes by the console.
                if (! $this->off()) {
                    throw new Refused('started', 409);
                }
            });
            $this->started = ! $this->off();
        });
    }

    private function off(): bool
    {
        return (Daemon::server($this->server)->details()['state'] ?? 'offline') === 'offline';
    }

    /** @param  array{id: string|null}  $who */
    private function id(array $who): string
    {
        return $who['id'] ?? throw new Refused('id_unknown');
    }

    /**
     * The id somebody has or will have on this server.
     *
     * @return array{id: string, name: string}
     */
    public function lookup(string $name): array
    {
        if (str_starts_with($name, '.')) {
            throw new Refused('floodgate');
        }
        // Whether ids come from Mojang stands in this file. A guess would let in, or ban, the wrong person.
        if ($this->game->problem !== null) {
            throw new Refused($this->game->problem, 409, 'server.properties');
        }
        if (! $this->game->online() && ! $this->behindProxy()) {
            return ['id' => Names::offlineId($name), 'name' => $name];
        }
        try {
            return Mojang::person($name) ?? throw new Refused('nobody', 404, $name);
        } catch (Refused $problem) {
            throw $problem->getMessage() === 'mojang_off' ? new Refused('id_unknown') : $problem;
        }
    }

    /** Behind a proxy the server itself does not ask Mojang, but the proxy does, and the ids are the real ones. */
    private function behindProxy(): bool
    {
        $paper = (string) $this->files->read('/config/paper-global.yml', 500_000);
        $spigot = (string) $this->files->read('/spigot.yml', 500_000);

        return preg_match('/^\s*velocity:\s*\n(?:\s+(?!enabled)[\w-]+:.*\n)*\s+enabled:\s*true/m', $paper) === 1 || preg_match('/^\s*bungeecord:\s*true/m', $spigot) === 1;
    }
}
