<?php

declare(strict_types=1);

namespace Players;

use RuntimeException;

/**
 * Reads the game's data as it is written in the console: {count: 1, Slot: 0b, id: "minecraft:dirt"}. It becomes the same as what Nbt makes of a file.
 * Players put names and books into it, so depth and number of values have a limit. Something cut off is an error and never half an answer.
 */
final class Snbt
{
    private const int DEEP = 128;

    private const int VALUES = 100_000;

    private int $at = 0;

    private int $values = 0;

    private function __construct(private readonly string $text) {}

    public static function read(string $text): mixed
    {
        $reader = new self(trim($text));
        $value = $reader->value(0);
        $reader->space();

        return $reader->at === strlen($reader->text) ? $value : throw new RuntimeException('More than one value.');
    }

    private function value(int $depth): mixed
    {
        if (++$this->values > self::VALUES || $depth > self::DEEP) {
            throw new RuntimeException('Too much data.');
        }
        $this->space();

        return match ($this->text[$this->at] ?? '') {
            '{' => $this->compound($depth),
            '[' => $this->list($depth),
            '"', "'" => $this->quoted(),
            '' => throw new RuntimeException('Cut off.'),
            default => self::plain($this->word()),
        };
    }

    /** @return array<string, mixed> */
    private function compound(int $depth): array
    {
        $this->at++;
        $all = [];
        while (! $this->next('}')) {
            if ($all !== [] && ! $this->next(',')) {
                throw new RuntimeException('Cut off.');
            }
            $this->space();
            $name = in_array($this->text[$this->at] ?? '', ['"', "'"], true) ? $this->quoted() : $this->word();
            if (! $this->next(':')) {
                throw new RuntimeException('Cut off.');
            }
            $all[$name] = $this->value($depth + 1);
        }

        return $all;
    }

    /** @return list<mixed> */
    private function list(int $depth): array
    {
        $this->at++;
        // Rows of numbers say their kind first: [I; 1, 2]
        if (preg_match('/\G\s*[BIL];/', $this->text, $kind, 0, $this->at) === 1) {
            $this->at += strlen($kind[0]);
        }
        $all = [];
        while (! $this->next(']')) {
            if ($all !== [] && ! $this->next(',')) {
                throw new RuntimeException('Cut off.');
            }
            $all[] = $this->value($depth + 1);
        }

        return $all;
    }

    private function quoted(): string
    {
        $mark = $this->text[$this->at++];
        $out = '';
        while (true) {
            $length = strcspn($this->text, "\\$mark", $this->at);
            $out .= substr($this->text, $this->at, $length);
            $this->at += $length;
            $sign = $this->text[$this->at++] ?? throw new RuntimeException('Cut off.');
            if ($sign === $mark) {
                return $out;
            }
            $next = $this->text[$this->at++] ?? throw new RuntimeException('Cut off.');
            if (($next === 'u' || $next === 'x') && preg_match($next === 'u' ? '/\G[0-9a-fA-F]{4}/' : '/\G[0-9a-fA-F]{2}/', $this->text, $code, 0, $this->at) === 1) {
                $this->at += strlen($code[0]);
                $out .= (string) mb_chr((int) hexdec($code[0]));
            } else {
                $out .= ['n' => "\n", 't' => "\t", 'r' => "\r", 'b' => "\x08", 'f' => "\f", 's' => ' '][$next] ?? $next;
            }
        }
    }

    private function word(): string
    {
        $length = strcspn($this->text, " \t\r\n,:{}[]\"'", $this->at);
        if ($length === 0) {
            throw new RuntimeException('Not data of the game.');
        }
        $this->at += $length;

        return substr($this->text, $this->at - $length, $length);
    }

    private static function plain(string $word): string|int|float
    {
        return match (true) {
            preg_match('/^[+-]?\d{1,19}[bslBSL]?$/D', $word) === 1 => (int) $word,
            preg_match('/^[+-]?(?:\d+\.?\d*|\.\d+)(?:[eE][+-]?\d+)?[fdFD]?$/D', $word) === 1 => is_finite((float) $word) ? (float) $word : 0.0,
            $word === 'true' => 1,
            $word === 'false' => 0,
            default => $word,
        };
    }

    private function next(string $sign): bool
    {
        $this->space();
        if (($this->text[$this->at] ?? '') !== $sign) {
            return false;
        }
        $this->at++;

        return true;
    }

    private function space(): void
    {
        $this->at += strspn($this->text, " \t\r\n", $this->at);
    }
}
