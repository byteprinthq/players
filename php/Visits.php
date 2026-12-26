<?php

declare(strict_types=1);

namespace Players;

/**
 * Reads a log line by line and notes who came and went. A log has times but no days, so days are counted from its first line.
 * What people write in the chat starts with their name in brackets and is never taken for a message of the server.
 */
final class Visits
{
    private const string LINE = '/^\[(?:\d{1,2}\w{3}\d{4} |\d{4}-\d\d-\d\d )?(\d\d):(\d\d):(\d\d)(?:[.,]\d+)?(?: [A-Z]+)?\](?: ?\[[^\]]*\])*:? (.*)$/D';

    /** Minecraft 26.4 writes this before every message of its own: who came and went, and what a command answers. */
    private const string SYSTEM = 'System chat: ';

    private const int DAY = 86_400;

    private const int MOST = 20_000;

    /** @var array<string, int> who is there, since when */
    private array $open = [];

    /** @var list<array{0: string, 1: int, 2: int, 3: string, 4: bool}> name, from, to, how it ended, whether the log saw them come */
    private array $done = [];

    /** @var array<string, true> */
    private array $gone = [];

    private int $day = 0;

    private int $clock = -1;

    private int $begin = 0;

    /** At midnight a running server begins a new log. Then people are there of whom this log never said that they came. */
    private bool $fresh = false;

    public function feed(string $line): void
    {
        if (strlen($line) > 2000 || preg_match(self::LINE, self::bare($line), $part) !== 1) {
            return;
        }
        $clock = (int) $part[1] * 3600 + (int) $part[2] * 60 + (int) $part[3];
        // Lines of several threads can be a little out of order; only a real jump back is a new day.
        if ($this->clock - $clock > 3600) {
            $this->day++;
        }
        $this->begin = $this->clock < 0 ? $clock : $this->begin;
        $this->clock = $clock;
        $now = $this->now();
        $text = self::own($part[4]);
        if (preg_match('/^(\.?\w{1,16}) (?:\(formerly known as [^)]*\) )?joined the game$/D', $text, $who) || preg_match('/^(\.?\w{1,16})\[[^\]]*\] logged in with entity id /', $text, $who)) {
            $this->open[$who[1]] ??= $now;
        } elseif (preg_match('/^(\.?\w{1,16}) (?:left the game$|lost connection: )/', $text, $who) || preg_match('/^(?:Kicked|Banned) (\.?\w{1,16}): /', $text, $who)) {
            $this->leave($who[1], $now, 'left');
        } elseif (str_starts_with($text, 'Starting minecraft server')) {
            $this->fresh = true;
        } elseif ($text === 'Stopping the server' || $text === 'Stopping server') {
            foreach (array_keys($this->open) as $name) {
                $this->leave((string) $name, $now, 'stopped');
            }
        }
    }

    /**
     * @param  string  $day  the day of the first line, or null when $changed tells the end
     * @return array{first: string, last: string, ahead: int, rolled: bool, visits: list<array{name: string, from: string, to: string, end: string, came: bool}>}|null
     */
    public function finish(?string $day, int $changed): ?array
    {
        if ($this->clock < 0) {
            return null;
        }
        $first = $day !== null ? (int) strtotime("$day 00:00:00 UTC") : self::lastDay($this->clock, $changed) - $this->day * self::DAY;
        foreach ($this->open as $name => $from) {
            $this->done[] = [(string) $name, $from, $this->now(), 'open', true];
        }
        $this->open = [];
        $time = fn (int $seconds): string => gmdate('Y-m-d\TH:i:s', $first + $seconds);
        usort($this->done, fn (array $a, array $b): int => $a[1] <=> $b[1]);

        return [
            'first' => gmdate('Y-m-d', $first),
            'last' => gmdate('Y-m-d\TH:i:s', $first + $this->now()),
            // How far the clock of the log is ahead of UTC, to the quarter of an hour.
            'ahead' => $day !== null ? 0 : (int) round(($first + $this->now() - $changed) / 900) * 900,
            'rolled' => ! $this->fresh,
            'visits' => array_map(fn (array $one): array => ['name' => $one[0], 'from' => $time($one[1]), 'to' => $time($one[2]), 'end' => $one[3], 'came' => $one[4]], $this->done),
        ];
    }

    /** Who is there at the end of the log. @return list<string> */
    public function present(): array
    {
        return array_map(strval(...), array_keys($this->open));
    }

    /** Colours for terminals and the game's own colour signs. */
    public static function bare(string $line): string
    {
        $plain = rtrim((string) preg_replace('/\e\[[0-9;?]*[A-Za-z]|\e[=>]|\x{00A7}./u', '', mb_scrub($line, 'UTF-8')), "\r\n ");
        $back = strrpos($plain, "\r");

        // Paper writes its prompt first, goes back to the beginning of the line and writes over it.
        // Under load it leaves out going back, and the prompt stays in front of the time.
        return (string) preg_replace('/^(?:>\.{0,4})+(?=\[\d\d:\d\d:\d\d)/', '', $back === false ? $plain : substr($plain, $back + 1));
    }

    /** Only at the start of a message: in what people write it stands after their name. */
    private static function own(string $text): string
    {
        return str_starts_with($text, self::SYSTEM) ? substr($text, strlen(self::SYSTEM)) : $text;
    }

    /** Whether a line begins with its time, as every message of a Java server does. */
    public static function stamped(string $line): bool
    {
        return preg_match(self::LINE, $line) === 1;
    }

    /** The message of a line, without time and thread. */
    public static function message(string $line): string
    {
        $line = self::bare($line);
        if (preg_match(self::LINE, $line, $part) === 1) {
            return self::own($part[4]);
        }

        // Bedrock: [2026-12-23 10:11:12:123 INFO] text
        return (string) preg_replace('/^\[[^\]]*\] /', '', $line);
    }

    /** The day whose clock time lies closest to the moment the file was changed: the node writes that in UTC, the log in local time. */
    private static function lastDay(int $clock, int $changed): int
    {
        $day = intdiv($changed, self::DAY) * self::DAY;
        $best = $day;
        foreach ([$day - self::DAY, $day + self::DAY] as $other) {
            if (abs($other + $clock - $changed) < abs($best + $clock - $changed)) {
                $best = $other;
            }
        }

        return $best;
    }

    private function leave(string $name, int $now, string $end): void
    {
        $came = isset($this->open[$name]);
        // Somebody nobody saw come: they were there since before midnight. A second line about the same leaving says nothing new.
        $known = $came || (! $this->fresh && ! isset($this->gone[$name]));
        if ($known && count($this->done) < self::MOST) {
            $this->done[] = [$name, $this->open[$name] ?? $this->begin, $now, $end, $came];
        }
        $this->gone[$name] = true;
        unset($this->open[$name]);
    }

    /** Whether people can be there whom this log does not name. */
    public function rolled(): bool
    {
        return ! $this->fresh;
    }

    private function now(): int
    {
        return $this->day * self::DAY + max(0, $this->clock);
    }
}
