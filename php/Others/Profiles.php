<?php

declare(strict_types=1);

namespace Players\Others;

use Players\Rules;
use Pterodactyl\Models\Server;
use Pterodactyl\Services\Extensions\ExtensionRepository;
use Throwable;

/** One description for each game other than Minecraft: the files in resources/games, and what the owner of the panel adds. */
final class Profiles
{
    public const array WAYS = ['console', 'files', 'rcon', 'battleye', 'fivem', 'tshock'];

    public const array ACTIONS = ['message', 'kick', 'ban', 'unban', 'allow', 'disallow', 'op', 'deop'];

    private const array PLACES = ['name', 'id', 'slot', 'reason', 'text', 'time', 'num'];

    /** @return array<string, array<string, mixed>> by id; what the owner wrote comes first and wins */
    public static function all(string $custom = ''): array
    {
        static $built = null;
        if ($built === null) {
            $built = [];
            foreach (glob(dirname(__DIR__, 2).'/resources/games/*.json') ?: [] as $file) {
                $one = json_decode((string) file_get_contents($file), true);
                is_array($one) && self::wrong($one) === null && $built[$one['id']] = $one;
            }
            ksort($built);
        }
        $own = [];
        foreach (self::custom($custom) as $one) {
            $own[$one['id']] = $one + ['own' => true];
        }

        return $own + $built;
    }

    /** @return list<array<string, mixed>> the owner's profiles that pass the check */
    public static function custom(string $json): array
    {
        $all = trim($json) === '' ? [] : json_decode($json, true, 12);

        return is_array($all) && array_is_list($all) ? array_values(array_filter($all, fn (mixed $one): bool => is_array($one) && self::wrong($one, true) === null)) : [];
    }

    /** What the settings page says about the owner's text: null when it is in order. */
    public static function complaint(string $json): ?string
    {
        if (trim($json) === '') {
            return null;
        }
        if (strlen($json) > 30_000) {
            return 'too long';
        }
        $all = json_decode($json, true, 12);
        if (! is_array($all) || ! array_is_list($all) || count($all) > 20) {
            return 'not a JSON list of at most 20 profiles';
        }
        foreach ($all as $n => $one) {
            $wrong = is_array($one) ? self::wrong($one, true) : 'not an object';
            if ($wrong !== null) {
                return 'profile '.($n + 1).': '.$wrong;
            }
        }

        return null;
    }

    /**
     * Nothing that is not asked for, nothing that could start a second line. The owner's profiles may only use the console.
     *
     * @param  array<mixed>  $one
     */
    public static function wrong(array $one, bool $own = false): ?string
    {
        $allowed = $own ? ['id', 'name', 'match', 'way', 'ids', 'strip', 'list', 'forbid', 'spaces', 'actions'] : ['id', 'name', 'match', 'way', 'ids', 'strip', 'list', 'forbid', 'spaces', 'actions', 'underscores', 'connect', 'lists', 'missing', 'notes'];
        if ($extra = array_diff(array_keys($one), $allowed)) {
            return 'unknown key '.implode(', ', array_slice($extra, 0, 3));
        }
        $text = fn (mixed $v, int $most): bool => is_string($v) && $v !== '' && strlen($v) <= $most && preg_match('/\p{Cc}/u', $v) === 0;
        if (! $text($one['id'] ?? null, 30) || preg_match('/^[a-z0-9][a-z0-9-]*$/D', $one['id']) !== 1) {
            return 'id: small letters, digits and dashes';
        }
        if (! $text($one['name'] ?? null, 60)) {
            return 'name is missing';
        }
        if (! in_array($one['way'] ?? null, $own ? ['console'] : self::WAYS, true)) {
            return 'way must be console';
        }
        $match = $one['match'] ?? null;
        if (! is_array($match) || array_filter($match) === [] || array_diff(array_keys($match), ['eggs', 'variables', 'startup', 'images', 'marks'])) {
            return 'match needs eggs, variables, startup, images or marks';
        }
        foreach (['eggs', 'startup', 'images'] as $key) {
            foreach ((array) ($match[$key] ?? []) as $pattern) {
                if (! $text($pattern, 100) || ! self::compiles($pattern)) {
                    return "match.$key: a pattern does not compile";
                }
            }
        }
        if (array_filter((array) ($match['marks'] ?? []), fn (mixed $v): bool => ! $text($v, 60))) {
            return 'match.marks: a list of features or tags';
        }
        foreach ((array) ($match['variables'] ?? []) as $key => $values) {
            if (! is_string($key) || ! is_array($values) || array_filter($values, fn (mixed $v): bool => ! $text($v, 60))) {
                return 'match.variables: name and a list of values';
            }
        }
        $patterns = ['strip' => $one['strip'] ?? null, 'ids.pattern' => $one['ids']['pattern'] ?? null, 'list.line' => $one['list']['line'] ?? null,
            'list.header' => $one['list']['header'] ?? null, 'list.count' => $one['list']['count'] ?? null, 'list.empty' => $one['list']['empty'] ?? null, 'list.end' => $one['list']['end'] ?? null];
        foreach ($patterns as $where => $pattern) {
            if ($pattern !== null && (! $text($pattern, 300) || ! self::compiles($pattern))) {
                return "$where: the pattern does not compile";
            }
        }
        if ($own && isset($one['list']) && (! is_array($one['list']) || array_diff(array_keys($one['list']), ['command', 'line', 'header', 'count', 'empty', 'end']) || ! $text($one['list']['command'] ?? null, 100))) {
            return 'list: command, line, header, count, empty, end';
        }
        if (isset($one['forbid']) && ! $text($one['forbid'], 20)) {
            return 'forbid: up to 20 signs';
        }
        if (! is_array($one['actions'] ?? null)) {
            return 'actions is missing';
        }
        foreach ($one['actions'] as $name => $action) {
            if (! in_array($name, self::ACTIONS, true) || ! is_array($action)) {
                return "actions: $name is not one of ".implode(', ', self::ACTIONS);
            }
            if ($own && (array_diff(array_keys($action), ['run', 'time']) || empty($action['run']))) {
                return "actions.$name: run and time";
            }
            foreach (['run', 'offline', 'forever_run'] as $kind) {
                $lines = $action[$kind] ?? [];
                if (! is_array($lines) || count($lines) > 3) {
                    return "actions.$name.$kind: a list of up to 3 commands";
                }
                foreach ($lines as $line) {
                    if (! $text($line, 200)) {
                        return "actions.$name.$kind: one line, at most 200 signs";
                    }
                    preg_match_all('/\{([^{}]*)\}/', $line, $found);
                    if ($bad = array_diff($found[1], self::PLACES)) {
                        return "actions.$name: unknown placeholder {".reset($bad).'}';
                    }
                }
            }
            if (isset($action['time']) && (! is_array($action['time']) || ! is_string($action['time']['form'] ?? null) || preg_match('/^[\w {}]{1,30}$/D', $action['time']['form']) !== 1
                || (isset($action['time']['forever']) && preg_match('/^[\w ]{0,20}$/D', (string) $action['time']['forever']) !== 1))) {
                return "actions.$name.time: form and forever";
            }
        }

        return null;
    }

    public static function regex(string $pattern): string
    {
        return '~'.str_replace('~', '\~', $pattern).'~u';
    }

    private static function compiles(string $pattern): bool
    {
        return @preg_match(self::regex($pattern), '') !== false;
    }

    /**
     * The profile of this server, or null: Minecraft, or a game nobody described. Owners rename eggs, so the name counts last.
     *
     * @return array<string, mixed>|null
     */
    public static function of(Server $server): ?array
    {
        $egg = $server->egg;
        $variables = [];
        foreach ($server->variables as $variable) {
            $variables[$variable->env_variable] = (string) ($variable->server_value ?? $variable->default_value);
        }
        $marks = [...(array) ($egg?->inherit_features ?? []), ...($egg?->tags->pluck('slug')->all() ?? [])];

        return self::find(self::all(Rules::profiles()), (string) $egg?->name, $variables, (string) $server->startup, (string) $server->image, $marks,
            $egg === null ? null : self::chosen((int) $egg->id));
    }

    /** What the owner said in Plans this egg is, if Plans is there and they said something. */
    private static function chosen(int $egg): ?string
    {
        try {
            if (! class_exists(\Plans\Books::class) || ! app(ExtensionRepository::class)->enabled()->has('plans')) {
                return null;
            }
            $said = \Plans\Books::data(\Plans\Books::GAMES)['games'][$egg] ?? null;

            return is_string($said) ? $said : null;
        } catch (Throwable $trouble) {
            report($trouble);

            return null;
        }
    }

    /**
     * From the surest to the weakest: what the owner wrote (a profile, then their word in Plans), the program that is started,
     * the variables of the egg (Steam's number for the game among them), the image, features and tags, the name of the egg.
     *
     * @param  array<string, array<string, mixed>>  $all
     * @param  array<string, string>  $variables
     * @param  list<string>  $marks  features and tags of the egg
     * @return array<string, mixed>|null
     */
    public static function find(array $all, string $egg, array $variables, string $startup = '', string $image = '', array $marks = [], ?string $chosen = null): ?array
    {
        $marks = array_map(mb_strtolower(...), array_values(array_filter($marks, is_string(...))));
        // An egg for Minecraft asks for its licence. One that also starts Java or Bedrock is nothing else, whatever it is called.
        $minecraft = in_array('eula', $marks, true) && preg_match('/\bjava\b|\.jar\b|server_jarfile|bedrock_server|pocketmine/i', $startup) === 1;
        $like = fn (array $patterns, string $text): bool => array_any($patterns, fn (string $p): bool => preg_match(self::regex("(?i)$p"), $text) === 1);
        $signs = [
            fn (array $m): bool => $like($m['startup'] ?? [], $startup),
            fn (array $m): bool => array_any(array_keys($m['variables'] ?? []), fn (string $key): bool => isset($variables[$key]) && ($m['variables'][$key] === [] || in_array($variables[$key], $m['variables'][$key], true))),
            fn (array $m): bool => $like($m['images'] ?? [], $image),
            fn (array $m): bool => array_intersect($m['marks'] ?? [], $marks) !== [],
            fn (array $m): bool => ! $minecraft && $like($m['eggs'] ?? [], $egg),
        ];
        $search = function (array $among) use ($signs): ?array {
            foreach ($signs as $sign) {
                foreach ($among as $one) {
                    if ($sign($one['match'])) {
                        return $one;
                    }
                }
            }

            return null;
        };
        if (($own = $search(array_filter($all, fn (array $one): bool => ! empty($one['own'])))) !== null) {
            return $own;
        }
        // Plans' names for games are ours but for one; "source", "arma" and "terraria" stand for more than one of ours or for one we lack.
        if ($chosen !== null) {
            if (str_starts_with($chosen, 'minecraft')) {
                return null;
            }
            $id = $chosen === 'garrysmod' ? 'gmod' : $chosen;
            if ($id !== 'terraria' && isset($all[$id])) {
                return $all[$id];
            }
        }

        // PixARK is built on the same program as ARK and is not it.
        $pix = preg_match('/pix\s?ark/i', $egg) === 1;

        return $search(array_filter($all, fn (array $one): bool => empty($one['own']) && ! ($pix && str_starts_with($one['id'], 'ark-'))));
    }
}
