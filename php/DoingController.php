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

    private ?int $until = null;

    public function __invoke(Request $request, Server $server): JsonResponse
    {
        if (($profile = Profiles::of($server)) !== null) {
            return OthersController::act($request, $server, $profile);
        }
        $asked = $request->validate([
            'action' => ['required', 'string', Rule::in(array_keys(Rights::ACTIONS))],
            'name' => ['exclude_if:action,whitelist', 'required', 'string', 'max:64'],
            'id' => 'nullable|string|max:36',
            'text' => 'nullable|string|max:1000',
            'on' => 'required_if:action,whitelist|boolean',
            'level' => 'nullable|integer|between:1,4',
            'hours' => 'nullable|integer|between:1,8760',
            'mode' => ['required_if:action,mode', Rule::in(Commands::MODES)],
            'other' => 'required_if:action,to|string|max:64',
            'item' => 'required_if:action,give|string|max:120',
            'count' => 'nullable|integer|between:1,6400',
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
     * @return array{how: string, ok: bool|null, said: string|null}
     */
    private function command(Server $server, Game $game, array $asked): array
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
        $line = (new Commands($game->bedrock(), $start['modern']))->line($asked['action'], (string) ($asked['name'] ?? ''), $asked + ['spawn' => $start['spawn'] ?? []]);

        $answer = ['how' => 'command'] + (new Console($server))->run($line);
        if ($answer['ok'] !== false && $asked['action'] === 'unban') {
            Timed::forget($server, ['id' => Names::id($asked['id'] ?? null), 'name' => $asked['name']]);
        }
        if ($answer['ok'] !== false && $asked['action'] === 'ban') {
            isset($asked['hours']) ? Timed::after($server, $asked['name'], $this->until($asked)) : Timed::forget($server, ['id' => Names::id($asked['id'] ?? null), 'name' => $asked['name']]);
        }

        return $answer;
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
        $action = $asked['action'] === 'whitelist' ? ($asked['on'] ? 'whitelist-on' : 'whitelist-off') : $asked['action'];
        $facts = array_filter(['name' => $asked['name'] ?? $asked['id'] ?? null, 'text' => $asked['text'] ?? null, 'mode' => $asked['mode'] ?? null, 'other' => $asked['other'] ?? null,
            'item' => $asked['item'] ?? null, 'count' => $action === 'give' ? (string) ($asked['count'] ?? 1) : null, 'level' => $asked['level'] ?? null], fn (mixed $value): bool => $value !== null && $value !== '');
        if ($this->until !== null) {
            $action = 'ban-until';
            $facts['until'] = gmdate('Y-m-d H:i', $this->until).' UTC';
        }
        Activity::event("server:players.$action".($doubt === null ? '' : "-$doubt"))->subject($server)->property($facts)->log();
        // The history on a person's page.
        if (isset($facts['name'])) {
            $name = (string) $facts['name'];
            $id = Names::id($asked['id'] ?? null);
            Store::add($server, request()->user(), Store::who(null, $name), $name, $id, $asked['action'], (string) ($asked['text'] ?? ''), $asked['action'] === 'ban' ? $this->until : null);
        }
    }
}
