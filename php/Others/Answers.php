<?php

declare(strict_types=1);

namespace Players\Others;

/** Reads what a game printed. What it cannot read it does not guess: the lines are shown as they came. */
final class Answers
{
    private const int LINE = 600;

    /** Without colours and the time in front. @param list<string> $lines @return list<string> */
    public static function plain(array $lines, ?string $strip = null): array
    {
        $all = [];
        foreach ($lines as $line) {
            $line = (string) preg_replace('/\e\[[0-9;?]*[ -\/]*[@-~]/', '', mb_scrub((string) $line, 'UTF-8'));
            $line = str_replace(["\r", "\0"], '', $line);
            if ($strip !== null) {
                $line = (string) preg_replace(Profiles::regex($strip), '', $line, 1);
            }
            foreach (explode("\n", $line) as $one) {
                $all[] = mb_substr($one, 0, self::LINE);
            }
        }

        return $all;
    }

    /** Lines for the page: addresses of people and anything about passwords are taken out. @param list<string> $lines @return list<string> */
    public static function shown(array $lines): array
    {
        $lines = array_values(array_filter($lines, fn (string $one): bool => trim($one) !== '' && preg_match('/passw|token|secret|licen[sc]e.?key/i', $one) !== 1));

        return array_map(fn (string $one): string => mb_substr((string) preg_replace(['/\b\d{1,3}(\.\d{1,3}){3}(:\d+)?\b/', '/\b([0-9a-f]{1,4}:){4,7}[0-9a-f]{1,4}\b/i'], '(address)', $one), 0, 300), array_slice($lines, -40));
    }

    /**
     * @param  array<string, mixed>  $list  the "list" of a profile
     * @param  list<string>  $lines  plain lines
     * @return array{how: 'ok'|'raw'|'silent', people: list<array<string, mixed>>, count: int|null, done: bool}
     */
    public static function people(array $list, array $lines): array
    {
        if (isset($list['json'])) {
            return self::json($list['json'], $lines);
        }
        $match = fn (string $key, string $line): ?array => isset($list[$key]) && preg_match(Profiles::regex($list[$key]), $line, $part) === 1 ? $part : null;
        $people = [];
        $count = null;
        $head = $end = $empty = false;
        foreach ($lines as $line) {
            // A second answer to the same question starts over at its head.
            if ($match('header', $line) !== null) {
                [$head, $people] = [true, []];
            }
            // The number may stand before the names or after them.
            if (($part = $match('count', $line)) !== null) {
                $count = (int) ($part['count'] ?? 0);
            } elseif ($match('empty', $line) !== null) {
                $empty = true;
            } elseif ($match('end', $line) !== null) {
                $end = true;
                if ($head) {
                    break;
                }
            } elseif (($part = $match('line', $line)) !== null) {
                $one = self::person($part);
                // The same person twice is the same answer read twice.
                $one !== null && $people[($one['id'] ?? '')."\n".$one['name']."\n".($one['slot'] ?? '')] = $one;
            }
        }
        $people = array_values(array_slice($people, 0, 500));
        $read = $people !== [] || $empty || $head || $count === 0;
        $done = $empty || $end || ($count !== null && count($people) >= $count) || (! isset($list['count']) && ! isset($list['end']) && $people !== []);

        return ['how' => ! isset($list['line']) ? (self::shown($lines) === [] ? 'silent' : 'raw') : ($read ? 'ok' : (self::shown($lines) === [] ? 'silent' : 'raw')),
            'people' => $people, 'count' => $count ?? ($read ? count($people) : null), 'done' => $done];
    }

    /** @param  array<int|string, string>  $part  @return array<string, mixed>|null */
    private static function person(array $part): ?array
    {
        $name = trim((string) ($part['name'] ?? ''));
        $id = (string) ($part['id'] ?? '') !== '' ? $part['id'] : ((string) ($part['uid'] ?? '') !== '' ? $part['uid'] : (string) ($part['id2'] ?? ''));
        if ($name === '' && $id === '') {
            return null;
        }

        return ['name' => mb_substr($name !== '' ? $name : $id, 0, 80), 'id' => $id !== '' ? $id : null, 'slot' => isset($part['slot']) && $part['slot'] !== '' ? (string) $part['slot'] : null,
            'ping' => isset($part['ping']) && $part['ping'] !== '' ? (int) $part['ping'] : null, 'character' => isset($part['character']) && $part['character'] !== '' ? $part['character'] : null];
    }

    /**
     * A JSON list that may stand between other lines.
     *
     * @param  array<string, string>  $map
     * @param  list<string>  $lines
     * @return array{how: 'ok'|'raw'|'silent', people: list<array<string, mixed>>, count: int|null, done: bool}
     */
    private static function json(array $map, array $lines): array
    {
        $text = implode("\n", $lines);
        for ($at = strrpos($text, '['), $tries = 0; $at !== false && $tries < 200; $at = $at > 0 ? strrpos($text, '[', $at - strlen($text) - 1) : false, $tries++) {
            for ($end = strrpos($text, ']'); $end !== false && $end > $at; $end = strrpos($text, ']', $end - strlen($text) - 1)) {
                $rows = json_decode(substr($text, $at, $end - $at + 1), true, 8);
                if (is_array($rows) && array_is_list($rows) && ($rows === [] || isset($rows[0][$map['id']]))) {
                    $people = [];
                    foreach (array_slice($rows, 0, 500) as $row) {
                        $id = (string) ($row[$map['id']] ?? '');
                        $id !== '' && $people[] = ['name' => mb_substr((string) ($row[$map['name']] ?? $id), 0, 80), 'id' => $id, 'slot' => null, 'character' => null,
                            'ping' => isset($row[$map['ping'] ?? '']) ? (int) $row[$map['ping']] : null, 'seconds' => isset($row[$map['seconds'] ?? '']) ? (int) $row[$map['seconds']] : null];
                    }

                    return ['how' => 'ok', 'people' => $people, 'count' => count($people), 'done' => true];
                }
                if ($end === 0) {
                    break;
                }
            }
        }

        return ['how' => self::shown($lines) === [] ? 'silent' : 'raw', 'people' => [], 'count' => null, 'done' => false];
    }

    /**
     * Entries of a list file or of a command that prints one, line by line.
     *
     * @param  list<string>  $lines
     * @return list<array{id: string|null, name: string|null, reason: string|null, until: string|null, num: string|null}>
     */
    public static function entries(string $pattern, array $lines): array
    {
        $all = [];
        foreach ($lines as $line) {
            if (preg_match(Profiles::regex($pattern), $line, $part) === 1) {
                $one = [];
                foreach (['id', 'name', 'reason', 'until', 'num'] as $key) {
                    $one[$key] = isset($part[$key]) && trim($part[$key]) !== '' ? mb_substr(trim($part[$key]), 0, 200) : null;
                }
                ($one['id'] ?? $one['name']) !== null && $all[] = $one;
                if (count($all) >= 2000) {
                    break;
                }
            }
        }

        return $all;
    }
}
