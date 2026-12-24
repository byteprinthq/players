<?php

declare(strict_types=1);

namespace Players;

/** What the game keeps about a person: <id>.dat and the statistics, <id>.json. */
final class Body
{
    /** Only these are unpacked. The rest (recipes, plugins, mods) can be large. */
    private const array WANTED = ['Pos' => true, 'Dimension' => true, 'Health' => true, 'foodLevel' => true, 'XpLevel' => true, 'playerGameType' => true, 'Inventory' => true,
        'equipment' => true, 'EnderItems' => true, 'attributes' => true, 'Attributes' => true, 'LastDeathLocation' => true, 'DataVersion' => true,
        'bukkit' => ['lastKnownName' => true, 'firstPlayed' => true, 'lastPlayed' => true], 'Paper' => ['LastSeen' => true, 'LastLogin' => true]];

    private const array WORN = [103 => 'head', 102 => 'chest', 101 => 'legs', 100 => 'feet', -106 => 'offhand'];

    /** @return array<string, mixed> */
    public static function read(string $file): array
    {
        $tags = Nbt::read($file, self::WANTED);
        $bukkit = is_array($tags['bukkit'] ?? null) ? $tags['bukkit'] : [];
        $paper = is_array($tags['Paper'] ?? null) ? $tags['Paper'] : [];
        [$worn, $hotbar, $pack] = self::carried($tags);
        $name = $bukkit['lastKnownName'] ?? null;
        $mode = $tags['playerGameType'] ?? null;

        return [
            'name' => is_string($name) && Names::java($name) ? $name : null,
            'first' => self::moment($bukkit['firstPlayed'] ?? null),
            'last' => self::moment($paper['LastSeen'] ?? $bukkit['lastPlayed'] ?? null),
            'version' => is_int($tags['DataVersion'] ?? null) ? $tags['DataVersion'] : null,
            'health' => is_float($tags['Health'] ?? null) ? round($tags['Health'], 1) : (is_int($tags['Health'] ?? null) ? $tags['Health'] : null),
            'health_most' => self::mostHealth($tags),
            'food' => is_int($tags['foodLevel'] ?? null) ? $tags['foodLevel'] : null,
            'level' => is_int($tags['XpLevel'] ?? null) ? $tags['XpLevel'] : null,
            'mode' => is_int($mode) ? (Commands::MODES[$mode] ?? null) : null,
            'place' => self::place($tags['Dimension'] ?? 0, $tags['Pos'] ?? null),
            'died' => is_array($tags['LastDeathLocation'] ?? null) ? self::place($tags['LastDeathLocation']['dimension'] ?? 0, $tags['LastDeathLocation']['pos'] ?? null) : null,
            'worn' => $worn,
            'hotbar' => $hotbar,
            'pack' => $pack,
            'ender' => Items::all($tags['EnderItems'] ?? []),
        ];
    }

    /**
     * Until 1.21.4 what is worn has numbers of its own among the rest, since then it stands in "equipment".
     *
     * @param  array<string, mixed>  $tags
     * @return array{list<array<string, mixed>>, list<array<string, mixed>>, list<array<string, mixed>>}
     */
    private static function carried(array $tags): array
    {
        $worn = $hotbar = $pack = [];
        foreach (Items::all($tags['Inventory'] ?? []) as $item) {
            $slot = $item['slot'];
            if (isset(self::WORN[$slot])) {
                $worn[self::WORN[$slot]] = $item;
            } elseif ($slot >= 0 && $slot < 9) {
                $hotbar[] = $item;
            } else {
                $pack[] = $item;
            }
        }
        foreach (is_array($tags['equipment'] ?? null) ? $tags['equipment'] : [] as $place => $stack) {
            if (in_array($place, self::WORN, true) && ($item = Items::one($stack))) {
                $worn[$place] = $item;
            }
        }
        $sorted = [];
        foreach (self::WORN as $place) {
            if (isset($worn[$place])) {
                $sorted[] = ['on' => $place] + $worn[$place];
            }
        }
        $by = fn (array $a, array $b): int => $a['slot'] <=> $b['slot'];
        usort($hotbar, $by);
        usort($pack, $by);

        return [$sorted, $hotbar, $pack];
    }

    /** @param  array<string, mixed>  $tags */
    private static function mostHealth(array $tags): float|int
    {
        foreach ((array) ($tags['attributes'] ?? $tags['Attributes'] ?? []) as $one) {
            $name = is_array($one) ? ($one['id'] ?? $one['Name'] ?? '') : '';
            if (is_string($name) && preg_match('/^(minecraft:)?(generic\.)?max_?health$/i', $name) === 1 && is_numeric($one['base'] ?? $one['Base'] ?? null)) {
                return round((float) ($one['base'] ?? $one['Base']), 1);
            }
        }

        return 20;
    }

    /** @return array{world: string, x: int, y: int, z: int}|null */
    private static function place(mixed $world, mixed $pos): ?array
    {
        if (! is_array($pos) || count($pos) !== 3 || ! array_all($pos, fn (mixed $one): bool => is_float($one) || is_int($one))) {
            return null;
        }
        $world = match (true) {
            is_string($world) => $world,
            $world === -1 => 'minecraft:the_nether',
            $world === 1 => 'minecraft:the_end',
            $world === 0 => 'minecraft:overworld',
            default => (string) json_encode($world),
        };

        return ['world' => mb_substr($world, 0, 100), ...array_combine(['x', 'y', 'z'], array_map(fn (float|int $one): int => (int) floor(max(-3.2e7, min(3.2e7, $one))), array_values($pos)))];
    }

    /** Milliseconds since 1970, as the server software writes them. */
    private static function moment(mixed $time): ?int
    {
        return is_int($time) && $time > 0 && $time < 32_503_680_000_000 ? intdiv($time, 1000) : null;
    }

    /** @return array<string, mixed>|null */
    public static function statistics(string $json): ?array
    {
        $all = json_decode($json, true, 16);
        if (! is_array($all)) {
            return null;
        }
        $new = is_array($all['stats'] ?? null) ? $all['stats'] : [];
        $custom = is_array($new['minecraft:custom'] ?? null) ? $new['minecraft:custom'] : [];
        $read = function (string ...$names) use ($custom, $all): ?int {
            foreach ($names as $name) {
                $value = str_starts_with($name, 'stat.') ? ($all[$name] ?? null) : ($custom["minecraft:$name"] ?? null);
                if (is_int($value) && $value >= 0) {
                    return $value;
                }
            }

            return null;
        };
        $way = 0;
        foreach (['walk', 'sprint', 'crouch', 'swim', 'walk_on_water', 'walk_under_water'] as $kind) {
            $way += $read("{$kind}_one_cm", 'stat.'.lcfirst(str_replace('_', '', ucwords($kind, '_'))).'OneCm') ?? 0;
        }
        $mined = is_array($new['minecraft:mined'] ?? null) ? array_filter($new['minecraft:mined'], is_int(...)) : [];
        foreach ($new === [] ? $all : [] as $name => $count) {
            if (is_string($name) && is_int($count) && preg_match('/^stat\.mineBlock\.(\w+)\.(\w+)$/D', $name, $part)) {
                $mined["$part[1]:$part[2]"] = $count;
            }
        }
        arsort($mined);
        $played = $read('play_time', 'play_one_minute', 'stat.playOneMinute');

        return [
            // The game counts in ticks, 20 to a second, whatever the old name said.
            'played' => $played === null ? null : intdiv($played, 20),
            'deaths' => $read('deaths', 'stat.deaths') ?? 0,
            'monsters' => $read('mob_kills', 'stat.mobKills') ?? 0,
            'people' => $read('player_kills', 'stat.playerKills') ?? 0,
            'jumps' => $read('jump', 'stat.jump') ?? 0,
            'metres' => intdiv($way, 100),
            'mined' => array_sum($mined),
            'most_mined' => array_map(fn (string|int $id, int $count): array => ['name' => Items::name($id), 'count' => $count], array_keys(array_slice($mined, 0, 5, true)), array_slice(array_values($mined), 0, 5)),
        ];
    }
}
