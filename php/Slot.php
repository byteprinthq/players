<?php

declare(strict_types=1);

namespace Players;

/** One place of an inventory: what the page calls it, what a command calls it, and where the game's data has it. */
final class Slot
{
    /** Worn things: the page's name => the number they had until 1.21.4 and the name in "equipment" since. */
    public const array WORN = ['armor.head' => [103, 'head'], 'armor.chest' => [102, 'chest'], 'armor.legs' => [101, 'legs'], 'armor.feet' => [100, 'feet'], 'weapon.offhand' => [-106, 'offhand']];

    private function __construct(public readonly string $name, private readonly int $number, private readonly int $version) {}

    public static function of(mixed $name, int $version): self
    {
        if (is_string($name) && isset(self::WORN[$name])) {
            return new self($name, self::WORN[$name][0], $version);
        }
        if (is_string($name) && preg_match('/^(container|enderchest)\.(\d|[12]\d|3[0-5])$/D', $name, $part) === 1 && ($part[1] === 'container' || (int) $part[2] < 27)) {
            return new self($name, (int) $part[2], $version);
        }
        throw new Refused('input', 422);
    }

    /** The page's name for a number in the game's list; null for a place the page does not know. */
    public static function at(int $number): ?string
    {
        return $number >= 0 && $number < 36 ? "container.$number" : array_find_key(self::WORN, fn (array $one): bool => $one[0] === $number);
    }

    /** As a command writes it. */
    public function command(): string
    {
        if ($this->version >= 1519) {
            return $this->name;
        }

        return match (true) {
            ! str_starts_with($this->name, 'container.') => "slot.$this->name",
            $this->number < 9 => "slot.hotbar.$this->number",
            default => 'slot.inventory.'.($this->number - 9),
        };
    }

    /** Where "data get entity" finds it. */
    public function path(): string
    {
        return $this->apart() ? 'equipment.'.self::WORN[$this->name][1] : $this->list()."[{Slot:{$this->number}b}]";
    }

    /**
     * What has to be true of a person when this lies there, as a selector writes it.
     *
     * @param  array{id: string, count: int, damage?: int}|null  $what  null: anything at all
     */
    public function holds(?array $what): string
    {
        $new = $this->version >= 3837;
        $facts = $what === null ? '' : 'id:"'.$what['id'].'",'.($new ? "count:$what[count]" : "Count:$what[count]b").(isset($what['damage']) ? ",Damage:$what[damage]s" : '');
        if ($this->apart()) {
            return '{equipment:{'.self::WORN[$this->name][1].':{'.$facts.'}}}';
        }

        return '{'.$this->list().":[{Slot:{$this->number}b".($facts === '' ? '' : ",$facts").'}]}';
    }

    /** @param  array<string, mixed>  $tags  a person's data @return array<string, mixed>|null the stack that lies there */
    public function in(array $tags): ?array
    {
        $worn = self::WORN[$this->name][1] ?? null;
        $stack = $worn !== null && is_array($tags['equipment'][$worn] ?? null) ? $tags['equipment'][$worn]
            : array_find((array) ($tags[$this->list()] ?? []), fn (mixed $one): bool => is_array($one) && ($one['Slot'] ?? null) === $this->number);

        return is_array($stack) ? $stack : null;
    }

    private function list(): string
    {
        return str_starts_with($this->name, 'enderchest.') ? 'EnderItems' : 'Inventory';
    }

    /** Since 1.21.5 what is worn stands beside the inventory. */
    private function apart(): bool
    {
        return $this->version >= 4325 && isset(self::WORN[$this->name]);
    }
}
