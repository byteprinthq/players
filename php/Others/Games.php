<?php

declare(strict_types=1);

namespace Players\Others;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Players\Files;
use Players\Names;
use Players\Refused;
use Players\Rights;
use Players\Rules;
use Pterodactyl\Exceptions\Http\Connection\DaemonConnectionException;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Facades\Daemon;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;
use Throwable;

/** One server of a game that has a profile: who is on, its lists, and what can be done. */
final class Games
{
    private const int MOST = 1_000_000;

    private const array ASKING = ['entries' => null, 'raw' => [], 'problem' => 'asking', 'from' => null];

    /** How long a ban can be given for, in hours; 0 stands for good. */
    private const array TIMES = [0, 1, 24, 72, 168, 720];

    /** @param  array<string, mixed>  $profile */
    public function __construct(private readonly Server $server, private readonly array $profile) {}

    public static function state(Server $server): string
    {
        return (string) (Daemon::server($server)->details()['state'] ?? 'offline');
    }

    /**
     * What the page shows. Quick is what is known without asking the game, so the page does not wait for it.
     *
     * @return array<string, mixed>
     */
    public function view(User $user, string $state, bool $quick = false): array
    {
        $read = $this->read($state, $quick);
        $lists = [];
        foreach (array_keys($this->profile['lists'] ?? []) as $name) {
            $lists[$name] = $quick ? self::ASKING : $this->list($name, $state);
        }
        if ($this->profile['way'] === 'tshock') {
            $lists['bans'] = $quick ? self::ASKING : $this->restBans($state);
        }
        $online = array_map(fn (array $one): array => ['who' => Store::who($one['id'], $one['name'])] + $one, $read['people']);
        $there = array_column($online, 'who');
        $known = array_values(array_filter(Store::known($this->server), fn (object $row): bool => ! in_array($row->who, $there, true)));
        $needs = $this->profile['ids'] ?? null;

        return [
            'game' => 'other', 'state' => $state,
            'profile' => ['id' => $this->profile['id'], 'name' => $this->profile['name'], 'way' => $this->profile['way'], 'idLabel' => $needs['label'] ?? null],
            'read' => ['how' => $read['how'], 'problem' => $read['problem'], 'raw' => $read['raw'], 'at' => $read['at']],
            'count' => $read['count'],
            'people' => $online,
            'known' => array_map(fn (object $row): array => ['who' => $row->who, 'name' => $row->name, 'id' => $row->player_id, 'last' => (int) $row->last_at], $known),
            'lists' => (object) $lists,
            'banned' => Store::bans($this->server),
            'features' => (object) $this->features($user, $state, $read['problem']),
            'missing' => (object) ($this->profile['missing'] ?? []),
            'notes' => array_values($this->profile['notes'] ?? []),
            'times' => $this->times(),
            'can' => ['note' => Rights::may($user, $this->server, 'moderate')],
        ];
    }

    /** @return array{how: string, problem: array{code: string, about: string}|null, people: list<array<string, mixed>>, count: int|null, raw: list<string>, at: int} */
    public function read(string $state, bool $quick = false): array
    {
        $none = fn (string $how, ?array $problem = null, array $raw = []): array => ['how' => $how, 'problem' => $problem, 'people' => [], 'count' => null, 'raw' => $raw, 'at' => time()];
        if ($state !== 'running') {
            return $none('off');
        }
        if (! isset($this->profile['list']) && $this->profile['way'] !== 'fivem') {
            return $none('none');
        }
        $key = "players:{$this->server->uuid}:read:{$this->profile['id']}";
        if ($quick) {
            return Cache::get($key) ?? $none('asking');
        }

        // The page asks often. The game is asked at most every 20 seconds.
        return Cache::remember($key, 20, function () use ($none): array {
            try {
                return $this->ask($none);
            } catch (Refused $refused) {
                return $none('setup', ['code' => $refused->getMessage(), 'about' => $refused->about]);
            } catch (Throwable $trouble) {
                report($trouble);

                return $none('setup', ['code' => 'node', 'about' => '']);
            }
        });
    }

    /**
     * Who was seen is written down once the answer is ready, so never for a request that fails, and at most once a minute for a server.
     *
     * @param  array<string, mixed>  $view
     */
    public function noted(array $view): void
    {
        try {
            if ($view['people'] !== [] && Cache::add("players:{$this->server->uuid}:seen", 1, 60)) {
                Store::seen($this->server, $view['people']);
            }
        } catch (Throwable $trouble) {
            report($trouble);
        }
    }

    /** @return array<string, mixed> */
    private function ask(callable $none): array
    {
        $list = $this->profile['list'] ?? [];
        $known = fn (array $people): array => ['how' => 'ok', 'problem' => null, 'people' => $people, 'count' => count($people), 'raw' => [], 'at' => time()];
        if ($this->profile['way'] === 'fivem') {
            return $known(Remote::fivem($this->server, $this->profile));
        }
        $problem = null;
        if ($this->profile['way'] === 'tshock') {
            try {
                $answer = Remote::rest($this->server, Remote::tshock($this->server, $this->profile), '/v2/players/list');

                return $known(array_values(array_map(fn (array $one): array => ['name' => mb_substr((string) ($one['nickname'] ?? '?'), 0, 80), 'id' => null, 'slot' => null, 'ping' => null,
                    'character' => null, 'account' => (string) ($one['username'] ?? ''), 'group' => (string) ($one['group'] ?? '')], array_filter((array) ($answer['players'] ?? []), is_array(...)))));
            } catch (Refused $refused) {
                // Without REST the console still says something.
                $problem = ['code' => $refused->getMessage(), 'about' => $refused->about];
            }
        }
        $lines = $this->way()->ask($list['command'], fn (array $lines): bool => Answers::people($list, $lines)['done']);
        $found = Answers::people($list, $lines);

        return ['how' => $found['how'], 'problem' => $problem, 'people' => $found['people'], 'count' => $found['count'],
            'raw' => $found['how'] === 'raw' ? Answers::shown($lines) : [], 'at' => time()];
    }

    private function way(): Way
    {
        $way = $this->profile['way'];
        if ($way !== 'rcon' && $way !== 'battleye') {
            return new ConsoleWay($this->server, $this->profile['strip'] ?? null);
        }
        $at = Setup::rcon($this->server, $this->profile);

        return $way === 'rcon' ? new RconWay(Setup::hosts($this->server), $at['port'], $at['password']) : new BattlEyeWay(Setup::hosts($this->server), $at['port'], $at['password']);
    }

    /**
     * One of the lists a game keeps: from its file, or from a command that prints it.
     *
     * @return array{entries: list<array<string, mixed>>|null, raw: list<string>, problem: string|null, from: string|null}
     */
    public function list(string $name, string $state): array
    {
        $def = $this->profile['lists'][$name];
        $out = ['entries' => null, 'raw' => [], 'problem' => null, 'from' => null];
        try {
            if (isset($def['command'])) {
                if ($state !== 'running') {
                    return ['problem' => 'offline'] + $out;
                }
                $lines = Cache::remember("players:{$this->server->uuid}:list:{$this->profile['id']}:$name", 20, fn (): array => $this->way()->ask($def['command'], fn (array $lines): bool => false));

                return ['from' => $def['command'], 'raw' => isset($def['line']) ? [] : Answers::shown($lines),
                    'entries' => isset($def['line']) ? Answers::entries($def['line'], $lines) : null, 'problem' => $lines === [] ? 'silent' : null] + $out;
            }
            [$path, $text] = $this->listFile($def);
            $out['from'] = basename($path);
            if ($text === null) {
                return ['entries' => [], 'problem' => 'no_file'] + $out;
            }
            if (isset($def['array'])) {
                $rows = json_decode($text, true, 8);
                if (! is_array($rows)) {
                    return ['problem' => 'broken'] + $out;
                }
                $out['entries'] = array_values(array_filter(array_map(function (mixed $row) use ($def): ?array {
                    $name = is_string($row) ? $row : (is_array($row) ? (string) ($row[$def['array']['name']] ?? '') : '');

                    return $name === '' ? null : ['id' => null, 'name' => mb_substr($name, 0, 80), 'reason' => is_array($row) ? mb_substr((string) ($row[$def['array']['reason']] ?? ''), 0, 200) ?: null : null, 'until' => null, 'num' => null];
                }, array_slice($rows, 0, 2000))));

                return $out;
            }
            $lines = Answers::plain(explode("\n", $text));
            if (isset($def['line'])) {
                $out['entries'] = Answers::entries($def['line'], $lines);
            } else {
                $out['raw'] = Answers::shown($lines);
            }
        } catch (Refused $refused) {
            $out['problem'] = $refused->getMessage();
        } catch (DaemonConnectionException $problem) {
            report($problem);
            $out['problem'] = 'node';
        }

        return $out;
    }

    /** @param  array<string, mixed>  $def  @return array{string, string|null} the file of a list, and its text when it is there */
    private function listFile(array $def): array
    {
        $files = new Files($this->server);
        foreach ($def['files'] as $path) {
            if (($text = $files->read("/$path", self::MOST)) !== null) {
                return [$path, $text];
            }
        }
        foreach ($def['files'] as $path) {
            if ($files->in(dirname("/$path")) !== []) {
                return [$path, null];
            }
        }

        return [$def['files'][0], null];
    }

    /** @return array{entries: list<array<string, mixed>>|null, raw: list<string>, problem: string|null, from: string|null} */
    private function restBans(string $state): array
    {
        $out = ['entries' => null, 'raw' => [], 'problem' => null, 'from' => 'REST'];
        if ($state !== 'running') {
            return ['problem' => 'offline'] + $out;
        }
        try {
            $answer = Remote::rest($this->server, Remote::tshock($this->server, $this->profile), '/v3/bans/list');
        } catch (Refused $refused) {
            return ['problem' => $refused->getMessage()] + $out;
        }
        $now = time();
        foreach (array_slice((array) ($answer['bans'] ?? []), 0, 2000) as $ban) {
            // Ticks of .NET: tenths of a microsecond since the year 1. Ended bans stay in TShock's table.
            $end = is_numeric($ban['end_date_ticks'] ?? null) ? intdiv((int) $ban['end_date_ticks'], 10_000_000) - 62_135_596_800 : null;
            if (is_array($ban) && ($end === null || $end > $now)) {
                $out['entries'][] = ['id' => (string) ($ban['identifier'] ?? ''), 'name' => preg_replace('/^(name|acc):/', '', (string) ($ban['identifier'] ?? '')), 'reason' => (string) ($ban['reason'] ?? '') ?: null,
                    'until' => $end !== null && $end < $now + 3_000_000_000 ? (string) $end : null, 'num' => (string) ($ban['ticket_number'] ?? '')];
            }
        }
        $out['entries'] ??= [];

        return $out;
    }

    /** @return list<int> */
    private function times(): array
    {
        $ban = $this->profile['actions']['ban'] ?? null;
        if ($ban === null) {
            return [];
        }
        if (($ban['rest'] ?? false) === true) {
            return self::TIMES;
        }
        if (isset($ban['time'])) {
            $times = str_contains($ban['time']['form'], '{days}') ? array_values(array_filter(self::TIMES, fn (int $hours): bool => $hours % 24 === 0)) : self::TIMES;

            return isset($ban['time']['forever']) || isset($ban['forever_run']) ? $times : array_values(array_diff($times, [0]));
        }

        // The game knows no end: the panel takes the ban back, when there is a way to.
        return isset($this->profile['actions']['unban']) ? self::TIMES : [0];
    }

    /**
     * What this person may do here. Without the right a button is not there; closed by the plan, or waiting for the server, it says so.
     *
     * @param  array{code: string, about: string}|null  $setup
     * @return array<string, array{state: string, by: string}>
     */
    private function features(User $user, string $state, ?array $setup): array
    {
        $open = Rights::open($this->server);
        $features = [];
        foreach ($this->profile['actions'] as $action => $def) {
            $edit = isset($def['edit']);
            if (! Rights::may($user, $this->server, Rights::ACTIONS[$action], $edit || $state === 'offline' ? 'file.update' : 'control.console')) {
                continue;
            }
            $when = $edit ? ($this->profile['lists'][$def['edit']]['when'] ?? 'always') : 'on';
            $all = implode(' ', array_merge($def['run'] ?? [], $def['offline'] ?? []));
            $features[$action] = [
                'state' => match (true) {
                    ! in_array($action, $open, true) => 'closed',
                    $edit && $when === 'off' && $state !== 'offline' => 'wait_off',
                    ! $edit && $state !== 'running' => 'offline',
                    ! $edit && $setup !== null && in_array($this->profile['way'], ['rcon', 'battleye'], true) => 'setup',
                    ! $edit && ($def['rest'] ?? false) && $setup !== null => 'setup',
                    default => 'on',
                },
                // What the game needs to know the person by.
                'by' => match (true) {
                    str_contains($all, '{slot}') && ! isset($def['offline']) => 'slot',
                    str_contains($all, '{id}') || $edit => 'id',
                    default => 'name',
                },
                'reason' => str_contains($all, '{reason}') || ($def['rest'] ?? false),
            ];
        }

        return $features;
    }

    /**
     * Does one thing. Every value is checked before the first command goes out.
     *
     * @param  array<string, mixed>  $asked
     * @return array{how: string, ok: bool|null, said: string|null}
     */
    public function act(?User $user, array $asked): array
    {
        $action = $asked['action'];
        $def = $this->profile['actions'][$action] ?? throw new Refused('no_action', 422);
        $state = self::state($this->server);
        $edit = isset($def['edit']);
        if ($user !== null) {
            abort_unless(Rights::may($user, $this->server, Rights::ACTIONS[$action], $edit || $state === 'offline' ? 'file.update' : 'control.console'), 403);
            in_array($action, Rights::open($this->server), true) || throw new Refused('closed', 403);
        }
        $name = trim((string) ($asked['name'] ?? ''));
        $id = trim((string) ($asked['id'] ?? ''));
        $text = Names::line((string) ($asked['text'] ?? ''));
        $hours = (int) ($asked['hours'] ?? 0);
        if ($id !== '' && isset($this->profile['ids']) && preg_match(Profiles::regex($this->profile['ids']['pattern']), $id) !== 1) {
            throw new Refused('bad_id', 422);
        }
        $hours === 0 || in_array($hours, $this->times(), true) || throw new Refused('bad_time', 422);
        $who = Store::who($id !== '' ? $id : null, $name);
        $lift = null;
        if ($edit) {
            $id !== '' || throw new Refused('need_id', 422);
            $answer = $this->edit($def['edit'], (bool) $def['add'], $id, $state);
            $lift = $action === 'ban' && $hours > 0 ? time() + 3600 * $hours : null;
        } elseif (($def['rest'] ?? false) === true) {
            $state === 'running' || throw new Refused('offline');
            $answer = $this->rest($action, $name, $asked, $text, $hours);
        } else {
            $state === 'running' || throw new Refused($state === 'offline' ? 'offline' : 'between');
            if ($action === 'ban' && $hours > 0 && ! isset($def['time'])) {
                isset($this->profile['actions']['unban']) || throw new Refused('bad_time', 422);
                $lift = time() + 3600 * $hours;
            }
            $answer = $this->run($action, $def, ['name' => $name, 'id' => $id, 'slot' => (string) ($asked['slot'] ?? ''), 'text' => $text,
                'reason' => $text !== '' ? $text : (string) ($def['reason'] ?? '')], $hours, $state);
        }
        Cache::forget("players:{$this->server->uuid}:read:{$this->profile['id']}");
        foreach (array_keys($this->profile['lists'] ?? []) as $list) {
            Cache::forget("players:{$this->server->uuid}:list:{$this->profile['id']}:$list");
        }
        if ($answer['ok'] !== false) {
            $this->note($user, $action, $who, $name !== '' ? $name : $id, $id !== '' ? $id : null, $text, $hours, $lift, $answer['ok']);
        }

        return $answer;
    }

    /**
     * @param  array<string, mixed>  $def
     * @param  array<string, string>  $values
     * @return array{how: string, ok: bool|null, said: string|null}
     */
    private function run(string $action, array $def, array $values, int $hours, string $state): array
    {
        $lines = $def['run'];
        if ($values['slot'] !== '' && ! ctype_digit($values['slot'])) {
            throw new Refused('need_online', 422);
        }
        if (str_contains(implode($lines), '{slot}') && $values['slot'] === '') {
            $lines = isset($def['offline']) && $values['id'] !== '' ? $def['offline'] : throw new Refused('need_online', 422);
        }
        if (isset($def['time'])) {
            if ($hours > 0) {
                $values['time'] = strtr($def['time']['form'], ['{hours}' => (string) $hours, '{minutes}' => (string) ($hours * 60), '{seconds}' => (string) ($hours * 3600), '{days}' => (string) intdiv($hours, 24)]);
            } else {
                $lines = $def['forever_run'] ?? $lines;
                $values['time'] = (string) ($def['time']['forever'] ?? (isset($def['forever_run']) ? '' : throw new Refused('bad_time', 422)));
            }
        }
        $all = implode(' ', $lines);
        if (str_contains($all, '{id}') && $values['id'] === '') {
            throw new Refused('need_id', 422);
        }
        if (str_contains($all, '{num}')) {
            // DayZ takes a ban back by its number in the list as it is now.
            $bans = $this->profile['lists']['bans'];
            $entry = array_find(Answers::entries($bans['line'], $this->way()->ask($bans['command'], fn (): bool => false)), fn (array $one): bool => $one['id'] === $values['id']);
            $values['num'] = $entry['num'] ?? throw new Refused('gone', 404);
        }
        $commands = array_map(fn (string $line): string => Line::of($line, $values, $this->profile), $lines);
        $way = $this->way();
        $said = [];
        foreach ($commands as $n => $command) {
            $answer = $way->ask($command, fn (array $lines): bool => $lines !== []);
            $n === 0 && $said = Answers::shown($answer);
        }
        $said = array_slice($said, 0, 4);
        $bad = array_find($said, fn (string $one): bool => preg_match('/\b(unknown command|not found|no such|invalid|couldn\'t|could not|cannot|can\'t|failed|doesn\'t exist|does not exist|no player|usage:)/i', $one) === 1);

        // These games do not say "done" in one way: without a sentence that says no, all that is known is that it was sent.
        return ['how' => 'command', 'ok' => $bad === null ? null : false, 'said' => $said === [] ? null : mb_substr(implode("\n", $said), 0, 600)];
    }

    /** @param  array<string, mixed>  $asked  @return array{how: string, ok: bool|null, said: string|null} TShock's bans, over its REST */
    private function rest(string $action, string $name, array $asked, string $text, int $hours): array
    {
        $at = Remote::tshock($this->server, $this->profile);
        if ($action === 'ban') {
            $account = trim((string) ($asked['account'] ?? ''));
            $name !== '' || $account !== '' || throw new Refused('unsafe_name', 422);
            $query = ['identifier' => $account !== '' ? "acc:$account" : "name:$name", 'reason' => $text, 'start' => gmdate('Y-m-d H:i:s')];
            $hours > 0 && $query['end'] = gmdate('Y-m-d H:i:s', time() + 3600 * $hours);
            Remote::rest($this->server, $at, '/v3/bans/create', $query);
        } else {
            $id = (string) ($asked['id'] ?? '');
            $mine = array_filter((array) (Remote::rest($this->server, $at, '/v3/bans/list')['bans'] ?? []), fn (mixed $ban): bool => is_array($ban)
                && ((string) ($ban['identifier'] ?? '') === $id || in_array((string) ($ban['identifier'] ?? ''), ["name:$name", "acc:$name"], true)));
            $mine !== [] || throw new Refused('gone', 404);
            foreach ($mine as $ban) {
                Remote::rest($this->server, $at, '/v3/bans/destroy', ['ticketNumber' => (string) (int) $ban['ticket_number'], 'fullDelete' => 'true']);
            }
        }

        return ['how' => 'rest', 'ok' => true, 'said' => null];
    }

    /** @return array{how: string, ok: bool, said: null} adds a line to a list file, or takes its lines out */
    private function edit(string $list, bool $add, string $id, string $state): array
    {
        $def = $this->profile['lists'][$list];
        // The id stands alone on a line of a file: nothing in it may be read as something else.
        preg_match('/^[A-Za-z0-9_:\[\]-]{2,80}$/D', $id) === 1 || throw new Refused('bad_id', 422);
        ($def['when'] ?? 'always') !== 'off' || $state === 'offline' || throw new Refused('wait_off');
        Cache::lock("players:{$this->server->uuid}:write", 60)->block(15, function () use ($def, $add, $id): void {
            [$path, $old] = $this->listFile($def);
            if ($old !== null && str_starts_with($old, "\xFF\xFE")) {
                throw new Refused('broken', 409, basename($path));
            }
            $end = str_contains((string) $old, "\r\n") ? "\r\n" : "\n";
            $lines = $old === null || $old === '' ? [] : preg_split('/\r\n|\n/', rtrim($old, "\r\n"));
            $is = fn (string $line): bool => preg_match(Profiles::regex($def['line']), $line, $part) === 1 && ($part['id'] ?? null) === $id;
            if ($add) {
                if (array_any($lines, $is)) {
                    return;
                }
                $old !== null || ($def['create'] ?? false) || throw new Refused('no_file', 409, basename($path));
                $lines[] = str_replace('{id}', $id, $def['add']);
            } else {
                $lines = array_values(array_filter($lines, fn (string $line): bool => ! $is($line)));
            }
            $new = $lines === [] ? '' : implode($end, $lines).$end;
            if ($new !== (string) $old) {
                (new Files($this->server))->replace("/$path", $new, $old, fn (): bool => true);
            }
        });
        // The game reads this list again when told to.
        if (isset($def['then']) && $state === 'running') {
            $this->way()->ask($def['then'], fn (): bool => true);
        }

        return ['how' => 'file', 'ok' => true, 'said' => null];
    }

    private function note(?User $user, string $action, string $who, string $name, ?string $id, string $text, int $hours, ?int $lift, ?bool $ok): void
    {
        $everybody = $action === 'message';
        if ($action === 'ban' || $action === 'unban') {
            Store::settled($this->server, $who);
        }
        $everybody || Store::add($this->server, $user, $who, $name, $id, $action, $text, $hours > 0 && $action === 'ban' ? time() + 3600 * $hours : null, $lift);
        $event = $everybody ? 'say' : $action;
        $facts = array_filter(['name' => $name, 'text' => $text], fn (string $value): bool => $value !== '');
        if ($action === 'ban' && $hours > 0) {
            $event = 'ban-until';
            $facts['until'] = gmdate('Y-m-d H:i', time() + 3600 * $hours).' UTC';
        }
        $log = Activity::event("server:players.$event".($ok === null ? '-unsure' : ''))->subject($this->server)->property($facts);
        $user === null || $log->actor($user);
        $log->log();
    }

    /** Every minute: the bans whose time is over, for games that know no end of their own. */
    public static function lift(): void
    {
        $until = microtime(true) + 30;
        foreach (DB::table('plrs_log')->where('lift_at', '<=', time())->orderBy('lift_at')->limit(50)->get() as $row) {
            if (microtime(true) > $until) {
                return;
            }
            // Later and later, up to every 15 minutes. It is never given up.
            DB::table('plrs_log')->where('id', $row->id)->update(['lift_at' => time() + min(900, 60 * 2 ** min(4, (int) $row->tries)), 'tries' => min(1000, $row->tries + 1)]);
            try {
                $server = Server::query()->find($row->server_id);
                $profile = $server === null || $server->status !== null ? null : Profiles::of($server);
                if ($profile === null) {
                    continue;
                }
                (new self($server, $profile))->act(null, ['action' => 'unban', 'name' => $row->name, 'id' => $row->player_id]);
                Store::settled($server, $row->who);
            } catch (Refused|DaemonConnectionException) {
                // The server is off or the node away: tried again.
            } catch (Throwable $problem) {
                report($problem);
            }
        }
    }
}
