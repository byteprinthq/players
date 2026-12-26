<?php

declare(strict_types=1);

namespace Players;

/** What the game keeps about a person: <id>.dat and the statistics, <id>.json. */
final class Body
{
    /** Only these are unpacked. The rest (recipes, plugins, mods) can be large. */
    private const array WANTED = ['Pos' => true, 'Dimension' => true, 'Health' => true, 'foodLevel' => true, 'XpLevel' => true, 'XpP' => true, 'playerGameType' => true, 'Inventory' => true,
        'equipment' => true, 'EnderItems' => true, 'attributes' => true, 'Attributes' => true, 'LastDeathLocation' => true, 'DataVersion' => true,
        'active_effects' => true, 'ActiveEffects' => true, 'abilities' => ['mayfly' => true],
        'bukkit' => ['lastKnownName' => true, 'firstPlayed' => true, 'lastPlayed' => true], 'Paper' => ['LastSeen' => true, 'LastLogin' => true]];

    /** So many entries of a list of the statistics go to the page. */
    private const int LISTED = 400;

    private const array WORN = [103 => 'head', 102 => 'chest', 101 => 'legs', 100 => 'feet', -106 => 'offhand'];

    /** @return array<string, mixed> */
    public static function read(string $file): array
    {
        return self::of(self::tags($file));
    }

    /** @return array<string, mixed> the game's own data, only what is wanted here */
    public static function tags(string $file): array
    {
        return Nbt::read($file, self::WANTED);
    }

    /**
     * @param  array<string, mixed>  $tags  from the file, or from the console, which says the same
     * @return array<string, mixed>
     */
    public static function of(array $tags): array
    {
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
            'bar' => is_float($tags['XpP'] ?? null) ? max(0, min(1, round($tags['XpP'], 3))) : null,
            'safe' => self::safe($tags),
            'flies' => isset($tags['abilities']['mayfly']) ? $tags['abilities']['mayfly'] === 1 : null,
            'mode' => is_int($mode) ? (Commands::MODES[$mode] ?? null) : null,
            'place' => self::place($tags['Dimension'] ?? 0, $tags['Pos'] ?? null),
            'died' => is_array($tags['LastDeathLocation'] ?? null) ? self::place($tags['LastDeathLocation']['dimension'] ?? 0, $tags['LastDeathLocation']['pos'] ?? null) : null,
            'worn' => $worn,
            'hotbar' => $hotbar,
            'pack' => $pack,
            'ender' => Items::all($tags['EnderItems'] ?? [], in: 'enderchest'),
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
            if (in_array($place, self::WORN, true) && is_array($stack) && ($item = Items::one($stack))) {
                $worn[$place] = $item + ['at' => $place === 'offhand' ? 'weapon.offhand' : "armor.$place", 'mark' => Items::mark($stack)];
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

    /** Resistance of the fifth level or higher: no damage it applies to gets through. @param  array<string, mixed>  $tags */
    private static function safe(array $tags): bool
    {
        return array_any((array) ($tags['active_effects'] ?? $tags['ActiveEffects'] ?? []), fn (mixed $one): bool => is_array($one)
            && in_array($one['id'] ?? $one['Id'] ?? null, ['minecraft:resistance', 11], true) && ($one['amplifier'] ?? $one['Amplifier'] ?? 0) >= 4);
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
        $ways = [];
        foreach ($custom + array_filter($all, fn (string|int $name): bool => str_starts_with((string) $name, 'stat.'), ARRAY_FILTER_USE_KEY) as $name => $far) {
            // "minecraft:walk_one_cm", before 1.13 "stat.walkOneCm"
            if (is_int($far) && $far >= 100 && preg_match('/^(?:minecraft:|stat\.)(\w+?)_?one_?cm$/Di', (string) $name, $part) === 1) {
                $ways[] = ['id' => strtolower((string) preg_replace('/(?<=[a-z])(?=[A-Z])/', '_', $part[1])), 'count' => intdiv($far, 100)];
            }
        }
        usort($ways, fn (array $a, array $b): int => $b['count'] <=> $a['count']);
        $lists = ['used' => ['minecraft:used', 'useItem'], 'killed' => ['minecraft:killed', 'killEntity']];
        foreach ($lists as $list => [$now, $before]) {
            $found = is_array($new[$now] ?? null) ? array_filter($new[$now], is_int(...)) : [];
            foreach ($new === [] ? $all : [] as $name => $count) {
                if (is_string($name) && is_int($count) && preg_match("/^stat\.$before\.(\w+)(?:\.(\w+))?$/D", $name, $part)) {
                    $found[isset($part[2]) ? "$part[1]:$part[2]" : $part[1]] = $count;
                }
            }
            arsort($found);
            $lists[$list] = self::counted($found);
        }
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
            'ways' => $ways, 'broken' => self::counted($mined), 'used' => $lists['used'], 'killed' => $lists['killed'],
        ];
    }

    /** @param  array<string|int, int>  $all  the most first @return list<array{id: string, name: string|null, count: int}> */
    private static function counted(array $all): array
    {
        $all = array_filter($all, fn (int $count): bool => $count > 0);

        return array_map(fn (string|int $id, int $count): array => ['id' => (string) $id, 'name' => Items::name($id), 'count' => $count], array_keys(array_slice($all, 0, self::LISTED, true)), array_slice(array_values($all), 0, self::LISTED));
    }
}
