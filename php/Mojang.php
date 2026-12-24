<?php

declare(strict_types=1);

namespace Players;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Throwable;

/** Ids, names and faces from Mojang's own servers. Asked rarely: every answer is kept, and all of the panel together asks at most 60 times a minute. */
final class Mojang
{
    private const string LOOKUP = 'https://api.minecraftservices.com/minecraft/profile/lookup/name/';

    private const string PROFILE = 'https://sessionserver.mojang.com/session/minecraft/profile/';

    /** @return array{id: string, name: string}|null null: nobody has this name */
    public static function person(string $name): ?array
    {
        if (preg_match('/^\w{1,16}$/D', $name) !== 1) {
            return null;
        }
        $key = 'players:mojang:name:'.strtolower($name);
        $known = Cache::get($key);
        if ($known !== null) {
            return $known ?: null;
        }
        $answer = self::get(self::LOOKUP.$name);
        $id = Names::id($answer['id'] ?? null);
        $found = $id !== null && is_string($answer['name'] ?? null) && Names::java($answer['name']) ? ['id' => $id, 'name' => $answer['name']] : null;
        Cache::put($key, $found ?? false, $found ? 86_400 : 600);

        return $found;
    }

    /** @return array{name: string|null, face: string|null}|null null: not now */
    public static function look(string $id, bool $ask = true): ?array
    {
        $none = ['name' => null, 'face' => null];
        if (! Names::atMojang($id)) {
            return $none;
        }
        $known = Cache::get("players:mojang:look:$id");
        if ($known !== null || ! $ask) {
            return $known;
        }
        try {
            $answer = self::get(self::PROFILE.str_replace('-', '', $id));
            $face = null;
            foreach (is_array($answer['properties'] ?? null) ? $answer['properties'] : [] as $one) {
                if (($one['name'] ?? '') === 'textures') {
                    $skin = json_decode((string) base64_decode((string) ($one['value'] ?? '')), true)['textures']['SKIN']['url'] ?? null;
                    $face = is_string($skin) ? self::face($skin) : null;
                }
            }
            $name = $answer['name'] ?? null;
            $found = ['name' => is_string($name) && Names::java($name) ? $name : null, 'face' => $face];
            Cache::put("players:mojang:look:$id", $found, $face !== null ? 604_800 : 86_400);

            return $found;
        } catch (Refused) {
            return null;
        }
    }

    /** The skin is only taken from the one server Mojang keeps them on. */
    private static function face(string $url): ?string
    {
        if (preg_match('#^https?://textures\.minecraft\.net/texture/([0-9a-f]{20,80})$#D', $url, $part) !== 1 || ! self::free()) {
            return null;
        }
        $answer = Outside::to("https://textures.minecraft.net/texture/$part[1]", 5)->withOptions(['stream' => true])->get("https://textures.minecraft.net/texture/$part[1]");
        $picture = $answer->ok() ? $answer->toPsrResponse()->getBody() : null;
        $bytes = '';
        while ($picture !== null && ! $picture->eof() && strlen($bytes) <= 65_536) {
            $bytes .= $picture->read(8192);
        }

        return $bytes !== '' && strlen($bytes) <= 65_536 ? self::cut($bytes) : null;
    }

    /** Eight by eight points: the face, and over it the hat. */
    public static function cut(string $png): ?string
    {
        $size = @getimagesizefromstring($png);
        if ($size === false || $size[2] !== IMAGETYPE_PNG || $size[0] !== 64 || ! in_array($size[1], [32, 64], true)) {
            return null;
        }
        $skin = @imagecreatefromstring($png);
        if ($skin === false) {
            return null;
        }
        imagepalettetotruecolor($skin);
        $face = imagecreatetruecolor(8, 8);
        imagecopy($face, $skin, 0, 0, 8, 8, 8, 8);
        // Old skins without transparency have a filled field where a hat would be. The game does not draw it.
        $clear = $size[1] === 64;
        for ($n = 0; $n < 64 && ! $clear; $n++) {
            $clear = (imagecolorat($skin, 40 + $n % 8, 8 + intdiv($n, 8)) >> 24 & 127) > 0;
        }
        if ($clear) {
            imagealphablending($face, true);
            imagecopy($face, $skin, 0, 0, 40, 8, 8, 8);
        }
        ob_start();
        imagepng($face, null, 9);

        return 'data:image/png;base64,'.base64_encode((string) ob_get_clean());
    }

    /** @return array<mixed>|null null: nobody */
    private static function get(string $url): ?array
    {
        if (! Rules::get('mojang')) {
            throw new Refused('mojang_off');
        }
        if (! self::free()) {
            throw new Refused('mojang_busy', 503);
        }
        try {
            $answer = Outside::to($url, 5)->acceptJson()->get($url);
        } catch (Throwable) {
            throw new Refused('mojang_away', 503);
        }
        if ($answer->status() === 429) {
            Cache::put('players:mojang:wait', true, 60);
        }
        if (in_array($answer->status(), [204, 404], true)) {
            return null;
        }

        return $answer->ok() && strlen($answer->body()) < 65_536 && is_array($answer->json()) ? $answer->json() : throw new Refused('mojang_away', 503);
    }

    private static function free(): bool
    {
        return ! Cache::has('players:mojang:wait') && RateLimiter::attempt('players:mojang', 60, fn (): bool => true, 60) !== false;
    }
}
