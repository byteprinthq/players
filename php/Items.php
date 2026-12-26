<?php

declare(strict_types=1);

namespace Players;

/** One thing in an inventory, from the notation before and after Minecraft 1.20.5. */
final class Items
{
    /**
     * @param  mixed  $list  stacks with their place in "Slot"
     * @param  string|null  $in  the name of a box with places of its own, such as "enderchest"
     * @return list<array<string, mixed>>
     */
    public static function all(mixed $list, int $most = 200, ?string $in = null): array
    {
        $all = [];
        foreach (is_array($list) ? array_slice($list, 0, $most) : [] as $stack) {
            if (is_array($stack) && ($item = self::one($stack)) !== null) {
                $slot = (int) ($stack['Slot'] ?? -1);
                $all[] = $item + ['slot' => $slot] + (($at = $in === null ? Slot::at($slot) : "$in.$slot") === null ? [] : ['at' => $at]) + ['mark' => self::mark($stack)];
            }
        }

        return $all;
    }

    /**
     * A short sign for exactly this stack. The page sends it back, so that nothing else is taken away when somebody moved their things meanwhile.
     *
     * @param  array<string, mixed>  $stack
     */
    public static function mark(array $stack): string
    {
        $sorted = function (mixed $value) use (&$sorted): mixed {
            if (! is_array($value)) {
                // The console shows no colour signs, and numbers with a point a little shorter.
                return is_string($value) ? preg_replace('/\x{00A7}./u', '', $value) : (is_float($value) ? round($value, 3) : $value);
            }
            array_is_list($value) || ksort($value);

            return array_map($sorted, $value);
        };

        return substr(hash('sha256', serialize($sorted(array_diff_key($stack, ['Slot' => 1])))), 0, 16);
    }

    /** @return array<string, mixed>|null */
    public static function one(mixed $stack, bool $inside = true): ?array
    {
        $id = is_array($stack) ? ($stack['id'] ?? null) : null;
        if (! is_string($id) && ! is_int($id) || in_array($id, ['', 'minecraft:air', 0], true)) {
            return null;
        }
        $new = self::part($stack, 'components');
        $old = self::part($stack, 'tag');
        $count = (int) ($stack['count'] ?? $stack['Count'] ?? 1);
        if ($count < 1) {
            return null;
        }
        $enchantments = self::enchantments($new['minecraft:enchantments'] ?? $new['minecraft:stored_enchantments'] ?? $old['Enchantments'] ?? $old['StoredEnchantments'] ?? $old['ench'] ?? null);

        return array_filter([
            'id' => (string) $id,
            'name' => self::name($id),
            'count' => $count,
            'called' => self::text($new['minecraft:custom_name'] ?? self::part($old, 'display')['Name'] ?? null),
            'enchantments' => $enchantments,
            'damage' => (int) ($new['minecraft:damage'] ?? $old['Damage'] ?? 0),
            'inside' => $inside ? self::inside($new, $old) : [],
        ], fn (mixed $value): bool => $value !== null && $value !== [] && $value !== 0);
    }

    /** "minecraft:oak_log" is "Oak log". Things of mods say where they are from. Null: a number nobody here knows. */
    public static function name(string|int $id): ?string
    {
        if (is_int($id) || ctype_digit($id)) {
            return OldNames::ITEMS[(int) $id] ?? null;
        }
        [$from, $name] = str_contains($id, ':') ? explode(':', $id, 2) : ['minecraft', $id];
        $name = ucfirst(trim(strtr($name, ['_' => ' ', '/' => ' ', '.' => ' '])));

        return mb_substr($from === 'minecraft' ? $name : "$name ($from)", 0, 80);
    }

    /**
     * What lies in a box or a bundle.
     *
     * @param  array<mixed>  $new
     * @param  array<mixed>  $old
     * @return list<array<string, mixed>>
     */
    private static function inside(array $new, array $old): array
    {
        $stacks = match (true) {
            is_array($new['minecraft:container'] ?? null) => array_map(fn (mixed $one): mixed => is_array($one) ? ($one['item'] ?? null) : null, $new['minecraft:container']),
            is_array($new['minecraft:bundle_contents'] ?? null) => $new['minecraft:bundle_contents'],
            default => self::part($old, 'BlockEntityTag')['Items'] ?? $old['Items'] ?? [],
        };
        $all = [];
        foreach (is_array($stacks) ? array_slice(array_values($stacks), 0, 64) : [] as $stack) {
            if ($item = self::one($stack, false)) {
                $all[] = $item;
            }
        }

        return $all;
    }

    /** @return list<array{name: string|null, level: int, id: string}> */
    private static function enchantments(mixed $all): array
    {
        if (! is_array($all)) {
            return [];
        }
        // 1.20.5 to 1.21.4 kept them one step deeper.
        $all = is_array($all['levels'] ?? null) ? $all['levels'] : $all;
        $found = [];
        foreach (array_slice($all, 0, 40, true) as $id => $level) {
            if (is_array($level)) {
                [$id, $level] = [$level['id'] ?? '', $level['lvl'] ?? 1];
            }
            if ((is_string($id) || is_int($id)) && is_int($level) && $id !== '') {
                $found[] = ['name' => is_int($id) ? (OldNames::ENCHANTMENTS[$id] ?? null) : self::name($id), 'level' => $level, 'id' => (string) $id];
            }
        }

        return $found;
    }

    /** A name somebody gave: plain, as JSON text, or as the parts the game keeps since 1.21.5. */
    public static function text(mixed $text): ?string
    {
        if (is_string($text) && $text !== '' && in_array($text[0], ['{', '[', '"'], true)) {
            $text = json_decode($text, true, 32) ?? $text;
        }
        $plain = trim((string) preg_replace('/§.|[\p{Cc}]/u', '', self::flat($text)));

        return $plain === '' ? null : mb_substr($plain, 0, 100);
    }

    private static function flat(mixed $text, int $depth = 0): string
    {
        if (is_string($text) || is_int($text)) {
            return (string) $text;
        }
        if (! is_array($text) || $depth > 16) {
            return '';
        }
        $out = array_is_list($text) ? '' : self::flat($text['text'] ?? $text[''] ?? $text['translate'] ?? '', $depth + 1);
        foreach (array_slice(array_is_list($text) ? $text : (array) ($text['extra'] ?? []), 0, 50) as $part) {
            $out .= self::flat($part, $depth + 1);
        }

        return $out;
    }

    /**
     * @param  array<mixed>  $of
     * @return array<mixed>
     */
    private static function part(array $of, string $name): array
    {
        return is_array($of[$name] ?? null) ? $of[$name] : [];
    }
}
