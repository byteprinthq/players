<?php

declare(strict_types=1);

namespace Players;

/** Names and ids. Whatever goes into a command passes through here, so that a name is only ever a name. */
final class Names
{
    /** Java names; one dot in front is how Floodgate marks people from Bedrock. */
    public static function java(string $name): bool
    {
        return preg_match('/^\.?[A-Za-z0-9_]{1,16}$/D', $name) === 1;
    }

    /** Names of Xbox accounts may have spaces and letters of all languages. They stand in quotes in a command. */
    public static function bedrock(string $name): bool
    {
        return mb_strlen($name) <= 20 && preg_match('/^[\p{L}\p{N}](?:[\p{L}\p{M}\p{N} _#-]*[\p{L}\p{M}\p{N}_])?$/Du', $name) === 1;
    }

    public static function fits(string $name, bool $bedrock): bool
    {
        return $bedrock ? self::bedrock($name) : self::java($name);
    }

    public static function isId(string $id): bool
    {
        return preg_match('/^[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}$/D', $id) === 1;
    }

    /** The usual form with dashes and small letters, or null. */
    public static function id(mixed $id): ?string
    {
        $plain = is_string($id) ? strtolower(str_replace('-', '', $id)) : '';

        return preg_match('/^[0-9a-f]{32}$/D', $plain) === 1 ? preg_replace('/^(.{8})(.{4})(.{4})(.{4})(.{12})$/', '$1-$2-$3-$4-$5', $plain) : null;
    }

    /** The id a server gives when it does not ask Mojang (online-mode=false). */
    public static function offlineId(string $name): string
    {
        $raw = md5("OfflinePlayer:$name", true);
        $raw[6] = chr(ord($raw[6]) & 0x0F | 0x30);
        $raw[8] = chr(ord($raw[8]) & 0x3F | 0x80);

        return (string) self::id(bin2hex($raw));
    }

    /** Only accounts at Mojang have a skin there: their ids are random ones (version 4). */
    public static function atMojang(string $id): bool
    {
        return self::isId($id) && $id[14] === '4';
    }

    /** Floodgate writes the Xbox number into the second half of an empty id. */
    public static function fromBedrock(string $id): bool
    {
        return str_starts_with($id, '00000000-0000-0000-');
    }

    /** A line somebody typed: one line, no signs that steer, not longer than the game shows. */
    public static function line(string $text, int $most = 200): string
    {
        $text = trim((string) preg_replace('/\s+/u', ' ', $text));
        if (preg_match('/[\p{Cc}\p{Cs}\x{2028}\x{2029}§]/u', $text) === 1 || ! mb_check_encoding($text, 'UTF-8') || mb_strlen($text) > $most) {
            throw new Refused('text', 422);
        }

        return $text;
    }
}
