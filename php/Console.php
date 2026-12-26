<?php

declare(strict_types=1);

namespace Players;

use Pterodactyl\Exceptions\Http\Connection\DaemonConnectionException;
use Pterodactyl\Facades\Daemon;
use Pterodactyl\Models\Server;

/** Sends a line to the console and finds the server's answer in what comes after it. */
final class Console
{
    private const string GOOD = '/^(?:Kicked|Banned|Unbanned|Made|Added|Removed|Set|Teleported|Gave|Given|Applied|Giving|Cleared|Whitelist|Allowlist|Opped|De-opped|Saved|Changed)\b/i';

    private const string BAD = '/^(?:No player|That player|Player .* (?:not found|cannot be found)|Nothing changed|Unknown|Incorrect|Invalid|No items|No targets|Unable|Could not|Can\'t (?!keep up)|Cannot|An unexpected|Expected|Syntax error|Too many|The number|Player not found|Error|Target)\b/i';

    public function __construct(private readonly Server $server) {}

    /** @return list<string> the messages that came after the line, without time and thread */
    public function send(string $line, callable $enough, int $tries = 6): array
    {
        $daemon = Daemon::server($this->server);
        $before = $daemon->logs();
        try {
            $daemon->commands($line);
        } catch (DaemonConnectionException $problem) {
            throw $problem->getStatusCode() === 502 ? new Refused('offline') : $problem;
        }
        $new = [];
        for ($try = 0; $try < $tries; $try++) {
            usleep(200_000);
            try {
                // The console repeats what was typed. That is not an answer.
                $new = array_values(array_filter(array_map(Visits::message(...), self::after($before, $daemon->logs())), fn (string $one): bool => ltrim(trim($one), '>/ ') !== $line));
            } catch (DaemonConnectionException) {
                // The line is on its way already. That nobody can say how it went is an answer too.
                break;
            }
            if ($enough($new)) {
                break;
            }
        }

        return $new;
    }

    /** @return array{ok: bool|null, said: string|null} null: the server said nothing we know */
    public function run(string $line, string $action = '', string $name = ''): array
    {
        // Where it is known how the game says that this was done, no other good news counts: it can belong to something that was asked before.
        $good = fn (string $one): bool => Answers::knows($action) ? Answers::judge($action, $name, [$one])['ok'] === true : preg_match(self::GOOD, $one) === 1;
        $known = fn (array $lines): ?string => array_find($lines, fn (string $one): bool => $good($one) || preg_match(self::BAD, $one) === 1);
        $said = $known($this->send($line, fn (array $lines): bool => $known($lines) !== null, 5));

        return ['ok' => $said === null ? null : preg_match(self::BAD, $said) !== 1, 'said' => $said === null ? null : mb_substr($said, 0, 300)];
    }

    /** The node only gives the last lines, without numbers: what is new begins where the old ones end. */
    public static function after(array $before, array $now): array
    {
        for ($same = min(count($before), count($now)); $same > 0; $same--) {
            if (array_slice($before, -$same) === array_slice($now, 0, $same)) {
                return array_slice($now, $same);
            }
        }

        return $now;
    }

    /**
     * The answer to "list". Old and new versions and the best known plugins write it differently, on one line or on several.
     *
     * @param  list<string>  $lines  messages
     * @return array{count: int, max: int, names: list<string>}|null
     */
    public static function people(array $lines, bool $bedrock = false): ?array
    {
        foreach (array_reverse($lines, true) as $at => $line) {
            if (preg_match('/^There are (\d+)\D+(\d+)[^:]*(?::(.*))?$/D', $line, $part) !== 1) {
                continue;
            }
            $count = (int) $part[1];
            $names = [];
            foreach ([$part[3] ?? '', ...array_slice($lines, $at + 1, 20)] as $n => $text) {
                if (count($names) >= $count) {
                    break;
                }
                // Groups of plugins: "default: Alma, [AFK]Benno"
                $text = $n > 0 ? (string) preg_replace('/^[^:,]{1,40}: /', '', $text) : $text;
                foreach (explode(',', $text) as $name) {
                    $name = trim((string) preg_replace('/\[[^\]]*\]|~/', '', $name));
                    if (Names::fits($name, $bedrock) && count($names) < $count) {
                        $names[] = $name;
                    }
                }
            }

            return ['count' => $count, 'max' => (int) $part[2], 'names' => array_values(array_unique($names))];
        }

        return null;
    }
}
