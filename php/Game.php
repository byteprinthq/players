<?php

declare(strict_types=1);

namespace Players;

use Illuminate\Support\Facades\Cache;
use Pterodactyl\Models\Server;
use RuntimeException;

/** Which game a server runs and where it keeps its people. */
final class Game
{
    /** So much of server.properties is read, and written, at most. */
    public const int MOST = 1_000_000;

    public const array WORLDS = ['minecraft:overworld', 'minecraft:the_nether', 'minecraft:the_end'];

    /** What is read from server.properties. The rest, passwords among it, is not kept. */
    private const array READ = ['server-port', 'server-portv6', 'level-name', 'online-mode', 'white-list', 'allow-list', 'op-permission-level'];

    /**
     * @param  array<string, string>  $settings
     * @param  string|null  $problem  why server.properties could not be read: large, broken or unread
     */
    private function __construct(
        public readonly ?string $kind,
        public readonly array $settings,
        public readonly ?string $problem,
        /** Whether plugins run here (Paper, Spigot and the like). There "minecraft:" before a command means the game's own one. */
        public readonly bool $plugins = false,
    ) {}

    public static function of(Server $server, bool $fresh = false): self
    {
        $key = "players:$server->uuid:game";
        if ($fresh) {
            Cache::forget($key);
        }
        [$kind, $settings, $problem, $plugins] = array_pad(Cache::remember($key, 30, function () use ($server): array {
            $files = new Files($server);
            $names = $files->in('/') ?? [];
            $settings = [];
            $problem = null;
            if (isset($names['server.properties'])) {
                try {
                    $text = (string) $files->read('/server.properties', self::MOST);
                    $settings = array_intersect_key(self::settings($text), array_flip(self::READ));
                    $problem = self::damaged($text) ? 'broken' : null;
                } catch (Refused $refused) {
                    $problem = $refused->getMessage();
                }
            }
            $kind = match (true) {
                isset($names['bedrock_server']), isset($names['bedrock_server.exe']), isset($settings['server-portv6']) && ! isset($names['usercache.json']),
                $problem !== null && isset($names['permissions.json'], $names['allowlist.json']) && ! isset($names['usercache.json']) => 'bedrock',
                $problem !== null, isset($settings['server-port']), isset($names['usercache.json']), isset($names['ops.json']) => 'java',
                default => null,
            };

            return [$kind, $settings, $problem, isset($names['bukkit.yml'])];
        }), 4, false);

        return new self($kind, $settings, $problem, $plugins);
    }

    /** Text that says something, but not one setting, or that is no text at all. */
    public static function damaged(string $text): bool
    {
        $lines = preg_grep('/^\s*[^#!\s]/', preg_split('/\r\n|\r|\n/', $text) ?: []) ?: [];

        return str_contains($text, "\0") || $lines !== [] && self::settings($text) === [];
    }

    public function bedrock(): bool
    {
        return $this->kind === 'bedrock';
    }

    public function world(): string
    {
        return '/'.trim(($this->bedrock() ? 'worlds/' : '').trim($this->settings['level-name'] ?? ($this->bedrock() ? 'Bedrock level' : 'world'), "/ \t"), '/');
    }

    /** Where the files of people may lie: since 26.1, and before. @return list<string> */
    public function folders(string $what): array
    {
        return [$this->world()."/players/$what", $this->world().'/'.($what === 'data' ? 'playerdata' : $what)];
    }

    /** Whether the server itself asks Mojang who somebody is. */
    public function online(): bool
    {
        return ($this->settings['online-mode'] ?? 'true') !== 'false';
    }

    public function allowlist(): ?bool
    {
        $value = $this->settings[$this->allowlistKey()] ?? null;

        return $value === null ? null : $value === 'true';
    }

    public function allowlistKey(): string
    {
        return $this->bedrock() ? 'allow-list' : 'white-list';
    }

    public function level(): int
    {
        $level = $this->settings['op-permission-level'] ?? '4';

        return ctype_digit($level) ? max(1, min(4, (int) $level)) : 4;
    }

    /**
     * What the files of the world say: the version, where the world begins, which worlds there are and how far they reach.
     *
     * @return array{modern: bool, spawn: array{pos: list<int>, world: string}|null, version: int, worlds: list<string>, border: array{x: float, z: float, size: float}|null, fly: bool}
     */
    public function start(Server $server): array
    {
        return Cache::remember("players:$server->uuid:start", 600, function () use ($server): array {
            // Not known: taken for a new one. What an older server does not know, it refuses in words.
            $none = ['modern' => true, 'spawn' => null, 'version' => 99_999, 'worlds' => [], 'border' => null, 'fly' => false];
            if ($this->bedrock()) {
                return ['worlds' => self::WORLDS] + $none;
            }
            $files = new Files($server);
            try {
                $file = $files->read($this->world().'/level.dat', 4_000_000);
                $data = $file === null ? null : Nbt::read($file, ['Data' => ['DataVersion' => true, 'SpawnX' => true, 'SpawnY' => true, 'SpawnZ' => true, 'spawn' => ['pos' => true, 'dimension' => true],
                    'BorderCenterX' => true, 'BorderCenterZ' => true, 'BorderSize' => true, 'WorldGenSettings' => ['dimensions' => ['*' => ['type' => true]]]]])['Data'] ?? null;
            } catch (RuntimeException) {
                return $none;
            }
            if (! is_array($data)) {
                return $none;
            }
            $start = self::startOf($data) + ['version' => is_int($data['DataVersion'] ?? null) ? $data['DataVersion'] : 0, 'border' => self::border($data)] + $none;
            $worlds = new Worlds($files, $this->world(), $this->plugins);

            return ['worlds' => $worlds->all($data, $start['version']), 'border' => $start['border'] ?? $worlds->border(), 'fly' => $this->plugins && $worlds->flies()] + $start;
        });
    }

    /**
     * How far the world reaches, when somebody made it smaller than the game does.
     *
     * @param  array<string, mixed>  $data
     * @return array{x: float, z: float, size: float}|null
     */
    public static function border(array $data): ?array
    {
        [$x, $z, $size] = [$data['BorderCenterX'] ?? $data['center_x'] ?? 0.0, $data['BorderCenterZ'] ?? $data['center_z'] ?? 0.0, $data['BorderSize'] ?? $data['size'] ?? null];

        return is_float($size) && is_float($x) && is_float($z) && $size > 0 && $size < 59_000_000 ? ['x' => $x, 'z' => $z, 'size' => $size] : null;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{modern: bool, spawn: array{pos: list<int>, world: string}|null}
     */
    public static function startOf(array $data): array
    {
        $spawn = is_array($data['spawn'] ?? null) ? $data['spawn'] : [];
        $pos = is_array($spawn['pos'] ?? null) ? $spawn['pos'] : [$data['SpawnX'] ?? null, $data['SpawnY'] ?? null, $data['SpawnZ'] ?? null];
        $good = count($pos) === 3 && array_all($pos, fn (mixed $one): bool => is_int($one));

        // 1519 is Minecraft 1.13. Versions before 1.9 wrote no number at all.
        return ['modern' => ($data['DataVersion'] ?? 0) >= 1519, 'spawn' => $good ? ['pos' => $pos, 'world' => is_string($spawn['dimension'] ?? null) ? $spawn['dimension'] : 'minecraft:overworld'] : null];
    }

    /** @return array<string, string> */
    public static function settings(string $text): array
    {
        $all = [];
        foreach (preg_split('/\r\n|\r|\n/', $text) ?: [] as $line) {
            if (preg_match('/^\s*([^#!=:\s][^=:\s]*)\s*[=:]\s*(.*?)\s*$/', $line, $part) === 1) {
                $all[$part[1]] = str_contains($part[2], '\\') ? stripslashes($part[2]) : $part[2];
            }
        }

        return $all;
    }

    /** Changes one line and leaves everything else, comments too, as it was. */
    public static function set(string $text, string $key, string $value): string
    {
        $count = 0;
        $new = (string) preg_replace_callback('/^([ \t]*'.preg_quote($key, '/').'[ \t]*[=:][ \t]*)[^\r\n]*/m', fn (array $part): string => $part[1].$value, $text, -1, $count);

        return $count > 0 ? $new : ($text === '' || str_ends_with($text, "\n") ? $text : "$text\n")."$key=$value\n";
    }
}
