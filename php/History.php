<?php

declare(strict_types=1);

namespace Players;

use Illuminate\Support\Facades\Cache;
use Pterodactyl\Models\Server;

/** Who came and went, read from the logs. Each finished log is read once and its result kept. */
final class History
{
    private const int PACKED = 40;

    private const int BYTES = 48_000_000;

    private readonly Files $files;

    public function __construct(private readonly Server $server)
    {
        $this->files = new Files($server);
    }

    /** @return array{day: string|null, days: list<string>, visits: list<array<string, mixed>>, most: int, whole: bool} */
    public function day(?string $day, bool $running): array
    {
        $logs = $this->logs();
        $whole = true;
        $now = isset($logs['latest.log']) ? $this->read('latest.log', $logs['latest.log'], microtime(true) + 10, $whole) : null;
        $days = array_filter(array_map(self::dayOf(...), array_keys($logs)));
        foreach ($now === null ? [] : [$now['first'], substr($now['last'], 0, 10)] as $one) {
            $days[] = $one;
        }
        $days = array_values(array_unique($days));
        rsort($days);
        $day ??= $days[0] ?? null;
        if ($day === null) {
            return ['day' => null, 'days' => [], 'visits' => [], 'most' => 0, 'whole' => true];
        }
        // Somebody can have come the evening before.
        $before = gmdate('Y-m-d', (int) strtotime("$day UTC") - 86_400);
        $wanted = array_filter($logs, fn (string $name): bool => $name === 'latest.log' || in_array(self::dayOf($name), [$day, $before], true), ARRAY_FILTER_USE_KEY);
        [$visits, $complete] = $this->several($wanted, $running);
        $found = [];
        foreach ($visits as $visit) {
            if ($visit['from'] > "{$day}T23:59:59" || $visit['to'] < "{$day}T00:00:00") {
                continue;
            }
            $found[] = ['before' => $visit['from'] < "{$day}T00:00:00", 'after' => $visit['to'] > "{$day}T23:59:59",
                'from' => max($visit['from'], "{$day}T00:00:00"), 'to' => min($visit['to'], "{$day}T23:59:59")] + $visit;
        }
        usort($found, fn (array $a, array $b): int => $a['from'] <=> $b['from']);

        return ['day' => $day, 'days' => array_slice($days, 0, 400), 'visits' => array_slice($found, 0, 2000), 'most' => self::most($found), 'whole' => $whole && $complete && count($found) <= 2000];
    }

    /** The newest visits of one person. @return list<array<string, mixed>> */
    public function person(string $name, bool $running): array
    {
        [$visits] = $this->several(array_slice($this->logs(), 0, 8, true), $running, 6);
        $mine = array_values(array_filter($visits, fn (array $visit): bool => strcasecmp((string) $visit['name'], $name) === 0));
        usort($mine, fn (array $a, array $b): int => $b['from'] <=> $a['from']);

        return array_slice($mine, 0, 8);
    }

    /**
     * Joins what several logs say about one stay: a running server begins a new log at midnight.
     *
     * @param  list<array{first: string, last: string, ahead: int, rolled: bool, visits: list<array<string, mixed>>}>  $logs  oldest first
     * @return list<array<string, mixed>>
     */
    public static function joined(array $logs): array
    {
        $all = [];
        $open = [];
        foreach ($logs as $log) {
            $carried = $log['rolled'] ? $open : [];
            $open = [];
            foreach ($log['visits'] as $visit) {
                $at = $carried[$visit['name']] ?? null;
                unset($carried[$visit['name']]);
                if ($at !== null && ! $visit['came']) {
                    $all[$at]['to'] = $visit['to'];
                    $all[$at]['end'] = $visit['end'];
                } else {
                    $all[] = $visit;
                    $at = array_key_last($all);
                }
                if ($visit['end'] === 'open') {
                    $open[$visit['name']] = $at;
                }
            }
            // Not a word about them: they stayed all the time.
            foreach ($carried as $name => $at) {
                $all[$at]['to'] = $log['last'];
                $open[$name] = $at;
            }
        }
        // Only who is still there at the end of the last log can be there now.
        foreach ($all as $at => $visit) {
            if ($visit['end'] === 'open' && ! in_array($at, $open, true)) {
                $all[$at]['end'] = 'cut';
            }
        }

        return $all;
    }

    /** How many were there at the same time at most. @param  list<array<string, mixed>>  $visits */
    public static function most(array $visits): int
    {
        $steps = [];
        foreach ($visits as $visit) {
            $steps[] = [$visit['from'], 1];
            $steps[] = [$visit['to'], -1];
        }
        // Who leaves in the second another one comes was not there together with them.
        usort($steps, fn (array $a, array $b): int => $a[0] <=> $b[0] ?: $a[1] <=> $b[1]);
        $now = $most = 0;
        foreach ($steps as [, $step]) {
            $most = max($most, $now += $step);
        }

        return $most;
    }

    /** The day in the name of a finished log. */
    public static function dayOf(string $name): ?string
    {
        return preg_match('/^(\d{4}-\d\d-\d\d)-\d+\.log(\.gz)?$/D', $name, $part) === 1 && strtotime($part[1]) !== false ? $part[1] : null;
    }

    /** @return array<string, array{size: int, changed: int, folder: bool}> newest first */
    private function logs(): array
    {
        $logs = array_filter($this->files->in('/logs') ?? [], fn (array $file, string $name): bool => ! $file['folder'] && ($name === 'latest.log' || self::dayOf($name) !== null), ARRAY_FILTER_USE_BOTH);
        uksort($logs, fn (string $a, string $b): int => $a === 'latest.log' ? -1 : ($b === 'latest.log' ? 1 : strnatcmp($b, $a)));

        return $logs;
    }

    /**
     * @param  array<string, array{size: int, changed: int, folder: bool}>  $logs  newest first
     * @return array{list<array<string, mixed>>, bool}
     */
    private function several(array $logs, bool $running, int $seconds = 12): array
    {
        $until = microtime(true) + $seconds;
        $whole = count($logs) <= self::PACKED;
        $read = [];
        foreach (array_slice($logs, 0, self::PACKED, true) as $name => $file) {
            if (microtime(true) > $until) {
                $whole = false;
                break;
            }
            $complete = true;
            $found = $this->read($name, $file, $until, $complete);
            $whole = $whole && $complete;
            if ($found !== null) {
                array_unshift($read, $found);
            }
        }
        $all = self::joined($read);
        // A quiet server writes nothing for hours. Who is there now was there until now, by the clock of the log.
        $now = isset($logs['latest.log']) && $running ? gmdate('Y-m-d\TH:i:s', time() + (end($read)['ahead'] ?? 0)) : null;
        foreach ($all as $at => $visit) {
            if ($visit['end'] === 'open') {
                $all[$at] = $now === null ? ['end' => 'cut'] + $visit : ['to' => max($visit['to'], $now)] + $visit;
            }
        }

        return [$all, $whole];
    }

    /**
     * @param  array{size: int, changed: int, folder: bool}  $file
     * @return array{first: string, last: string, ahead: int, rolled: bool, visits: list<array<string, mixed>>}|null
     */
    private function read(string $name, array $file, float $until, bool &$whole): ?array
    {
        $key = "players:{$this->server->uuid}:log:".md5("$name|{$file['size']}|{$file['changed']}");
        $known = Cache::get($key);
        if ($known !== null) {
            $whole = $known['whole'];

            return $known['found'];
        }
        $visits = new Visits;
        try {
            $whole = $this->files->lines("/logs/$name", $visits->feed(...), self::BYTES, $until);
        } catch (Refused) {
            $whole = false;
        }
        $found = $visits->finish(self::dayOf($name), $file['changed']);
        Cache::put($key, ['found' => $found, 'whole' => $whole], $name === 'latest.log' ? 600 : ($whole ? 604_800 : 60));

        return $found;
    }
}
