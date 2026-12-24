<?php

declare(strict_types=1);

namespace Players\Others;

use Players\Refused;

/** Builds one command from a template. Whatever a person or a game wrote passes through here, so that it can only be a value. */
final class Line
{
    private const int MOST = 500;

    /**
     * A part in [brackets] is left out when a value in it is empty.
     *
     * @param  array<string, string>  $values
     * @param  array<string, mixed>  $profile
     */
    public static function of(string $template, array $values, array $profile): string
    {
        $template = (string) preg_replace_callback('/\[([^\[\]]*)\]/', function (array $part) use ($values): string {
            preg_match_all('/\{(\w+)\}/', $part[1], $needs);

            return array_any($needs[1], fn (string $one): bool => ($values[$one] ?? '') === '') ? '' : $part[1];
        }, $template);
        $line = (string) preg_replace_callback('/(.?)\{(\w+)\}(?=(.?))/', function (array $part) use ($values, $profile): string {
            [, $before, $key, $after] = $part;

            return $before.self::value($key, (string) ($values[$key] ?? ''), $before === '"' && $after === '"', $profile);
        }, $template);
        if (mb_strlen($line) > self::MOST || preg_match('/[\p{Cc}\x{2028}\x{2029}]/u', $line) === 1) {
            throw new Refused('text', 422);
        }

        return trim($line);
    }

    /** @param  array<string, mixed>  $profile */
    private static function value(string $key, string $value, bool $quoted, array $profile): string
    {
        $word = in_array($key, ['name', 'id'], true) ? 'name' : 'text';
        // A quote or a backslash could end the quotes, and more: the signs this game splits its line at.
        $forbidden = '"\\'.($profile['forbid'] ?? '');
        if (! mb_check_encoding($value, 'UTF-8') || preg_match('/[\p{Cc}\p{Cs}\x{2028}\x{2029}]/u', $value) === 1 || strpbrk($value, $forbidden) !== false) {
            throw new Refused($word === 'name' ? 'unsafe_name' : 'unsafe_text', 422);
        }
        if (in_array($key, ['name', 'id', 'slot', 'num'], true)) {
            if ($value === '') {
                throw new Refused('unsafe_name', 422);
            }
            // Without quotes a space would begin the next value.
            if (! $quoted && preg_match('/\s/u', $value) === 1 && ! ($profile['spaces'] ?? false)) {
                throw new Refused('space_name', 422);
            }
        }
        if ($key === 'text' && ($profile['underscores'] ?? false)) {
            $value = (string) preg_replace('/\s+/u', '_', $value);
        }

        return $value;
    }
}
