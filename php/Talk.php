<?php

declare(strict_types=1);

namespace Players;

use Closure;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Sleep;
use Pterodactyl\Exceptions\Http\Connection\DaemonConnectionException;
use Pterodactyl\Facades\Daemon;
use Pterodactyl\Models\Server;

/**
 * Sends lines to a Java server and knows which of its messages answer them. After ours goes a question that changes nothing and holds a word nobody
 * used before; the game answers in turn, so when that word comes back, everything before it has been done. When it does not come back in time, nobody
 * knows how it went: a late answer is never taken for the answer to something else.
 */
final class Talk
{
    /** The word at the end, as it comes back. */
    private const string END = '/^(?:Storage |No bossbar exists with the ID \'|Entity \')byp[:_]([0-9a-f]{10})\b/';

    /** @param  int  $version  the game's own number for its version (DataVersion), 0: older than 1.9 or not known */
    public function __construct(private readonly Server $server, private readonly int $version) {}

    /**
     * @param  list<string>  $lines
     * @return list<string>|null what the server said to them, null when it did not get that far in time
     */
    public function say(array $lines, float $seconds = 5): ?array
    {
        $word = bin2hex(random_bytes(5));
        $sent = [...$lines, $this->end($word)];

        return self::alone($this->server, function () use ($sent, $word, $seconds): ?array {
            $daemon = Daemon::server($this->server);
            $before = $daemon->logs();
            try {
                $daemon->commands($sent);
            } catch (DaemonConnectionException $problem) {
                throw $problem->getStatusCode() === 502 ? new Refused('offline') : $problem;
            }
            $until = microtime(true) + $seconds;
            for ($wait = 120; microtime(true) < $until; $wait = min(600, $wait + 80)) {
                Sleep::for($wait)->milliseconds();
                try {
                    $said = self::between(Console::after($before, $daemon->logs()), $sent, $word);
                } catch (DaemonConnectionException) {
                    return null;
                }
                if ($said !== null) {
                    return $said;
                }
            }

            return null;
        });
    }

    /** One at a time for a server, whoever presses. @template T @param  Closure(): T  $work @return T */
    public static function alone(Server $server, Closure $work): mixed
    {
        try {
            return Cache::lock("players:$server->uuid:talk", 30)->block(12, $work);
        } catch (LockTimeoutException) {
            throw new Refused('busy', 409);
        }
    }

    /**
     * What was said to our lines: after the end of somebody else's, before our own.
     *
     * @param  list<string>  $lines  as the node gives them
     * @param  list<string>  $sent
     * @return list<string>|null
     */
    public static function between(array $lines, array $sent, string $word): ?array
    {
        $said = [];
        foreach ($lines as $line) {
            $plain = Visits::bare($line);
            // The console repeats what was typed.
            if ($plain === '' || in_array(ltrim($plain, '>/ '), $sent, true)) {
                continue;
            }
            if (! Visits::stamped($plain)) {
                // The rest of a message that holds a new line, such as a page of a book. Behind any other it is what somebody just typed.
                $said !== [] && str_contains($said[array_key_last($said)], ' has the following entity data: ') && $said[array_key_last($said)] .= "\n$plain";

                continue;
            }
            $message = Visits::message($line);
            if (preg_match(self::END, $message, $end) === 1) {
                if ($end[1] === $word) {
                    return $said;
                }
                $said = [];
            } else {
                $said[] = $message;
            }
        }

        return null;
    }

    private function end(string $word): string
    {
        return match (true) {
            $this->version >= 2225 => "data get storage byp:$word",
            $this->version >= 1519 => "bossbar get byp:$word max",
            default => "testfor byp_$word",
        };
    }
}
