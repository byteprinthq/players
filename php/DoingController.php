<?php

declare(strict_types=1);

namespace Players;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Players\Others\OthersController;
use Players\Others\Profiles;
use Players\Others\Store;
use Pterodactyl\Exceptions\Http\Connection\DaemonConnectionException;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Facades\Daemon;
use Pterodactyl\Models\Server;

/** Everything that changes something: by a command while the server runs, in its files while it is off. */
final class DoingController
{
    private const array IN_FILES = ['ban', 'unban', 'allow', 'disallow', 'whitelist', 'op', 'deop'];

    /** What Talk and Answers follow to the end: done is only said when the server's own words say so. */
    private const array CHECKED = ['place', 'damage', 'starve', 'kill', 'xp', 'protect', 'fly', 'save', 'take', 'amount', 'put'];

    /** These too, where the version is known: before, whatever the server happened to say next could be taken for the answer. */
    private const array ANSWERED = ['message', 'heal', 'feed', 'give', 'clear', 'mode', 'to', 'spawn', 'kick', 'ban', 'unban', 'allow', 'disallow', 'op', 'deop', 'whitelist'];

    private ?int $until = null;

    public function __invoke(Request $request, Server $server): JsonResponse
    {
        if (($profile = Profiles::of($server)) !== null) {
            return OthersController::act($request, $server, $profile);
        }
        $asked = $request->validate([
            'action' => ['required', 'string', Rule::in(array_keys(Rights::ACTIONS))],
            'name' => ['exclude_if:action,whitelist', 'exclude_if:action,save', 'required', 'string', 'max:64'],
            'id' => 'nullable|string|max:36',
            'text' => 'nullable|string|max:1000',
            'on' => 'required_if:action,whitelist,protect,fly|boolean',
            'level' => 'nullable|integer|between:1,4',
            'hours' => 'nullable|integer|between:1,8760',
            'mode' => ['required_if:action,mode', Rule::in(Commands::MODES)],
            'other' => 'required_if:action,to|string|max:64',
            'item' => 'required_if:action,give,put|string|max:120',
            'count' => 'required_if:action,amount|nullable|integer|between:1,6400',
            'world' => 'nullable|string|max:200',
            'x' => 'required_if:action,place|numeric', 'y' => 'required_if:action,place|numeric', 'z' => 'required_if:action,place|numeric',
            'amount' => 'required_if:action,damage,xp|integer|between:-100000,100000',
            'unit' => ['required_if:action,xp', Rule::in(['levels', 'points'])],
            'slot' => 'required_if:action,take,amount,put|string|max:20',
            'mark' => 'required_if:action,take,amount|string|size:16',
        ]);
        $user = $request->user();
        $this->until = null;
        abort_unless(Rights::sees($user, $server) && Rights::may($user, $server, Rights::ACTIONS[$asked['action']]), 403);
        try {
            if (! in_array($asked['action'], Rights::open($server), true)) {
                throw new Refused('closed', 403);
            }
            $game = Game::of($server, true);
            if ($game->kind === null) {
                throw new Refused('no_game');
            }
            $state = Daemon::server($server)->details()['state'] ?? 'offline';
            abort_unless(Rights::may($user, $server, Rights::ACTIONS[$asked['action']], $state === 'offline' ? 'file.update' : 'control.console'), 403);
            $answer = match ($state) {
                'running' => $this->command($server, $game, $asked),
                'offline' => $this->file($server, $game, $asked),
                default => throw new Refused('between'),
            };
        } catch (Refused $problem) {
            return new JsonResponse(['stop' => $problem->getMessage(), 'about' => $problem->about, 'message' => "Not done: {$problem->getMessage()}"], $problem->status);
        } catch (DaemonConnectionException $problem) {
            report($problem);

            return new JsonResponse(['stop' => 'node', 'about' => '', 'message' => 'Not done: node'], 502);
        } finally {
            // Asking who is on takes a while, and only these two change it.
            People::forget($server, in_array($asked['action'], ['kick', 'ban'], true));
            isset($asked['name']) && Live::forget($server, $asked['name']);
        }
        if ($answer['ok'] !== false) {
            $this->note($server, $asked, match (true) {
                $answer['ok'] === true => null,
                $answer['how'] === 'file' => 'meanwhile',
                default => 'unsure',
            });
        }

        return new JsonResponse($answer);
    }

    /**
     * @param  array<string, mixed>  $asked
     * @return array{how: string, ok: bool|null, said: string|null, why?: string|null}
     */
    private function command(Server $server, Game $game, array &$asked): array
    {
        // A server has one level for everybody who becomes an operator while it runs.
        if ($asked['action'] === 'op' && isset($asked['level']) && (int) $asked['level'] !== $game->level()) {
            throw new Refused('level');
        }
        if (! $game->bedrock() && preg_match('/\s/', trim((string) ($asked['name'] ?? ''))) === 1) {
            throw new Refused('space', 422);
        }
        $start = $game->start($server);
        $asked['on'] = (bool) ($asked['on'] ?? false);
        if (in_array($asked['action'], self::CHECKED, true) || in_array($asked['action'], self::ANSWERED, true) && ! $game->bedrock() && ($start['version'] > 0 || ! $start['modern'])) {
            $answer = $this->checked($server, $game, $start, $asked);
        } else {
            $line = (new Commands($game->bedrock(), $start['modern']))->line($asked['action'], (string) ($asked['name'] ?? ''), $asked + ['spawn' => $start['spawn'] ?? []]);
            $answer = ['how' => 'command'] + Talk::alone($server, fn (): array => (new Console($server))->run($line, $asked['action'], (string) ($asked['name'] ?? '')));
            // In our words where we know what it means.
            if ($answer['ok'] === false && ($why = Answers::why((string) $answer['said'])) !== null) {
                $answer += ['why' => $why];
            }
        }
        // While nobody knows whether it went through, the end stays: a ban that is gone by then is simply crossed off.
        if ($answer['ok'] === true && $asked['action'] === 'unban') {
            Timed::forget($server, ['id' => Names::id($asked['id'] ?? null), 'name' => $asked['name']]);
        }
        if ($asked['action'] === 'ban') {
            match (true) {
                $answer['ok'] !== false && isset($asked['hours']) => Timed::after($server, $asked['name'], $this->until($asked)),
                $answer['ok'] === true => Timed::forget($server, ['id' => Names::id($asked['id'] ?? null), 'name' => $asked['name']]),
                default => null,
            };
        }

        return $answer;
    }

    /**
     * @param  array<string, mixed>  $start
     * @param  array<string, mixed>  $asked
     * @return array{how: string, ok: bool|null, said: string|null, why: string|null}
     */
    private function checked(Server $server, Game $game, array $start, array &$asked): array
    {
        $action = $asked['action'];
        $name = (string) ($asked['name'] ?? '');
        $commands = new Commands($game->bedrock(), $start['modern'], $start['version'], $game->plugins);
        if ($action === 'fly' && ! $start['fly']) {
            throw new Refused('no_fly', 422);
        }
        if ($action === 'place') {
            self::reaches($start, $game->bedrock(), $asked);
        }
        if ($game->bedrock()) {
            $line = $commands->line($action, $name, $asked);
            $said = Talk::alone($server, fn (): array => (new Console($server))->send($line, fn (array $lines): bool => Answers::judge($action, $name, $lines)['ok'] !== null, 12));
            $answer = Answers::judge($action, $name, $said);

            return ['how' => 'command'] + ($answer['ok'] === null ? ['why' => 'silent'] + $answer : $answer);
        }
        $talk = new Talk($server, $start['version']);
        if (in_array($action, ['take', 'amount', 'put'], true)) {
            Names::fits($name, false) || throw new Refused('name', 422);
            $answer = (new Hand($talk, $commands, $start['version'], $name))->do($action, Slot::of($asked['slot'], $start['version']), $asked['mark'] ?? null, $asked['item'] ?? null, (int) ($asked['count'] ?? 1),
                fn (): array => $this->saved($server, $game, $name));
            // For the log: what it was.
            $asked['item'] ??= (string) ($answer['thing']['id'] ?? '');
            $asked['count'] = $action === 'take' ? (int) ($answer['thing']['count'] ?? $answer['thing']['Count'] ?? 1) : (int) ($asked['count'] ?? 1);

            return ['how' => 'command'] + array_diff_key($answer, ['thing' => 1]);
        }
        $lines = [$commands->line($action, $name, $asked + ['spawn' => $start['spawn'] ?? []])];
        $health = $commands->own("data get entity $name Health");
        // The game says "Applied 5 damage" also when nothing of it arrived.
        $looks = $action === 'damage' && $start['version'] >= 1519;
        if ($looks) {
            $lines = [$health, ...$lines, ...(Commands::hurts($start['version']) ? [$health] : [])];
        } elseif ($action === 'damage') {
            // Nobody can be asked for a number here, but whether something is so: creative, spectator, or protected by our own switch.
            $lines = [...array_map(fn (string $so): string => $commands->own("testfor $name $so"), ['{playerGameType:1}', '{playerGameType:3}', '{ActiveEffects:[{Id:11b,Amplifier:4b}]}']), ...$lines];
        }
        $said = $talk->say($lines);
        if ($said === null) {
            return ['how' => 'command', 'ok' => null, 'said' => null, 'why' => 'slow'];
        }
        $answer = Answers::judge($action, $name, $said);
        if ($answer['ok'] === null && ($action === 'message' || $action === 'mode' && ! $game->plugins)) {
            // The game only speaks up when a message did not arrive, and says nothing about a mode somebody is in already.
            return ['how' => 'command', 'ok' => true, 'said' => null];
        }
        if ($answer['ok'] === null) {
            return ['how' => 'command', 'why' => 'silent'] + $answer;
        }
        if ($looks && $answer['ok']) {
            // An effect only works from the next moment of the game on, so then the second look is a question of its own.
            $values = Commands::hurts($start['version']) ? Answers::values($said) : [...Answers::values($said), ...Answers::values($talk->say([$health]) ?? [])];
            [$before, $after] = array_pad(array_map(fn (string $line): mixed => rescue(fn (): mixed => Answers::value($line, $name), report: false), $values), 2, null);
            if (is_float($before) && $before === $after) {
                return ['how' => 'command', 'ok' => false, 'said' => $answer['said'], 'why' => 'unhurt'];
            }
        } elseif ($action === 'damage' && $answer['ok'] && in_array("Found $name", $said, true)) {
            return ['how' => 'command', 'ok' => false, 'said' => $answer['said'], 'why' => 'unhurt'];
        }

        return ['how' => 'command'] + $answer;
    }

    /** @param  array<string, mixed>  $start @param  array<string, mixed>  $asked */
    private static function reaches(array $start, bool $bedrock, array $asked): void
    {
        $world = $asked['world'] ?? null;
        $ground = match (true) {
            $world === 'minecraft:overworld' => $bedrock || $start['version'] >= 2860 ? -64 : 0,
            in_array($world, Game::WORLDS, true) => 0,
            default => -2032,
        };
        if ($asked['y'] < $ground || $asked['y'] > 2032) {
            throw new Refused($asked['y'] > 2032 ? 'high' : 'low', 422, (string) $ground);
        }
        $border = $start['border'];
        if ($border !== null && $world === 'minecraft:overworld' && max(abs($asked['x'] - $border['x']), abs($asked['z'] - $border['z'])) > $border['size'] / 2) {
            throw new Refused('border', 422);
        }
    }

    /** @return array<string, mixed> */
    private function saved(Server $server, Game $game, string $name): array
    {
        $id = PlayersController::pick(People::of($server, $game)['people'], $name)['id'] ?? null;
        $file = $id === null ? null : (new Files($server))->newest($game->folders('data'), "$id.dat", 2_000_000);

        return $file === null ? [] : rescue(fn (): array => Body::tags($file), [], false);
    }

    /**
     * @param  array<string, mixed>  $asked
     * @return array{how: string, ok: bool|null, said: null} null: the server started meanwhile and may have read the old file
     */
    private function file(Server $server, Game $game, array $asked): array
    {
        if (! in_array($asked['action'], self::IN_FILES, true)) {
            throw new Refused('offline');
        }
        $lists = new Lists($server, $game);
        if ($asked['action'] === 'whitelist') {
            $lists->allowlist((bool) $asked['on']);
        } else {
            $who = $this->who($server, $game, $lists, $asked);
            $until = $asked['action'] === 'ban' && isset($asked['hours']) ? $this->until($asked) : null;
            $lists->change($asked['action'], $who, Names::line((string) ($asked['text'] ?? '')), isset($asked['level']) ? (int) $asked['level'] : null, $until);
            // Not every version looks at the end in the file, so the panel keeps it as well.
            if ($until !== null) {
                Timed::keep($server, $who, $until, $lists->created);
            } elseif (in_array($asked['action'], ['ban', 'unban'], true)) {
                Timed::forget($server, $who);
            }
        }

        return ['how' => 'file', 'ok' => $lists->started ? null : true, 'said' => null];
    }

    /** @param  array<string, mixed>  $asked */
    private function until(array $asked): int
    {
        return $this->until ??= time() + 3600 * (int) $asked['hours'];
    }

    /**
     * The person as the server knows them; somebody new is looked up.
     *
     * @param  array<string, mixed>  $asked
     * @return array{id: string|null, xuid: string|null, name: string|null}
     */
    private function who(Server $server, Game $game, Lists $lists, array $asked): array
    {
        $people = People::of($server, $game)['people'];
        // People without a name are named by their id.
        $known = isset($asked['id']) ? PlayersController::pick($people, $asked['id']) : null;
        if (isset($asked['id']) && $known === null) {
            throw new Refused('gone', 404);
        }
        if ($known === null) {
            if (! Names::fits($asked['name'], $game->bedrock())) {
                throw new Refused(preg_match('/\s/', trim($asked['name'])) === 1 && ! $game->bedrock() ? 'space' : 'name', 422);
            }
            $known = PlayersController::pick($people, $asked['name']) ?? ['id' => null, 'xuid' => null, 'name' => $asked['name']];
        }
        if (! $game->bedrock() && $known['id'] === null && in_array($asked['action'], ['ban', 'allow', 'op'], true)) {
            $known = $lists->lookup((string) $known['name']) + $known;
        }

        return ['id' => $known['id'], 'xuid' => $known['xuid'], 'name' => $known['name']];
    }

    /**
     * The log only says that something was done when it was. What nobody confirmed is written down as that.
     *
     * @param  array<string, mixed>  $asked
     */
    private function note(Server $server, array $asked, ?string $doubt): void
    {
        $action = in_array($asked['action'], ['whitelist', 'protect', 'fly'], true) ? $asked['action'].($asked['on'] ? '-on' : '-off') : $asked['action'];
        $facts = array_filter(['name' => $asked['name'] ?? $asked['id'] ?? null, 'text' => $asked['text'] ?? null, 'mode' => $asked['mode'] ?? null, 'other' => $asked['other'] ?? null,
            'item' => $asked['item'] ?? null, 'count' => in_array($action, ['give', 'take', 'amount', 'put'], true) ? (string) ($asked['count'] ?? 1) : null, 'level' => $asked['level'] ?? null,
            'place' => $action === 'place' ? trim(($asked['world'] ?? '')." $asked[x] $asked[y] $asked[z]") : null, 'amount' => isset($asked['amount']) ? (string) $asked['amount'] : null, 'unit' => $asked['unit'] ?? null], fn (mixed $value): bool => $value !== null && $value !== '');
        if ($this->until !== null) {
            $action = 'ban-until';
            $facts['until'] = gmdate('Y-m-d H:i', $this->until).' UTC';
        }
        Activity::event("server:players.$action".($doubt === null ? '' : "-$doubt"))->subject($server)->property($facts)->log();
        // The history on a person's page.
        if (isset($facts['name'])) {
            $name = (string) $facts['name'];
            $id = Names::id($asked['id'] ?? null);
            Store::add($server, request()->user(), Store::who(null, $name), $name, $id, in_array($asked['action'], ['protect', 'fly'], true) ? strtr($action, '-', '_') : $asked['action'], self::told($asked, $facts), $asked['action'] === 'ban' ? $this->until : null);
        }
    }

    /** What the history says beside the action. @param  array<string, mixed>  $asked @param  array<string, mixed>  $facts */
    private static function told(array $asked, array $facts): string
    {
        return match ($asked['action']) {
            'place' => (string) $facts['place'],
            'damage' => (string) $facts['amount'],
            'xp' => sprintf('%+d %s', $asked['amount'], $asked['unit']),
            'take', 'amount', 'put', 'give' => ($facts['item'] ?? '').' '.($facts['count'] ?? ''),
            default => (string) ($asked['text'] ?? ''),
        };
    }
}
