<?php

declare(strict_types=1);

namespace Players;

use RuntimeException;

/** Which worlds a Java server has, by the names its commands know. */
final class Worlds
{
    private const int MOST = 60;

    public function __construct(private readonly Files $files, private readonly string $world, private readonly bool $plugins) {}

    /**
     * @param  array<string, mixed>  $data  of level.dat
     * @return list<string>
     */
    public function all(array $data, int $version): array
    {
        // Up to 1.12 no command can name a world.
        if ($version < 1519) {
            return [];
        }
        $found = array_keys((array) ($data['WorldGenSettings']['dimensions'] ?? $this->settings()['dimensions'] ?? []));
        // Worlds of data packs, mods and, since 26.1, of plugins have a folder here.
        foreach ($this->folders("$this->world/dimensions") as $space) {
            foreach ($this->folders("$this->world/dimensions/$space") as $name) {
                $inside = $this->folders("$this->world/dimensions/$space/$name");
                if ($inside === [] || array_intersect($inside, ['region', 'data', 'entities', 'poi']) !== []) {
                    $found[] = "$space:$name";
                } else {
                    array_push($found, ...array_map(fn (string $deeper): string => "$space:$name/$deeper", $inside));
                }
            }
        }
        // Before 26.1 a server with plugins keeps each further world in a folder of its own beside the first.
        if ($this->plugins) {
            $first = ltrim($this->world, '/');
            foreach (array_slice($this->folders('/'), 0, 100) as $name) {
                if (! in_array($name, [$first, "{$first}_nether", "{$first}_the_end"], true) && isset(($this->files->in("/$name") ?? [])['level.dat'])) {
                    $found[] = 'minecraft:'.strtolower(strtr($name, [' ' => '_']));
                }
            }
        }
        $good = array_filter(array_map(strval(...), $found), fn (string $one): bool => strlen($one) <= 200 && preg_match('/^[a-z0-9_.-]+:[a-z0-9_.\/-]+$/D', $one) === 1);

        return array_slice(array_values(array_unique([...Game::WORLDS, ...$good])), 0, self::MOST);
    }

    /** Since 1.21.9 the border has a file of its own. @return array{x: float, z: float, size: float}|null */
    public function border(): ?array
    {
        foreach (["$this->world/dimensions/minecraft/overworld/data/minecraft/world_border.dat", "$this->world/data/minecraft/world_border.dat", "$this->world/data/world_border.dat"] as $path) {
            if (($data = $this->read($path)) !== []) {
                return Game::border($data);
            }
        }

        return null;
    }

    /** Whether a plugin is there whose command lets people fly. The game itself has none. */
    public function flies(): bool
    {
        return array_any(array_keys($this->files->in('/plugins') ?? []), fn (string|int $name): bool => preg_match('/^EssentialsX?-\d[^\/]*\.jar$/i', (string) $name) === 1);
    }

    /** Since 26.1 the settings of the worlds have a file of their own. @return array<string, mixed> */
    private function settings(): array
    {
        return $this->read("$this->world/data/minecraft/world_gen_settings.dat");
    }

    /** @return array<string, mixed> */
    private function read(string $path): array
    {
        try {
            $file = $this->files->read($path, 1_000_000);

            return $file === null ? [] : (array) (Nbt::read($file, ['data' => ['dimensions' => ['*' => ['type' => true]], 'center_x' => true, 'center_z' => true, 'size' => true]])['data'] ?? []);
        } catch (RuntimeException) {
            return [];
        }
    }

    /** @return list<string> */
    private function folders(string $in): array
    {
        try {
            $all = $this->files->in($in) ?? [];
        } catch (RuntimeException) {
            return [];
        }

        return array_slice(array_map(strval(...), array_keys(array_filter($all, fn (array $one): bool => $one['folder']))), 0, 200);
    }
}
