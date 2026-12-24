<?php

declare(strict_types=1);

/** A small writer for the game's files, only for tests. Values say what they are: new Tag(3, 20) is an Int. */
final class Tag
{
    public function __construct(public int $kind, public mixed $value, public int $of = 10) {}
}

function b(int $n): Tag { return new Tag(1, $n); }
function s(int $n): Tag { return new Tag(2, $n); }
function i(int $n): Tag { return new Tag(3, $n); }
function l(int $n): Tag { return new Tag(4, $n); }
function f(float $n): Tag { return new Tag(5, $n); }
function d(float $n): Tag { return new Tag(6, $n); }
function t(string $text): Tag { return new Tag(8, $text); }
/** @param list<Tag> $all */
function many(array $all, ?int $of = null): Tag { return new Tag(9, $all, $of ?? ($all[0]->kind ?? 0)); }
/** @param array<string, Tag> $all */
function c(array $all): Tag { return new Tag(10, $all); }
function ints(int ...$all): Tag { return new Tag(11, $all); }

function java(string $text): string
{
    $out = '';
    foreach (mb_str_split($text) as $sign) {
        $code = mb_ord($sign);
        if ($code === 0) {
            $out .= "\xC0\x80";
        } elseif ($code > 0xFFFF) {
            foreach ([0xD800 + (($code - 0x10000) >> 10), 0xDC00 + (($code - 0x10000) & 0x3FF)] as $half) {
                $out .= chr(0xE0 | $half >> 12).chr(0x80 | $half >> 6 & 0x3F).chr(0x80 | $half & 0x3F);
            }
        } else {
            $out .= $sign;
        }
    }

    return pack('n', strlen($out)).$out;
}

function payload(Tag $tag): string
{
    $v = $tag->value;

    return match ($tag->kind) {
        1 => chr($v & 255), 2 => pack('n', $v & 0xFFFF), 3 => pack('N', $v & 0xFFFFFFFF), 4 => pack('J', $v), 5 => pack('G', $v), 6 => pack('E', $v),
        7 => pack('N', strlen($v)).$v, 8 => java($v),
        9 => chr($tag->of).pack('N', count($v)).implode('', array_map(payload(...), $v)),
        10 => implode('', array_map(fn (string|int $name, Tag $one): string => chr($one->kind).java((string) $name).payload($one), array_keys($v), $v))."\0",
        11 => pack('N', count($v)).implode('', array_map(fn (int $n): string => pack('N', $n & 0xFFFFFFFF), $v)),
        12 => pack('N', count($v)).implode('', array_map(fn (int $n): string => pack('J', $n), $v)),
    };
}

/** @param array<string, Tag> $tags */
function nbt(array $tags, bool $pack = true): string
{
    $raw = "\x0a".java('').payload(c($tags));

    return $pack ? gzencode($raw) : $raw;
}

/** Somebody on 26.4: components, "equipment", named worlds, times of Paper. */
function newPerson(string $name, int $first, int $last): string
{
    $item = fn (int $slot, string $id, int $count = 1, array $parts = []): Tag => c(['Slot' => b($slot), 'id' => t("minecraft:$id"), 'count' => i($count)] + ($parts ? ['components' => c($parts)] : []));
    $plain = fn (string $id, int $count = 1, array $parts = []): Tag => c(['id' => t("minecraft:$id"), 'count' => i($count)] + ($parts ? ['components' => c($parts)] : []));

    return nbt([
        'DataVersion' => i(5141), 'Pos' => many([d(-212.4), d(71.0), d(388.7)]), 'Rotation' => many([f(90.0), f(3.5)]), 'Dimension' => t('minecraft:overworld'),
        'Health' => f(15.0), 'foodLevel' => i(17), 'foodSaturationLevel' => f(2.4), 'XpLevel' => i(31), 'XpP' => f(0.42), 'XpTotal' => i(1507), 'playerGameType' => i(0),
        'attributes' => many([c(['id' => t('minecraft:max_health'), 'base' => d(20.0)])]),
        'LastDeathLocation' => c(['dimension' => t('minecraft:the_nether'), 'pos' => ints(14, 63, -51)]),
        'Inventory' => many([
            $item(0, 'netherite_sword', 1, ['minecraft:custom_name' => c(['text' => t('Dawn'), 'color' => t('gold')]), 'minecraft:enchantments' => c(['minecraft:sharpness' => i(5), 'minecraft:looting' => i(3), 'minecraft:mending' => i(1)]), 'minecraft:damage' => i(214)]),
            $item(1, 'diamond_pickaxe', 1, ['minecraft:enchantments' => c(['minecraft:efficiency' => i(4), 'minecraft:fortune' => i(3)]), 'minecraft:damage' => i(812)]),
            $item(2, 'bow'), $item(3, 'torch', 64), $item(4, 'cooked_beef', 23), $item(8, 'water_bucket'),
            $item(9, 'arrow', 64), $item(10, 'cobblestone', 64), $item(11, 'oak_log', 37), $item(12, 'iron_ingot', 18), $item(13, 'ender_pearl', 7), $item(17, 'map'),
            $item(20, 'blue_shulker_box', 1, ['minecraft:custom_name' => t('Rails and lamps'), 'minecraft:container' => many([c(['slot' => i(0), 'item' => $plain('rail', 64)]), c(['slot' => i(1), 'item' => $plain('powered_rail', 32)]), c(['slot' => i(4), 'item' => $plain('redstone_lamp', 16)])])]),
        ]),
        'equipment' => c(['head' => $plain('netherite_helmet', 1, ['minecraft:enchantments' => c(['minecraft:protection' => i(4)])]), 'chest' => $plain('elytra', 1, ['minecraft:damage' => i(96)]), 'legs' => $plain('netherite_leggings'), 'feet' => $plain('netherite_boots'), 'offhand' => $plain('shield')]),
        'EnderItems' => many([$item(0, 'diamond', 41), $item(1, 'emerald', 12), $item(2, 'netherite_scrap', 3), $item(13, 'golden_apple', 5)]),
        'recipeBook' => c(['recipes' => many([t('minecraft:torch'), t('minecraft:oak_planks')])]),
        'bukkit' => c(['lastKnownName' => t($name), 'firstPlayed' => l($first * 1000), 'lastPlayed' => l($last * 1000)]),
        'Paper' => c(['LastSeen' => l($last * 1000), 'LastLogin' => l(($last - 5400) * 1000)]),
    ]);
}

/** The same person on 1.12: "tag", a Count of one byte, worn things among the rest, worlds as numbers. */
function oldPerson(): string
{
    $item = fn (int $slot, string $id, int $count = 1, int $damage = 0, array $tag = []): Tag => c(['Slot' => b($slot), 'id' => t("minecraft:$id"), 'Count' => b($count), 'Damage' => s($damage)] + ($tag ? ['tag' => c($tag)] : []));

    return nbt([
        'DataVersion' => i(1343), 'Pos' => many([d(8.5), d(-3.2), d(-8.5)]), 'Dimension' => i(-1), 'Health' => f(20.0), 'foodLevel' => i(20), 'XpLevel' => i(0), 'playerGameType' => i(1),
        'Attributes' => many([c(['Name' => t('generic.maxHealth'), 'Base' => d(24.0)])]),
        'Inventory' => many([
            $item(103, 'diamond_helmet'), $item(-106, 'shield'), $item(35, 'white_shulker_box', 1, 0, ['BlockEntityTag' => c(['Items' => many([$item(0, 'apple', 3)])])]),
            $item(0, 'diamond_sword', 1, 12, ['display' => c(['Name' => t('§6Old §lblade')]), 'ench' => many([c(['id' => s(16), 'lvl' => s(5)])])]),
            c(['Slot' => b(5), 'id' => s(276), 'Count' => b(1), 'Damage' => s(0)]),
        ]),
        'EnderItems' => many([], 0),
    ]);
}

function statistics(int $hours): string
{
    return json_encode(['stats' => [
        'minecraft:custom' => ['minecraft:play_time' => $hours * 72_000 + 40_000, 'minecraft:deaths' => 23, 'minecraft:mob_kills' => 1840, 'minecraft:player_kills' => 4, 'minecraft:jump' => 31_207, 'minecraft:walk_one_cm' => 41_250_000, 'minecraft:sprint_one_cm' => 68_400_300],
        'minecraft:mined' => ['minecraft:stone' => 18_422, 'minecraft:deepslate' => 9310, 'minecraft:oak_log' => 1204, 'minecraft:dirt' => 3390, 'minecraft:diamond_ore' => 88, 'minecraft:coal_ore' => 612],
    ], 'DataVersion' => 5141]);
}

function levelDat(): string
{
    return nbt(['Data' => c(['DataVersion' => i(5141), 'LevelName' => t('world'), 'spawn' => c(['dimension' => t('minecraft:overworld'), 'pos' => ints(-48, 70, 112), 'yaw' => f(0.0), 'pitch' => f(0.0)]), 'Version' => c(['Id' => i(5141), 'Name' => t('26.4.1')])])]);
}
