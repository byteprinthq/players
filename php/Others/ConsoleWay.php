<?php

declare(strict_types=1);

namespace Players\Others;

use Illuminate\Support\Facades\Cache;
use Players\Console;
use Players\Refused;
use Pterodactyl\Exceptions\Http\Connection\DaemonConnectionException;
use Pterodactyl\Facades\Daemon;
use Pterodactyl\Models\Server;

/** The console the panel has. Many eggs hand its lines on to the game's own remote control, so no port has to be open. */
final class ConsoleWay implements Way
{
    public function __construct(private readonly Server $server, private readonly ?string $strip = null) {}

    public function ask(string $command, callable $done): array
    {
        // Two questions at once would read each other's answers.
        return Cache::lock("players:{$this->server->uuid}:console", 20)->block(12, function () use ($command, $done): array {
            $daemon = Daemon::server($this->server);
            $before = $this->lines();
            try {
                $daemon->commands($command);
            } catch (DaemonConnectionException $problem) {
                throw $problem->getStatusCode() === 502 ? new Refused('offline') : $problem;
            }
            $new = [];
            $now = [];
            for ($try = 0, $quiet = 0; $try < 10; $try++) {
                usleep(300_000);
                try {
                    $now = $this->lines();
                } catch (DaemonConnectionException) {
                    break;
                }
                // The console repeats what was typed. That is not an answer.
                $fresh = array_values(array_filter(Console::after($before, $now), fn (string $one): bool => ltrim(trim($one), '> ') !== $command));
                $quiet = count($fresh) === count($new) && $new !== [] ? $quiet + 1 : 0;
                $new = $fresh;
                if ($done($new) || $quiet >= 3) {
                    break;
                }
            }

            return $new !== [] ? $new : array_values(array_filter(self::repeated($now), fn (string $one): bool => ltrim(trim($one), '> ') !== $command));
        });
    }

    /**
     * A quiet server can hold nothing but the same answer again and again: the newest one then looks like no news.
     * Only a full, evenly repeating console counts; its last two rounds hold one whole answer.
     *
     * @param  list<string>  $lines
     * @return list<string>
     */
    public static function repeated(array $lines): array
    {
        $count = count($lines);
        for ($round = 1; $count >= 90 && $round <= 40; $round++) {
            if (array_slice($lines, $round) === array_slice($lines, 0, -$round)) {
                return array_slice($lines, -2 * $round);
            }
        }

        return [];
    }

    /** @return list<string> */
    private function lines(): array
    {
        return Answers::plain(array_values(array_map(strval(...), Daemon::server($this->server)->logs(100))), $this->strip);
    }
}
