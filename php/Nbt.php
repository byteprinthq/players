<?php

declare(strict_types=1);

namespace Players;

use RuntimeException;

/**
 * Reads the game's binary files (NBT, Java Edition). The files come from a server somebody else writes to, so nothing in them is
 * trusted: the unpacked size, the depth, the number of values and every length have a limit.
 */
final class Nbt
{
    public const int UNPACKED = 8 * 1024 * 1024;

    private const int DEEP = 512;

    private const int VALUES = 100_000;

    /** What one value of a kind takes at least, so that a wrong length is seen before anything is built. */
    private const array LEAST = [1 => 1, 2 => 2, 3 => 4, 4 => 8, 5 => 4, 6 => 8, 7 => 4, 8 => 2, 9 => 5, 10 => 1, 11 => 4, 12 => 4];

    private int $at = 0;

    private int $values = 0;

    private function __construct(private readonly string $raw) {}

    /**
     * @param  array<string, mixed>|null  $only  the names that are wanted, as deep as needed: ['Data' => ['spawn' => true]]; '*' stands for every name; null: all
     * @return array<string, mixed>
     */
    public static function read(string $file, ?array $only = null, int $most = self::UNPACKED): array
    {
        $reader = new self(self::unpack($file, $most));
        if ($reader->byte() !== 10) {
            throw new RuntimeException('This is not a file of the game.');
        }
        $reader->skip(8);

        return $reader->compound($only, 1);
    }

    /** Unpacks step by step and stops at the limit, so that a small file cannot fill the memory. */
    public static function unpack(string $file, int $most = self::UNPACKED): string
    {
        $gzip = str_starts_with($file, "\x1f\x8b");
        if (! $gzip && ! (str_starts_with($file, "\x78") && strlen($file) > 2 && (ord($file[0]) * 256 + ord($file[1])) % 31 === 0)) {
            return strlen($file) <= $most ? $file : throw new RuntimeException('The file is too large.');
        }
        $context = inflate_init($gzip ? ZLIB_ENCODING_GZIP : ZLIB_ENCODING_DEFLATE);
        $out = '';
        foreach (str_split($file, 1024) as $part) {
            $more = @inflate_add($context, $part);
            if ($more === false) {
                throw new RuntimeException('The file is damaged.');
            }
            $out .= $more;
            if (strlen($out) > $most) {
                throw new RuntimeException('The file is too large.');
            }
            if (inflate_get_status($context) === ZLIB_STREAM_END) {
                return $out;
            }
        }
        throw new RuntimeException('The file is cut off.');
    }

    /**
     * @param  array<string, mixed>|null  $only
     * @return array<string, mixed>
     */
    private function compound(?array $only, int $depth): array
    {
        $found = [];
        while (($kind = $this->byte()) !== 0) {
            $name = $this->text();
            $wanted = $only[$name] ?? $only['*'] ?? null;
            if ($only !== null && $wanted === null) {
                $this->skip($kind, $depth);
            } else {
                $found[$name] = $this->value($kind, is_array($wanted) ? $wanted : null, $depth);
            }
        }

        return $found;
    }

    /** @param  array<string, mixed>|null  $only */
    private function value(int $kind, ?array $only, int $depth): mixed
    {
        if (++$this->values > self::VALUES) {
            throw new RuntimeException('The file holds too many values.');
        }

        return match ($kind) {
            1 => ($byte = $this->byte()) > 127 ? $byte - 256 : $byte,
            2 => ($short = unpack('n', $this->take(2))[1]) > 32767 ? $short - 65536 : $short,
            3 => $this->int(),
            4 => unpack('J', $this->take(8))[1],
            5 => self::finite(unpack('G', $this->take(4))[1]),
            6 => self::finite(unpack('E', $this->take(8))[1]),
            7 => $this->take($this->size(1)),
            8 => $this->text(),
            9 => $this->list($depth),
            10 => $this->compound($only, $this->deeper($depth)),
            11 => $this->numbers(4),
            12 => $this->numbers(8),
            default => throw new RuntimeException('The file is damaged.'),
        };
    }

    /** @return list<mixed> */
    private function list(int $depth): array
    {
        $kind = $this->byte();
        $count = $this->size(self::LEAST[$kind] ?? 0);
        $deeper = $this->deeper($depth);
        $all = [];
        for ($n = 0; $n < $count; $n++) {
            $all[] = $this->value($kind, null, $deeper);
        }

        return $all;
    }

    /** @return list<int> */
    private function numbers(int $size): array
    {
        $count = $this->size($size);
        $this->values += $count;
        if ($this->values > self::VALUES) {
            throw new RuntimeException('The file holds too many values.');
        }
        $all = [];
        for ($n = 0; $n < $count; $n++) {
            $all[] = $size === 4 ? $this->int() : unpack('J', $this->take(8))[1];
        }

        return $all;
    }

    private function skip(int $kind, int $depth = 1): void
    {
        switch ($kind) {
            case 1: case 2: case 3: case 4: case 5: case 6:
                $this->take(self::LEAST[$kind]);
                break;
            case 7: case 11: case 12:
                $size = [7 => 1, 11 => 4, 12 => 8][$kind];
                $this->take($this->size($size) * $size);
                break;
            case 8:
                $this->take(unpack('n', $this->take(2))[1]);
                break;
            case 9:
                $inner = $this->byte();
                $count = $this->size(self::LEAST[$inner] ?? 0);
                $deeper = $this->deeper($depth);
                for ($n = 0; $n < $count; $n++) {
                    $this->skip($inner, $deeper);
                }
                break;
            case 10:
                $deeper = $this->deeper($depth);
                while (($inner = $this->byte()) !== 0) {
                    $this->skip(8);
                    $this->skip($inner, $deeper);
                }
                break;
            default:
                throw new RuntimeException('The file is damaged.');
        }
    }

    private function deeper(int $depth): int
    {
        return $depth < self::DEEP ? $depth + 1 : throw new RuntimeException('The file is nested too deep.');
    }

    /** A length in front of values that take at least $each bytes: more than the rest of the file cannot be true. */
    private function size(int $each): int
    {
        $count = $this->int();
        // Some versions write empty lists with a length below zero.
        if ($count <= 0) {
            return 0;
        }

        return $each > 0 && $count * $each <= strlen($this->raw) - $this->at ? $count : throw new RuntimeException('The file is damaged.');
    }

    private function byte(): int
    {
        return ord($this->take(1));
    }

    private function int(): int
    {
        $number = unpack('N', $this->take(4))[1];

        return $number > 0x7FFFFFFF ? $number - 0x100000000 : $number;
    }

    private function take(int $length): string
    {
        if ($length > strlen($this->raw) - $this->at) {
            throw new RuntimeException('The file is cut off.');
        }
        $part = substr($this->raw, $this->at, $length);
        $this->at += $length;

        return $part;
    }

    /** Java writes the zero and everything above U+FFFF in a way of its own. */
    private function text(): string
    {
        $text = $this->take(unpack('n', $this->take(2))[1]);
        if (preg_match('/[\x80-\xff]/', $text) !== 1) {
            return $text;
        }
        $text = str_replace("\xC0\x80", "\0", $text);
        $text = (string) preg_replace_callback('/\xED([\xA0-\xAF])([\x80-\xBF])\xED([\xB0-\xBF])([\x80-\xBF])/', function (array $pair): string {
            [, $a, $b, $c, $d] = array_map(fn (string $one): int => ord($one[0]), $pair);

            return (string) mb_chr(0x10000 + ((($a & 0x0F) << 6 | $b & 0x3F) << 10 | ($c & 0x0F) << 6 | $d & 0x3F));
        }, $text);

        return mb_scrub($text, 'UTF-8');
    }

    private static function finite(float $number): float
    {
        return is_finite($number) ? $number : 0.0;
    }
}
