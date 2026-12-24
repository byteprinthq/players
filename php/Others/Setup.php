<?php

declare(strict_types=1);

namespace Players\Others;

use Players\Files;
use Players\Refused;
use Pterodactyl\Models\Server;

/**
 * Where a server's own remote control listens and with which password, read from its settings.
 * Only the server's own addresses and ports are ever connected to. The password never leaves the panel.
 */
final class Setup
{
    /** @param  array<string, mixed>  $profile  @return list<string> */
    public static function hosts(Server $server): array
    {
        $place = $server->allocation;

        return array_values(array_unique(array_filter([in_array($place->ip, ['0.0.0.0', '::'], true) ? null : $place->ip, $place->ip_alias, $server->node->fqdn])));
    }

    /**
     * @param  array<string, mixed>  $profile
     * @return array{port: int, password: string}
     */
    public static function rcon(Server $server, array $profile): array
    {
        $connect = $profile['connect'];
        [$file, $text] = self::file($server, $connect['files']);
        if (isset($connect['json'])) {
            $at = json_decode($text, true, 32)[$connect['json']] ?? null;
            $port = (int) ($at[$connect['port']] ?? 0);
            $password = (string) ($at[$connect['password']] ?? '');
        } else {
            $values = self::settings($text, $connect['section'] ?? null);
            $port = (int) ($values[$connect['port']] ?? 0);
            $password = $values[$connect['password']] ?? '';
            if (isset($connect['enabled']) && ! in_array(strtolower($values[$connect['enabled']] ?? ''), ['1', 'true'], true)) {
                throw new Refused('rcon_off', 409, $file);
            }
        }
        if ($port === 0 && isset($connect['port_variable'])) {
            $port = (int) ($server->variables->firstWhere('env_variable', $connect['port_variable'])?->server_value ?? 0);
        }
        $port = $port ?: (int) ($connect['default_port'] ?? 0);
        $password !== '' || throw new Refused('no_password', 409, $file);
        self::own($server, $port);

        return ['port' => $port, 'password' => $password];
    }

    /** A port that belongs to another server, or to the node itself, is never knocked on. */
    public static function own(Server $server, int $port): void
    {
        $server->allocations->pluck('port')->push($server->allocation->port)->contains($port) || throw new Refused('port', 409, (string) $port);
    }

    /** @param  list<string>  $files  @return array{string, string} the first that is there, and its text */
    public static function file(Server $server, array $files): array
    {
        $all = new Files($server);
        foreach ($files as $file) {
            if (($text = $all->read("/$file", 1_000_000)) !== null) {
                // UTF-16 with a mark in front, as some games on Windows write their settings.
                return [basename($file), str_starts_with($text, "\xFF\xFE") ? (string) mb_convert_encoding(substr($text, 2), 'UTF-8', 'UTF-16LE') : (string) preg_replace('/^\xEF\xBB\xBF/', '', $text)];
            }
        }
        throw new Refused('no_config', 409, basename($files[0]));
    }

    /** "key=value" or "key value" lines, within one [section] when one is named. @return array<string, string> */
    public static function settings(string $text, ?string $section = null): array
    {
        $values = [];
        $inside = $section === null;
        foreach (preg_split('/\r\n|\r|\n/', $text) ?: [] as $line) {
            $line = trim($line);
            if (preg_match('/^\[(.+)\]$/', $line, $head) === 1) {
                $inside = $section === null || strcasecmp($head[1], $section) === 0;
            } elseif ($inside && preg_match('/^(?!\/\/|[#;])([\w.]+)\s*(?:=|\s)\s*(.*?)\s*$/', $line, $part) === 1) {
                $values[$part[1]] = trim($part[2], '"');
            }
        }

        return $values;
    }
}
