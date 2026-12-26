<?php

declare(strict_types=1);

namespace Players;

use Players\Others\Profiles;
use Pterodactyl\Facades\Extensions;
use Pterodactyl\Services\Extensions\ExtensionSettingDefinition as Setting;

/** What the owner of the panel decided. */
final class Rules
{
    private const array DEFAULTS = ['mojang' => true, 'console' => true, 'live' => true, 'strict' => true];

    /** @return list<Setting> */
    public static function form(): array
    {
        $say = fn (string $key): string => (string) trans("ext-players::settings.$key");

        $all = array_map(fn (string $key): Setting => Setting::make($key, $key, self::DEFAULTS[$key], ['boolean'])->field('toggle')->label($say($key))->help($say("{$key}_help")), array_keys(self::DEFAULTS));
        $check = function (string $attribute, mixed $value, \Closure $fail): void {
            $wrong = Profiles::complaint((string) $value);
            $wrong === null || $fail($wrong);
        };

        return [...$all, Setting::make('profiles', 'profiles', '', ['nullable', 'string', 'max:30000', $check])->textarea(30000)->label($say('profiles'))->help($say('profiles_help'))];
    }

    /** The games the owner described, as JSON. */
    public static function profiles(): string
    {
        return (string) (Extensions::settings('players')->get('profiles', '') ?? '');
    }

    public static function get(string $key): bool
    {
        return (bool) (Extensions::settings('players')->get($key, self::DEFAULTS[$key]) ?? self::DEFAULTS[$key]);
    }
}
