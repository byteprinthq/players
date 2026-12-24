<?php

declare(strict_types=1);

namespace Players;

/** Builds the one line that goes to the console. Every part of it is checked here, whoever asked before. */
final class Commands
{
    public const array MODES = ['survival', 'creative', 'adventure', 'spectator'];

    /** @param  bool  $modern  Java 1.13 or newer, where effects and worlds are written differently */
    public function __construct(private readonly bool $bedrock, private readonly bool $modern = true) {}

    /** @param  array<string, mixed>  $with */
    public function line(string $action, string $name = '', array $with = []): string
    {
        $who = $action === 'whitelist' ? '' : $this->name($name);
        $reason = fn (): string => ($text = self::plain((string) ($with['text'] ?? ''))) === '' ? '' : " $text";
        $list = $this->bedrock ? 'allowlist' : 'whitelist';

        return match ($action) {
            'message' => "tellraw $who ".$this->text((string) ($with['text'] ?? '')),
            'kick' => "kick $who".$reason(),
            'ban' => $this->java("ban $who".$reason()),
            'unban' => $this->java("pardon $who"),
            'allow' => "$list add $who",
            'disallow' => "$list remove $who",
            'whitelist' => $this->java('whitelist '.(($with['on'] ?? false) === true ? 'on' : 'off')),
            'op' => "op $who",
            'deop' => "deop $who",
            'mode' => 'gamemode '.(in_array($with['mode'] ?? null, self::MODES, true) ? $with['mode'] : throw new Refused('input', 422))." $who",
            'to' => "tp $who ".$this->name((string) ($with['other'] ?? '')),
            'spawn' => $this->java($this->spawn($who, (array) ($with['spawn'] ?? []))),
            'heal' => $this->effect($who, 'instant_health', 10),
            'feed' => $this->effect($who, 'saturation', 19),
            'give' => "give $who ".self::item($with['item'] ?? null).' '.max(1, min(6400, (int) ($with['count'] ?? 1))),
            'clear' => "clear $who",
            default => throw new Refused('input', 422),
        };
    }

    public static function item(mixed $item): string
    {
        return is_string($item) && strlen($item) <= 120 && preg_match('/^(?:[a-z0-9_.-]+:)?[a-z0-9_.\/-]+$/D', $item) === 1 ? $item : throw new Refused('item', 422);
    }

    private function name(string $name): string
    {
        if (! Names::fits($name, $this->bedrock)) {
            throw new Refused('name', 422);
        }

        return $this->bedrock ? "\"$name\"" : $name;
    }

    /** The game reads @a and the like in a reason as "everybody". A wide @ looks the same and is only a sign. */
    private static function plain(string $text): string
    {
        return str_replace('@', '＠', Names::line($text));
    }

    private function text(string $text): string
    {
        $text = Names::line($text);
        if ($text === '') {
            throw new Refused('text', 422);
        }

        return json_encode($this->bedrock ? ['rawtext' => [['text' => $text]]] : ['text' => $text], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    private function effect(string $who, string $effect, int $strength): string
    {
        return $this->bedrock || ! $this->modern ? "effect $who $effect 1 $strength true" : "effect give $who minecraft:$effect 1 $strength true";
    }

    /** @param  array<mixed>  $spawn */
    private function spawn(string $who, array $spawn): string
    {
        $pos = array_map(intval(...), array_values((array) ($spawn['pos'] ?? [])));
        $world = (string) ($spawn['world'] ?? 'minecraft:overworld');
        if (count($pos) !== 3 || preg_match('/^[a-z0-9_.-]+:[a-z0-9_.\/-]+$/D', $world) !== 1) {
            throw new Refused('spawn');
        }

        return ($this->modern ? "execute in $world run " : '')."tp $who ".implode(' ', $pos);
    }

    private function java(string $line): string
    {
        return $this->bedrock ? throw new Refused('bedrock', 422) : $line;
    }
}
