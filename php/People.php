<?php

declare(strict_types=1);

namespace Players;

use Illuminate\Support\Facades\Cache;
use Pterodactyl\Models\Server;

/**
 * Everybody the files of a server know: its lists, the names it remembers and one file for each person who ever played.
 *
 * @phpstan-type Person array{id: string|null, xuid: string|null, name: string|null, seen: int|null, allowed: bool, op: int|null, ban: array<string, string>|null, played: bool}
 */
final class People
{
    private const int MOST = 10_000;

    /** @return array{people: list<Person>, cut: bool, problems: array<string, string>} problems: file => large, broken or unread */
    public static function of(Server $server, Game $game): array
    {
        $all = Cache::remember("players:$server->uuid:people", 20, fn (): array => (new self(new Files($server), $game))->gather("players:$server->uuid:name:"));

        return ['people' => Timed::shown($server, $all['people'])] + $all;
    }

    public static function forget(Server $server, bool $online = false): void
    {
        Cache::deleteMultiple(["players:$server->uuid:people", "players:$server->uuid:game", ...($online ? ["players:$server->uuid:online"] : [])]);
    }

    /** A name found in somebody's own file is remembered, because no list may hold it any more. Only for this server: its owner can write into its files what he likes. */
    public static function learn(Server $server, string $id, string $name): void
    {
        Cache::put("players:$server->uuid:name:$id", $name, 2_592_000);
    }

    /** @var array<string, Person> */
    private array $all = [];

    /** @var array<string, string> small name => key */
    private array $names = [];

    /** @var array<string, string> */
    private array $problems = [];

    private function __construct(private readonly Files $files, private readonly Game $game) {}

    /** @return array{people: list<Person>, cut: bool, problems: array<string, string>} */
    private function gather(string $learnt): array
    {
        $cut = false;
        if ($this->game->bedrock()) {
            foreach ($this->list('allowlist.json') as $row) {
                $this->add(null, $row['name'] ?? null, $row['xuid'] ?? null, ['allowed' => true]);
            }
            foreach ($this->list('permissions.json') as $row) {
                $this->add(null, null, $row['xuid'] ?? null, ['op' => ($row['permission'] ?? '') === 'operator' ? 1 : null]);
            }
        } else {
            // Only a help for names and never written here, so one bad row does not matter.
            foreach ($this->list('usercache.json', whole: false) as $row) {
                $this->add($row['uuid'] ?? null, $row['name'] ?? null);
            }
            foreach ($this->list('whitelist.json') as $row) {
                $this->add($row['uuid'] ?? null, $row['name'] ?? null, null, ['allowed' => true]);
            }
            foreach ($this->list('ops.json') as $row) {
                $this->add($row['uuid'] ?? null, $row['name'] ?? null, null, ['op' => max(0, min(4, (int) ($row['level'] ?? 4)))]);
            }
            foreach ($this->list('banned-players.json') as $row) {
                $ban = [];
                foreach (['reason', 'source', 'created', 'expires'] as $what) {
                    $ban[$what] = is_string($row[$what] ?? null) ? mb_substr($row[$what], 0, 300) : '';
                }
                // A ban with an end that has passed is none any more.
                $end = in_array($ban['expires'], ['', 'forever'], true) ? false : strtotime($ban['expires']);
                $this->add($row['uuid'] ?? null, $row['name'] ?? null, null, $end !== false && $end < time() ? [] : ['ban' => $ban]);
            }
            $cut = $this->played();
        }
        foreach (array_chunk(array_keys(array_filter($this->all, fn (array $one): bool => $one['name'] === null && $one['id'] !== null)), 500) as $keys) {
            foreach (Cache::many(array_map(fn (string $key): string => $learnt.$this->all[$key]['id'], $keys)) as $key => $name) {
                if (is_string($name)) {
                    $this->all[substr($key, strlen($learnt))]['name'] = $name;
                }
            }
        }

        return ['people' => array_values($this->all), 'cut' => $cut, 'problems' => $this->problems];
    }

    /** Each person who ever joined has a file; it is written when they leave, so its date is when they were last seen. */
    private function played(): bool
    {
        $files = [];
        $cut = false;
        foreach ($this->game->folders('data') as $folder) {
            $found = $this->files->in($folder);
            $cut = $cut || $found === null;
            foreach ($found ?? [] as $name => $file) {
                $id = str_ends_with((string) $name, '.dat') ? substr((string) $name, 0, -4) : '';
                if (Names::isId($id) && $file['size'] > 0) {
                    $files[$id] = max($files[$id] ?? 0, $file['changed']);
                }
            }
        }
        arsort($files);
        foreach (array_slice($files, 0, self::MOST, true) as $id => $seen) {
            $this->add($id, null, null, ['seen' => $seen, 'played' => true]);
        }

        return $cut || count($files) > self::MOST;
    }

    /**
     * One file that cannot be read takes only its own rows with it.
     *
     * @param  bool  $whole  whether one bad row spoils the file
     * @return list<array<string, mixed>>
     */
    private function list(string $file, bool $whole = true): array
    {
        try {
            $text = $this->files->read("/$file", Lists::MOST);
        } catch (Refused $problem) {
            $this->problems[$file] = $problem->getMessage();

            return [];
        }
        $rows = Lists::rows($text);
        if ($rows === null && ! $whole && is_array($all = json_decode((string) $text, true, 32))) {
            $rows = array_values(array_filter($all, is_array(...)));
        }
        if ($rows === null) {
            $this->problems[$file] = 'broken';
        }

        return array_slice($rows ?? [], 0, self::MOST);
    }

    /** @param  array<string, mixed>  $facts */
    private function add(mixed $id, mixed $name, mixed $xuid = null, array $facts = []): void
    {
        $id = Names::id($id);
        $name = is_string($name) && Names::fits($name, $this->game->bedrock()) ? $name : null;
        $xuid = is_scalar($xuid) && preg_match('/^\d{1,20}$/D', (string) $xuid) === 1 ? (string) $xuid : null;
        $small = $name === null ? '' : mb_strtolower($name);
        $key = $id ?? $xuid ?? $this->names[$small] ?? ($name === null ? null : "name:$small");
        if ($key === null) {
            return;
        }
        $key = (string) $key;
        $this->all[$key] ??= ['id' => $id, 'xuid' => $xuid, 'name' => null, 'seen' => null, 'allowed' => false, 'op' => null, 'ban' => null, 'played' => false];
        if ($name !== null) {
            $this->all[$key]['name'] ??= $name;
            $this->names[$small] ??= $key;
        }
        $this->all[$key] = array_filter($facts, fn (mixed $value): bool => $value !== null) + $this->all[$key];
    }
}
