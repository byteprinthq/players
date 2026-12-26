<?php

declare(strict_types=1);

namespace Players;

/** What the game's words mean. Only a sentence that belongs to what was asked, and names the person, says that it was done. */
final class Answers
{
    /** Why something was not done, in a word the page has a sentence for. */
    private const array WHY = [
        'left' => '/^(?:Error: Player not found|No (?:entity|player) was found|That player cannot be found|Player .{0,40} (?:not found|cannot be found)|(?:The )?[Pp]layer .{0,40} (?:not found|cannot be found)|Entity .{0,40} cannot be found)/',
        // Bedrock also says this about somebody who is dead at the moment.
        'away' => '/^No targets matched/',
        'invulnerable' => '/^(?:Target is invulnerable|Could not apply damage to)/',
        'same' => '/^Unable to apply this effect/',
        'without' => '/^(?:Target has no effects to remove|Target doesn\'t have the requested effect|Couldn\'t take .* as they do not have the effect|Couldn\'t take .* effect)/',
        'bare' => '/^(?:No items were found on|Could not clear the inventory of)/',
        'world' => '/^(?:Unknown dimension|Unable to find dimension)/',
        'position' => '/^(?:Invalid position for teleport|The destination|The number you have entered .* -?30000000$|The position is out of)/',
        'item' => '/^(?:Unknown item|There is no such item)/',
        // The lists: nothing changed, because it was so before.
        'already' => '/^(?:Nothing changed\.|Could not op \(already op|Player is already whitelisted|Player is not whitelisted|Player (?:already|not) in (?:allowlist|whitelist))/',
        'nobody' => '/^That player does not exist/',
        'much' => '/^(?:Can.t (?:give more than|replace)|Item .* cannot be stacked|.* can only stack up to|Stack size|Invalid (?:item count|stack size)|Value must be within range|The number you have entered)/i',
        'version' => '/^(?:Unknown (?:or incomplete )?command|Incorrect argument for command|Unknown function|Expected |Failed to parse|Syntax error|Usage: )/',
    ];

    /** A no without a reason we know. "Could not pass event" and the like are complaints of plugins about something else. */
    private const string NO = '/^(?:Could not|Cannot|Unable to) (?:ban|unban|kick|op|de-op|add|remove) /i';

    /** What the game says when it was done. NAME stands for the person. */
    private const array DONE = [
        'place' => '/^Teleported NAME to /', 'to' => '/^Teleported NAME to /', 'spawn' => '/^Teleported NAME to /',
        'damage' => '/^(?:(?:Applied|Dealt) [\d.]+ damage to NAME|Applied effect Instant Damage to NAME|Given Instant Damage .* to NAME|Gave Instant Damage .* to NAME|Applied damage to NAME)/',
        'starve' => '/^(?:Applied effect Hunger to NAME|Given Hunger .* to NAME|Gave Hunger .* to NAME)/',
        'heal' => '/^(?:Applied effect Instant Health to NAME|Given Instant Health .* to NAME|Gave Instant Health .* to NAME)/',
        'feed' => '/^(?:Applied effect Saturation to NAME|Given Saturation .* to NAME|Gave Saturation .* to NAME)/',
        'kill' => '/^Killed NAME/',
        'xp' => '/^(?:Gave -?\d+ (?:experience (?:points|levels)|levels|experience) to NAME|Given -?\d+ (?:experience|levels?) to NAME|Taken -?\d+ levels? from NAME|Added -?\d+ .*to NAME)/',
        'protect' => '/^(?:Applied effect Resistance to NAME|Given Resistance .* to NAME|Gave Resistance .* to NAME|Removed effect Resistance from NAME|Took Resistance from NAME)/',
        'fly' => '/^Set fly mode (?:enabled|disabled) for NAME/i',
        'save' => '/^(?:Saved the (?:game|world)|Saving is already|ThreadedAnvilChunkStorage)/',
        'give' => '/^(?:Gave|Given|Giving) (?!-?\d+ (?:experience|levels)).* to NAME/', 'clear' => '/^(?:Removed|Cleared) (?!effect).*NAME/',
        // "Player ... banned" and the like are the sentences of EssentialsX, "allowlist" and "Opped:" those of Bedrock.
        'kick' => '/^(?:Kicked NAME|(?:\[Essentials] )?Player .{1,40} kicked NAME)/', 'ban' => '/^(?:Banned (?:player )?NAME|(?:\[Essentials] )?Player .{1,40} banned NAME)/', 'unban' => '/^(?:Unbanned (?:player )?NAME|(?:\[Essentials] )?Player .{1,40} unbanned NAME)/',
        'allow' => '/^(?:Added NAME to the (?:whitelist|allowlist)|Player added to (?:allowlist|whitelist))/', 'disallow' => '/^(?:Removed NAME from the (?:whitelist|allowlist)|Player removed from (?:allowlist|whitelist))/',
        'op' => '/^(?:Made NAME a server operator|Opped:? NAME)/', 'deop' => '/^(?:Made NAME no longer a server operator|De-opped:? NAME)/',
        'whitelist' => '/^(?:Whitelist is (?:now|already) turned|Turned (?:on|off) the whitelist)/',
        'mode' => '/^(?:Set NAME(?:\'s)? game ?mode|Set game ?mode .* for NAME|Changed NAME\'s game ?mode)/i',
    ];

    /**
     * @param  list<string>  $lines
     * @return array{ok: bool|null, said: string|null, why: string|null} null: nothing the server said tells how it went
     */
    public static function judge(string $action, string $name, array $lines): array
    {
        // Teams and ranks put something around a name, so it only has to be in there.
        $done = str_replace('NAME', '\S*(?:.{0,60}\s)?\S*'.preg_quote($name, '/').'\S*', self::DONE[$action] ?? '/^(?!)/');
        foreach ($lines as $line) {
            if (preg_match($done, $line) === 1) {
                return ['ok' => true, 'said' => mb_substr($line, 0, 300), 'why' => null];
            }
            if (($why = self::why($line)) !== null) {
                return ['ok' => false, 'said' => mb_substr($line, 0, 300), 'why' => $why];
            }
            if (preg_match(self::NO, $line) === 1) {
                return ['ok' => false, 'said' => mb_substr($line, 0, 300), 'why' => null];
            }
        }

        return ['ok' => null, 'said' => null, 'why' => null];
    }

    public static function knows(string $action): bool
    {
        return isset(self::DONE[$action]);
    }

    public static function why(string $line): ?string
    {
        return array_find_key(self::WHY, fn (string $words): bool => preg_match($words, $line) === 1);
    }

    /**
     * The value in an answer to "data get entity": null when the person has no such thing.
     *
     * @throws \RuntimeException when it is cut off or something else
     */
    public static function value(string $line, string $name): mixed
    {
        if (str_starts_with($line, 'Found no elements matching ')) {
            return null;
        }
        $parts = explode(' has the following entity data: ', $line, 2);
        if (count($parts) !== 2 || ! str_contains($parts[0], $name)) {
            throw new \RuntimeException('Not an answer.');
        }

        // What somebody types into the console in the same moment is repeated there and lands behind an answer that is complete already.
        try {
            return Snbt::read(explode("\n", $parts[1], 2)[0]);
        } catch (\RuntimeException $problem) {
            return str_contains($parts[1], "\n") ? Snbt::read($parts[1]) : throw $problem;
        }
    }

    /** @param  list<string>  $lines  @return list<string> only what answers "data get entity" */
    public static function values(array $lines): array
    {
        return array_values(array_filter($lines, fn (string $line): bool => str_starts_with($line, 'Found no elements matching ') || str_contains($line, ' has the following entity data: ')));
    }

    /** @param  list<string>  $lines */
    public static function left(array $lines): bool
    {
        return array_any($lines, fn (string $line): bool => self::why($line) === 'left');
    }
}
