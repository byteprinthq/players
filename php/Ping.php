<?php

declare(strict_types=1);

namespace Players;

use RuntimeException;

/** The question every Minecraft client asks before its server list shows a server (Java Edition). */
final class Ping
{
    /** @return array{count: int, max: int, people: list<array{name: string, id: string|null}>}|null null: no answer */
    public static function ask(string $host, int $port, float $seconds = 1.5): ?array
    {
        $address = str_contains($host, ':') ? "[$host]" : $host;
        $until = microtime(true) + 2 * $seconds;
        $line = @stream_socket_client("tcp://$address:$port", $code, $problem, $seconds);
        if ($line === false) {
            return null;
        }
        try {
            stream_set_timeout($line, 0, (int) ($seconds * 1e6));
            $hello = "\0".self::number(767).self::number(strlen($host)).$host.pack('n', $port)."\1";
            fwrite($line, self::number(strlen($hello)).$hello."\1\0");
            $length = self::readNumber($line, $until);
            if ($length < 3 || $length > 512_000) {
                return null;
            }
            $body = self::read($line, $length, $until);
            $at = 0;
            $next = function () use ($body, &$at): int {
                $value = $shift = 0;
                do {
                    $byte = ord($body[$at++] ?? throw new RuntimeException('cut off'));
                    $value |= ($byte & 127) << $shift;
                    $shift += 7;
                } while ($byte > 127 && $shift < 35);

                return $value;
            };
            if ($next() !== 0) {
                return null;
            }

            $size = $next();

            return self::people(substr($body, $at, $size));
        } catch (RuntimeException) {
            return null;
        } finally {
            fclose($line);
        }
    }

    /** @return array{count: int, max: int, people: list<array{name: string, id: string|null}>}|null */
    public static function people(string $json): ?array
    {
        $players = json_decode($json, true, 64)['players'] ?? null;
        if (! is_array($players) || ! is_int($players['online'] ?? null)) {
            return null;
        }
        $people = [];
        foreach (is_array($players['sample'] ?? null) ? array_slice($players['sample'], 0, 500) : [] as $one) {
            // Plugins write lines of their own in here; only what is a name counts.
            if (is_array($one) && is_string($one['name'] ?? null) && Names::java($one['name'])) {
                $people[] = ['name' => $one['name'], 'id' => Names::id($one['id'] ?? null)];
            }
        }

        return ['count' => max(0, $players['online']), 'max' => max(0, (int) ($players['max'] ?? 0)), 'people' => $people];
    }

    private static function number(int $value): string
    {
        $out = '';
        do {
            $low = $value & 127;
            $value >>= 7;
            $out .= chr($low | ($value > 0 ? 128 : 0));
        } while ($value > 0);

        return $out;
    }

    /** @param  resource  $line */
    private static function readNumber($line, float $until): int
    {
        $value = $shift = 0;
        do {
            $byte = ord(self::read($line, 1, $until));
            $value |= ($byte & 127) << $shift;
            $shift += 7;
        } while ($byte > 127 && $shift < 35);

        return $value;
    }

    /** @param  resource  $line */
    private static function read($line, int $length, float $until): string
    {
        $all = '';
        while (strlen($all) < $length) {
            $part = microtime(true) < $until ? fread($line, $length - strlen($all)) : false;
            if ($part === false || $part === '') {
                throw new RuntimeException('cut off');
            }
            $all .= $part;
        }

        return $all;
    }
}
