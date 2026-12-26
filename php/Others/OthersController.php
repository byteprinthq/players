<?php

declare(strict_types=1);

namespace Players\Others;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Players\Names;
use Players\Refused;
use Players\Rights;
use Pterodactyl\Exceptions\Http\Connection\DaemonConnectionException;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Facades\Extensions;
use Pterodactyl\Models\Server;

/** The routes for games with a profile, and the notes and history of every game. */
final class OthersController
{
    public static function index(Request $request, Server $server, array $profile): JsonResponse
    {
        $user = $request->user();
        abort_unless(Rights::sees($user, $server), 403);
        try {
            $state = Games::state($server);

            $games = new Games($server, $profile);
            $view = $games->view($user, $state, $request->boolean('quick'));
            // A game with a page of its own: the way there, for whoever may open it.
            if (($profile['id'] ?? '') === 'factorio' && Extensions::isAvailable('factorio') && $user->can('ext.factorio.view', $server)) {
                $view['page'] = 'factorio';
            }
            $answer = new JsonResponse($view);
            $request->boolean('quick') || $games->noted($view);

            return $answer;
        } catch (DaemonConnectionException $problem) {
            report($problem);

            return new JsonResponse(['stop' => 'node', 'about' => '', 'message' => 'Not done: node'], 502);
        }
    }

    public static function act(Request $request, Server $server, array $profile): JsonResponse
    {
        $asked = $request->validate([
            'action' => ['required', 'string', Rule::in(Profiles::ACTIONS)],
            'name' => 'nullable|string|max:80',
            'id' => 'nullable|string|max:80',
            'slot' => 'nullable|string|max:6',
            'account' => 'nullable|string|max:80',
            'text' => 'nullable|string|max:1000',
            'hours' => 'nullable|integer|between:0,8760',
        ]);
        $user = $request->user();
        abort_unless(Rights::sees($user, $server) && Rights::may($user, $server, Rights::ACTIONS[$asked['action']]), 403);
        if ($asked['action'] === 'message' && trim((string) ($asked['text'] ?? '')) === '') {
            return self::refused(new Refused('unsafe_text', 422));
        }
        try {
            return new JsonResponse((new Games($server, $profile))->act($user, $asked));
        } catch (Refused $problem) {
            return self::refused($problem);
        } catch (DaemonConnectionException $problem) {
            report($problem);

            return new JsonResponse(['stop' => 'node', 'about' => '', 'message' => 'Not done: node'], 502);
        }
    }

    private static function refused(Refused $problem): JsonResponse
    {
        return new JsonResponse(['stop' => $problem->getMessage(), 'about' => $problem->about, 'message' => "Not done: {$problem->getMessage()}"], $problem->status);
    }

    /** One person: what was done to them and what was written down. For Minecraft too. */
    public function record(Request $request, Server $server): JsonResponse
    {
        $user = $request->user();
        abort_unless(Rights::sees($user, $server), 403);
        $who = $request->validate(['who' => 'required|string|max:100'])['who'];
        $seen = DB::table('plrs_seen')->where('server_id', $server->id)->where('who', $who)->first();
        $history = Store::history($server, $who);

        return new JsonResponse([
            'who' => $who, 'name' => $seen->name ?? $history[0]['name'] ?? null, 'id' => $seen->player_id ?? $history[0]['id'] ?? null,
            'first' => $seen === null ? null : (int) $seen->first_at, 'last' => $seen === null ? null : (int) $seen->last_at,
            'history' => $history, 'can' => ['note' => Rights::may($user, $server, 'moderate')],
        ]);
    }

    public function note(Request $request, Server $server): JsonResponse
    {
        $user = $request->user();
        abort_unless(Rights::sees($user, $server) && Rights::may($user, $server, 'moderate'), 403);
        $asked = $request->validate(['who' => 'required|string|max:100', 'name' => 'required|string|max:80', 'id' => 'nullable|string|max:80', 'text' => 'required|string|max:1000']);
        try {
            $text = Names::line($asked['text'], 500);
        } catch (Refused $problem) {
            return self::refused($problem);
        }
        $text !== '' || abort(422);
        Store::add($server, $user, $asked['who'], $asked['name'], $asked['id'] ?? null, 'note', $text);
        Activity::event('server:players.note')->subject($server)->property(['name' => $asked['name']])->log();

        return new JsonResponse([], 201);
    }

    public function forgetNote(Request $request, Server $server): JsonResponse
    {
        $user = $request->user();
        abort_unless(Rights::sees($user, $server) && Rights::may($user, $server, 'moderate'), 403);
        $number = (int) $request->validate(['number' => 'required|integer|min:1'])['number'];
        $note = DB::table('plrs_log')->where('server_id', $server->id)->where('id', $number)->where('action', 'note')->first();
        abort_if($note === null, 404);
        DB::table('plrs_log')->where('id', $number)->delete();
        Activity::event('server:players.note-gone')->subject($server)->property(['name' => $note->name])->log();

        return new JsonResponse([], 204);
    }
}
