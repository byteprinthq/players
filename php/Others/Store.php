<?php

declare(strict_types=1);

namespace Players\Others;

use Illuminate\Support\Facades\DB;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;

/** What the panel itself remembers about the people of a server: when it saw them, what was done, notes. */
final class Store
{
    /** So many entries are kept for a server; the oldest go first. */
    private const int MOST = 5000;

    /** The name a person is kept under: their id, and without one their name. */
    public static function who(?string $id, string $name): string
    {
        return $id !== null && $id !== '' ? mb_substr($id, 0, 100) : 'n:'.mb_substr(mb_strtolower($name), 0, 90);
    }

    /** @param  list<array<string, mixed>>  $people  who is on now */
    public static function seen(Server $server, array $people): void
    {
        $now = time();
        $rows = [];
        foreach ($people as $one) {
            $rows[self::who($one['id'], $one['name'])] = ['server_id' => $server->id, 'who' => self::who($one['id'], $one['name']), 'name' => mb_substr($one['name'], 0, 80),
                'player_id' => $one['id'] === null ? null : mb_substr($one['id'], 0, 80), 'first_at' => $now, 'last_at' => $now];
        }
        $rows !== [] && DB::table('plrs_seen')->upsert(array_values($rows), ['server_id', 'who'], ['name', 'last_at']);
    }

    /** @return list<object> the ones seen last */
    public static function known(Server $server, int $most = 200): array
    {
        return DB::table('plrs_seen')->where('server_id', $server->id)->orderByDesc('last_at')->limit($most)->get()->all();
    }

    public static function add(Server $server, ?User $by, string $who, string $name, ?string $id, string $action, string $text = '', ?int $until = null, ?int $lift = null): void
    {
        DB::table('plrs_log')->insert(['server_id' => $server->id, 'who' => mb_substr($who, 0, 100), 'name' => mb_substr($name, 0, 80), 'player_id' => $id === null ? null : mb_substr($id, 0, 80),
            'action' => $action, 'text' => mb_substr($text, 0, 500), 'by_name' => mb_substr((string) $by?->username, 0, 80), 'by_id' => $by?->id, 'at' => time(), 'until' => $until, 'lift_at' => $lift]);
        $old = DB::table('plrs_log')->where('server_id', $server->id)->orderByDesc('id')->skip(self::MOST)->value('id');
        $old === null || DB::table('plrs_log')->where('server_id', $server->id)->where('id', '<=', $old)->whereNull('lift_at')->delete();
    }

    /** @return list<array<string, mixed>> newest first */
    public static function history(Server $server, string $who, int $most = 100): array
    {
        return DB::table('plrs_log')->where('server_id', $server->id)->where('who', $who)->orderByDesc('id')->limit($most)->get()->map(self::row(...))->all();
    }

    /** Bans made from this page that were not taken back. @return list<array<string, mixed>> */
    public static function bans(Server $server): array
    {
        $rows = DB::table('plrs_log')->where('server_id', $server->id)->whereIn('action', ['ban', 'unban'])->orderByDesc('id')->limit(2000)->get();
        $last = [];
        foreach ($rows as $row) {
            $last[$row->who] ??= $row;
        }

        return array_values(array_map(self::row(...), array_filter($last, fn (object $row): bool => $row->action === 'ban')));
    }

    /** A ban that was taken back, or made anew, is not lifted a second time. */
    public static function settled(Server $server, string $who): void
    {
        DB::table('plrs_log')->where('server_id', $server->id)->where('who', $who)->whereNotNull('lift_at')->update(['lift_at' => null]);
    }

    /** @return array<string, mixed> */
    public static function row(object $row): array
    {
        return ['number' => $row->id, 'who' => $row->who, 'name' => $row->name, 'id' => $row->player_id, 'action' => $row->action, 'text' => $row->text,
            'by' => $row->by_name, 'at' => $row->at, 'until' => $row->until];
    }
}
