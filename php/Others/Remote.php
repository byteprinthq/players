<?php

declare(strict_types=1);

namespace Players\Others;

use Illuminate\Support\Facades\Http;
use Players\Refused;
use Pterodactyl\Models\Server;
use Throwable;

/**
 * The HTTP interfaces two games have: FiveM's list of players and TShock's REST. Only the server's own address is asked.
 * The token goes with the request and nowhere else: no error here is reported with its address.
 */
final class Remote
{
    /** @return list<array<string, mixed>> */
    public static function fivem(Server $server, array $profile): array
    {
        [$file, $text] = Setup::file($server, $profile['connect']['files']);
        // Without the token every entry is anonymous.
        preg_match('/^\s*(?:set\s+)?sv_playersToken\s+"?([^"\r\n]+?)"?\s*$/mi', $text, $part) === 1 || throw new Refused('no_token', 409, $file);
        $rows = self::get($server, $server->allocation->port, '/players.json', [], ['X-Players-Token' => $part[1]]);
        array_is_list($rows) || throw new Refused('unreachable', 502);
        $people = [];
        foreach (array_slice($rows, 0, 500) as $row) {
            if (! is_array($row)) {
                continue;
            }
            $ids = array_values(array_filter((array) ($row['identifiers'] ?? []), is_string(...)));
            $id = array_find($ids, fn (string $one): bool => str_starts_with($one, 'license:')) ?? array_find($ids, fn (string $one): bool => ! str_starts_with($one, 'ip:'));
            $people[] = ['name' => mb_substr((string) ($row['name'] ?? '?'), 0, 80), 'id' => $id, 'slot' => (string) (int) ($row['id'] ?? 0), 'ping' => isset($row['ping']) ? (int) $row['ping'] : null, 'character' => null];
        }

        return $people;
    }

    /**
     * Where TShock's REST listens, when the owner switched it on and made a token in its settings.
     *
     * @return array{port: int, token: string}
     */
    public static function tshock(Server $server, array $profile): array
    {
        [$file, $text] = Setup::file($server, $profile['connect']['files']);
        $all = json_decode($text, true, 32);
        $settings = (array) (is_array($all) ? ($all['Settings'] ?? $all) : []);
        ($settings['RestApiEnabled'] ?? false) === true || throw new Refused('rcon_off', 409, $file);
        $token = (string) array_key_first((array) ($settings['ApplicationRestTokens'] ?? []));
        $token !== '' || throw new Refused('no_token', 409, $file);
        $port = (int) ($settings['RestApiPort'] ?? 7878);
        Setup::own($server, $port);

        return ['port' => $port, 'token' => $token];
    }

    /**
     * @param  array{port: int, token: string}  $at
     * @param  array<string, string>  $query
     * @return array<string, mixed>
     */
    public static function rest(Server $server, array $at, string $path, array $query = []): array
    {
        $answer = self::get($server, $at['port'], $path, $query + ['token' => $at['token']]);
        in_array((string) ($answer['status'] ?? ''), ['200', ''], true) || throw new Refused((string) $answer['status'] === '401' || (string) $answer['status'] === '403' ? 'wrong_password' : 'game_refused', 409);

        return $answer;
    }

    /**
     * @param  array<string, string>  $query
     * @param  array<string, string>  $headers
     * @return array<mixed>
     */
    private static function get(Server $server, int $port, string $path, array $query, array $headers = []): array
    {
        foreach (Setup::hosts($server) as $host) {
            try {
                $response = Http::withHeaders($headers)->timeout(5)->connectTimeout(2)->withOptions(['allow_redirects' => false, 'proxy' => '', 'stream' => true])
                    ->get('http://'.(str_contains($host, ':') ? "[$host]" : $host).":$port$path", $query);
                $body = '';
                $stream = $response->toPsrResponse()->getBody();
                while (! $stream->eof() && strlen($body) <= 1_000_000) {
                    $body .= $stream->read(65_536);
                }
                $data = json_decode($body, true, 16);
                if (is_array($data)) {
                    return $data;
                }
            } catch (Throwable) {
                // The message would name the address with the token in it.
            }
        }
        throw new Refused('unreachable', 502);
    }
}
