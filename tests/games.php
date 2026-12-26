<?php

// The other games through the real panel: every route as administrator, owner, subuser with and without the right, stranger and guest.
// The game is pretended: its console and state are answered here, as the documents say the game answers. Files are real, on a server of
// its own on the real node, which is deleted again. RCON, BattlEye and HTTP are answered by fake.php.
// docker cp tests <panel>:/tmp/players-tests && docker exec <panel> php /tmp/players-tests/games.php
declare(strict_types=1);

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Players\Others\Games;
use Pterodactyl\Contracts\Servers\CreatesServers;
use Pterodactyl\Contracts\Servers\DeletesServers;
use Pterodactyl\Facades\Daemon;
use Pterodactyl\Facades\Extensions;
use Pterodactyl\Models\ActivityLog;
use Pterodactyl\Models\Allocation;
use Pterodactyl\Models\Egg;
use Pterodactyl\Models\Subuser;
use Pterodactyl\Models\User;

require '/app/vendor/autoload.php';
$app = require '/app/bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();
$app->bind(Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class, fn () => new class
{
    public function handle($request, $next)
    {
        return $next($request);
    }
});
foreach ([Illuminate\Routing\Middleware\ThrottleRequests::class, Illuminate\Routing\Middleware\ThrottleRequestsWithRedis::class] as $limit) {
    $app->bind($limit, fn () => new class
    {
        public function handle($request, $next)
        {
            return $next($request);
        }
    });
}

/** The console and the state of a server, pretended. Its files stay with the real node. */
final class Pretend
{
    public string $state = 'running';

    /** @var list<string> */
    public array $lines = ['Server started'];

    /** @var list<string> every command that was sent */
    public array $sent = [];

    /** @var array<string, string> the start of a command => what the console prints */
    public array $replies = [];

    public function __construct(public readonly object $real) {}

    public function server($server, $node = null): object
    {
        return new class($this, $server)
        {
            public function __construct(private readonly Pretend $game, private readonly object $server) {}

            public function details(): array
            {
                return ['state' => $this->game->state, 'utilization' => []];
            }

            public function logs(int $lines = 100): array
            {
                return array_slice($this->game->lines, -$lines);
            }

            public function commands(array|string $commands): null
            {
                foreach ((array) $commands as $command) {
                    $this->game->sent[] = $command;
                    $this->game->lines[] = '> '.$command;
                    foreach ($this->game->replies as $start => $answer) {
                        if (str_starts_with($command, $start)) {
                            array_push($this->game->lines, ...explode("\n", $answer));
                            break;
                        }
                    }
                }

                return null;
            }

            public function files(): object
            {
                return $this->game->real->server($this->server)->files();
            }
        };
    }

    public function __call(string $name, array $with): mixed
    {
        return $this->real->$name(...$with);
    }
}

$wrong = $asked = 0;
$is = function (string $what, mixed $want, mixed $got) use (&$wrong, &$asked): void {
    $asked++;
    if ($want !== $got) {
        $wrong++;
        echo "WRONG $what: wanted ", json_encode($want, JSON_UNESCAPED_UNICODE), ', got ', json_encode($got, JSON_UNESCAPED_UNICODE), "\n";
    }
};
$last = null;
$server = null;
$ask = function (?User $user, string $method, string $path, array $body = []) use ($app, $kernel, &$last, &$server): int {
    $app->forgetScopedInstances();
    $request = Request::create("/api/client/servers/$server->uuid/extensions/players$path", $method, $method === 'GET' ? $body : [], server: ['HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/json'], content: $method === 'GET' ? null : json_encode($body));
    $app->instance('request', $request);
    $app['auth']->forgetGuards();
    if ($user) {
        $app['auth']->guard('web')->setUser($user->fresh());
    }
    $last = $kernel->handle($request);
    if ($last->getStatusCode() >= 500 && $last->getStatusCode() !== 502) {
        echo $last->getStatusCode(), " $path: ", substr($last->getContent(), 0, 600), "\n";
    }

    return $last->getStatusCode();
};
$json = function (?string $key = null) use (&$last): mixed {
    return data_get(json_decode($last->getContent(), true), $key);
};

$admin = User::query()->where('username', 'admin')->firstOrFail();
$own = strtolower(Str::random(6));
$person = fn (string $name): User => User::query()->forceCreate(['uuid' => (string) Str::uuid(), 'username' => "plrg-$own-$name", 'email' => "plrg-$own-$name@example.test", 'name_first' => 'Players', 'name_last' => $name, 'password' => Str::random(60), 'language' => 'en', 'root_admin' => false]);
[$owner, $full, $viewer, $none, $stranger] = [$person('owner'), $person('full'), $person('viewer'), $person('none'), $person('stranger')];
$base = Egg::query()->where('name', 'Test game')->firstOrFail();
$server = app(CreatesServers::class)->create(['name' => "Players games $own", 'description' => '', 'owner_id' => $owner->id, 'egg_id' => $base->id, 'image' => '~byteprint-game:1', 'startup' => 'python /game.py', 'environment' => [],
    'memory' => 128, 'swap' => 0, 'disk' => 100, 'io' => 500, 'cpu' => 50, 'database_limit' => 0, 'allocation_limit' => 1, 'backup_limit' => 0, 'allocation_id' => Allocation::query()->whereNull('server_id')->where('port', '>', 59000)->orderByDesc('id')->value('id')]);
$settings = Extensions::settings('players');
$before = ['mojang' => $settings->get('mojang'), 'console' => $settings->get('console'), 'strict' => $settings->get('strict'), 'profiles' => $settings->get('profiles')];
$settings->setMany(['strict' => true, 'profiles' => '']);
$eggs = [];
$fakes = [];
$spare = [];

try {
    for ($wait = 0; $wait < 90 && $server->fresh()->status !== null; $wait++) {
        sleep(1);
    }
    $server = $server->fresh();
    $is('installed', null, $server->status);
    $primary = $server->allocation_id;
    $port = 45900 + random_int(0, 40);
    $local = Allocation::query()->forceCreate(['node_id' => $server->node_id, 'ip' => '127.0.0.1', 'port' => $port, 'server_id' => $server->id]);
    $spare[] = $local->id;
    $files = Daemon::server($server)->files();
    $real = Daemon::getFacadeRoot();
    $game = new Pretend($real);
    Daemon::swap($game);

    $all = ['websocket.connect', 'control.console', 'file.read', 'file.read-content', 'file.update', 'file.create', 'ext.players.view', 'ext.players.inventory', 'ext.players.moderate', 'ext.players.operator'];
    foreach ([[$full, $all], [$viewer, ['websocket.connect', 'file.read-content', 'ext.players.view']], [$none, ['websocket.connect', 'control.console', 'file.read-content']]] as [$user, $rights]) {
        Subuser::query()->forceCreate(['user_id' => $user->id, 'server_id' => $server->id, 'permissions' => $rights]);
    }

    $become = function (string $name) use (&$eggs, &$server, $base): void {
        $egg = $eggs[$name] ?? null;
        if ($egg === null) {
            $egg = $base->replicate();
            // The test egg is a copy of a Minecraft egg: without its EULA feature it is some other game.
            $egg->forceFill(['name' => $name, 'uuid' => (string) Str::uuid(), 'features' => []])->save();
            $eggs[$name] = $egg;
        }
        $server->forceFill(['egg_id' => $egg->id])->save();
        $server = $server->fresh();
        foreach (Cache::getStore() instanceof Illuminate\Cache\ArrayStore ? [] : ['rust', 'zomboid', 'ark-se', 'ark-sa', 'palworld', '7dtd', 'cs2', 'gmod', 'tf2', 'factorio', 'unturned', 'valheim', 'dst', 'terraria', 'conan', 'dayz', 'reforger', 'squad', 'fivem', 'mygame'] as $id) {
            Cache::forget("players:$server->uuid:read:$id");
            Cache::forget("players:$server->uuid:seen");
            foreach (['bans', 'allow', 'admins'] as $list) {
                Cache::forget("players:$server->uuid:list:$id:$list");
            }
        }
    };
    $write = function (string $path, string $text) use ($files): void {
        $files->putContent($path, $text);
    };
    $fake = function (string $kind, int $at, string $secret) use (&$fakes): void {
        $fakes[] = proc_open([PHP_BINARY, __DIR__.'/fake.php', $kind, (string) $at, $secret], [], $pipes);
        usleep(500_000);
    };
    $stopFakes = function () use (&$fakes): void {
        foreach ($fakes as $process) {
            proc_terminate($process);
            proc_close($process);
        }
        $fakes = [];
    };

    /** Every route, for everybody who has no business with it, and for those who have. */
    $routes = function (string $label, string $action, array $about) use ($ask, $json, $is, $owner, $admin, $full, $viewer, $none, $stranger): void {
        $do = ['action' => $action] + $about;
        $note = ['who' => 'n:somebody', 'name' => 'Somebody', 'text' => 'kept an eye on'];
        foreach ([['admin', $admin, 200], ['owner', $owner, 200], ['full', $full, 200], ['viewer', $viewer, 200], ['none', $none, 403], ['stranger', $stranger, 404], ['guest', null, 401]] as [$role, $user, $sees]) {
            $is("$label $role list", $sees, $ask($user, 'GET', ''));
            $is("$label $role here", $sees, $ask($user, 'GET', '/here'));
            $is("$label $role record", $sees, $ask($user, 'GET', '/record', ['who' => 'n:somebody']));
            // Only those who may moderate write and remove notes and act.
            $may = in_array($role, ['admin', 'owner', 'full'], true);
            $no = $sees === 200 ? 403 : $sees;
            $is("$label $role note", $may ? 201 : $no, $ask($user, 'POST', '/note', $note));
            $is("$label $role act", $may ? 200 : $no, $ask($user, 'POST', '/do', $do));
            $is("$label $role person", $sees === 200 ? 404 : $sees, $ask($user, 'GET', '/person', ['who' => 'x']));
            $is("$label $role days", $sees, $ask($user, 'GET', '/history'));
        }
        $ask($viewer, 'GET', '');
        $is("$label viewer gets no buttons", [], array_keys((array) $json('features')));
        $ask($viewer, 'GET', '/record', ['who' => 'n:somebody']);
        $is("$label viewer may not write", false, $json('can.note'));
        $number = $json('history.0.number');
        $is("$label viewer removes no note", 403, $ask($viewer, 'DELETE', '/note', ['number' => $number]));
        $is("$label owner removes it", 204, $ask($owner, 'DELETE', '/note', ['number' => $number]));
        $is("$label gone", 404, $ask($owner, 'DELETE', '/note', ['number' => $number]));
    };
    $do = fn (array $body, ?User $by = null): int => $ask($by ?? $full, 'POST', '/do', $body);
    $sent = function (callable $run) use ($game): array {
        $at = count($game->sent);
        $run();

        return array_slice($game->sent, $at);
    };
    $unsafe = ['x" quit', "x\nquit", "x\rquit", "x\u{2028}quit", 'x\\'];

    // Rust.
    $become('Rust');
    $game->replies = ['playerlist' => "[\n  {\n    \"SteamID\": \"76561198000000001\",\n    \"DisplayName\": \"Ada \\\"; quit\",\n    \"Ping\": 20,\n    \"ConnectedSeconds\": 60,\n    \"VoiationLevel\": 0.0\n  }\n]"];
    $files->createDirectory('server', '/');
    $write('/server/rust/cfg/bans.cfg', "banid 76561198000000009 \"Cheater\" \"aimbot\"\n");
    $write('/server/rust/cfg/users.cfg', "ownerid 76561198000000005 \"Boss\" \"me\"\n");
    $is('rust', 200, $ask($full, 'GET', ''));
    $is('rust list', ['other', 'rust', 'ok', 1, 'Ada "; quit'], [$json('game'), $json('profile.id'), $json('read.how'), $json('count'), $json('people.0.name')]);
    $is('rust bans', ['76561198000000009', 'Cheater', 'aimbot'], [$json('lists.bans.entries.0.id'), $json('lists.bans.entries.0.name'), $json('lists.bans.entries.0.reason')]);
    $is('rust admins', 'Boss', $json('lists.admins.entries.0.name'));
    $is('rust features', ['on', 'id', true], [$json('features.ban.state'), $json('features.ban.by'), $json('features.ban.reason')]);
    $is('rust times', [0, 1, 24, 72, 168, 720], $json('times'));
    $routes('rust', 'kick', ['id' => '76561198000000001', 'name' => 'Ada']);
    $lines = $sent(fn () => $is('rust ban', 200, $do(['action' => 'ban', 'id' => '76561198000000001', 'name' => 'Ada', 'text' => 'griefing', 'hours' => 24])));
    $is('rust ban line', ['banid 76561198000000001 "Ada" "griefing" 24', 'server.writecfg'], $lines);
    $is('rust told as sent', null, $json('ok'));
    $lines = $sent(fn () => $do(['action' => 'kick', 'id' => '76561198000000001', 'name' => 'Ada']));
    $is('rust kick line', ['kick 76561198000000001 ""'], $lines);
    foreach ($unsafe as $n => $bad) {
        $lines = $sent(fn () => $is("rust unsafe name $n", 422, $do(['action' => 'ban', 'id' => '76561198000000001', 'name' => $bad, 'text' => 'x'])));
        $is("rust unsafe name $n sends nothing", [], $lines);
        $lines = $sent(fn () => $do(['action' => 'kick', 'id' => '76561198000000001', 'name' => 'Ada', 'text' => $bad]));
        // Line breaks in a reason become spaces; quotes and backslashes are refused.
        $is("rust unsafe reason $n is one line", true, count($lines) <= 1 && preg_match('/[\r\n"\\\\]quit/', implode($lines)) !== 1);
    }
    foreach (['abc', '7656119800000000', '76561198000000001 quit', '*'] as $n => $bad) {
        $lines = $sent(fn () => $is("rust bad id $n", 422, $do(['action' => 'kick', 'id' => $bad])));
        $is("rust bad id $n sends nothing", [], $lines);
    }
    $is('rust no allowlist', 422, $do(['action' => 'allow', 'id' => '76561198000000001']));
    $is('rust odd time', 422, $do(['action' => 'ban', 'id' => '76561198000000001', 'name' => 'Ada', 'hours' => 5]));
    $ask($full, 'GET', '/record', ['who' => '76561198000000001']);
    $is('rust history', true, in_array('ban', array_column((array) $json('history'), 'action'), true));
    $ask($full, 'GET', '');
    $is('rust banned from here', true, in_array('76561198000000001', array_column((array) $json('banned'), 'id'), true));
    $lines = $sent(fn () => $do(['action' => 'unban', 'id' => '76561198000000001', 'name' => 'Ada']));
    $is('rust unban', ['unban 76561198000000001', 'server.writecfg'], $lines);
    $game->replies['kick'] = 'Player not found';
    $do(['action' => 'kick', 'id' => '76561198000000001']);
    $is('rust a no is a no', [false, 'Player not found'], [$json('ok'), $json('said')]);
    $game->state = 'offline';
    $ask($full, 'GET', '');
    $is('rust off', ['off', 'offline', 'offline'], [$json('read.how'), $json('features.kick.state'), $json('lists.bans.problem') ?? 'offline']);
    $lines = $sent(fn () => $is('rust off act', 409, $do(['action' => 'kick', 'id' => '76561198000000001'])));
    $is('rust off sends nothing', [[], 'offline'], [$lines, $json('stop')]);
    $game->state = 'running';
    $game->replies = ['playerlist' => 'Something new nobody knows from 203.0.113.9:28015'];
    $become('Rust');
    $ask($full, 'GET', '');
    $is('rust unreadable is shown', ['raw', ['Something new nobody knows from (address)']], [$json('read.how'), $json('read.raw')]);

    // Quick is what is known without asking the game: nothing is sent and nothing written down.
    $become('Rust');
    $seen = fn (): int => DB::table('plrs_seen')->where('server_id', $server->id)->count();
    $forget = function () use (&$server): void {
        DB::table('plrs_seen')->where('server_id', $server->id)->delete();
        Cache::forget("players:$server->uuid:seen");
    };
    $game->state = 'running';
    $game->replies = ['playerlist' => '[{"SteamID": "76561198000000001", "DisplayName": "Ada", "Ping": 20}]'];
    $forget();
    $lines = $sent(fn () => $is('quick', 200, $ask($full, 'GET', '', ['quick' => 1])));
    $is('quick asks nothing and writes nothing', [[], 'asking', 'asking', 0], [$lines, $json('read.how'), $json('lists.bans.problem'), $seen()]);
    $ask($full, 'GET', '');
    $is('a whole answer writes who was seen', 1, $seen());
    DB::table('plrs_seen')->where('server_id', $server->id)->delete();
    $ask($full, 'GET', '');
    $is('not twice within a minute', 0, $seen());
    $forget();
    $breaks = true;
    DB::listen(function ($query) use (&$breaks): void {
        if ($breaks && str_contains($query->sql, 'plrs_log') && str_starts_with($query->sql, 'select')) {
            throw new RuntimeException('made to fail');
        }
    });
    ob_start();
    $status = $ask($full, 'GET', '');
    ob_end_clean();
    $breaks = false;
    $is('a request that fails writes nothing', [500, 0], [$status, $seen()]);

    // A renamed egg that was copied from a Minecraft egg: the start command says what it is.
    $become('Somebody renamed this');
    $startup = $server->startup;
    $eggs['Somebody renamed this']->forceFill(['features' => ['eula']])->save();
    $server->forceFill(['startup' => './RustDedicated -batchmode'])->save();
    $server = $server->fresh();
    $ask($full, 'GET', '/here');
    $is('renamed is found for the menu', [true, 'Rust'], [$json('here'), $json('other')]);
    $ask($full, 'GET', '', ['quick' => 1]);
    $is('renamed is found for the page', 'rust', $json('profile.id'));
    $server->forceFill(['startup' => $startup])->save();
    $server = $server->fresh();

    // Text console games: the list, then one of each thing they can do. [egg, reply to the list, expected names, actions => expected lines]
    $id64 = '76561198000000001';
    $eos = '0002a10186d9424436bf2f1c65c8da1c';
    $status = "# userid name uniqueid connected ping loss state adr\n#      2 \"Ada\" STEAM_0:1:123 05:12 40 0 active 203.0.113.7:27005";
    $console = [
        ['Project Zomboid', 'players', "Players connected (1): \n-Ada Lovelace", ['Ada Lovelace'], [
            [['action' => 'message', 'text' => 'hello'], ['servermsg "hello"']],
            [['action' => 'kick', 'name' => 'Ada Lovelace', 'text' => 'afk'], ['kickuser "Ada Lovelace" -r "afk"']],
            [['action' => 'ban', 'name' => 'Ada Lovelace'], ['banuser "Ada Lovelace"']],
            [['action' => 'unban', 'name' => 'Ada Lovelace'], ['unbanuser "Ada Lovelace"']],
            [['action' => 'disallow', 'name' => 'Ada'], ['removeuserfromwhitelist "Ada"']],
            [['action' => 'op', 'name' => 'Ada'], ['setaccesslevel "Ada" "admin"']],
            [['action' => 'deop', 'name' => 'Ada'], ['setaccesslevel "Ada" "none"']],
        ], ['allow']],
        ['ARK: Survival Evolved', 'ListPlayers', "0. Ada, $id64 ", ['Ada'], [
            [['action' => 'message', 'text' => 'hello all'], ['ServerChat hello all']],
            [['action' => 'kick', 'id' => $id64], ["KickPlayer $id64"]],
            [['action' => 'ban', 'id' => $id64], ["BanPlayer $id64"]],
            [['action' => 'unban', 'id' => $id64], ["UnbanPlayer $id64"]],
            [['action' => 'allow', 'id' => $id64], ["AllowPlayerToJoinNoCheck $id64"]],
            [['action' => 'disallow', 'id' => $id64], ["DisallowPlayerToJoinNoCheck $id64"]],
        ], []],
        ['ARK: Survival Ascended', 'ListPlayers', "0. Ada, $eos", ['Ada'], [[['action' => 'kick', 'id' => $eos], ["KickPlayer $eos"]]], ['op']],
        ['Palworld', 'ShowPlayers', "name,playeruid,steamid\nAda,123456,$id64", ['Ada'], [
            [['action' => 'message', 'text' => 'back in five'], ['Broadcast back_in_five']],
            [['action' => 'kick', 'id' => $id64], ["KickPlayer $id64"]],
            [['action' => 'ban', 'id' => $id64], ["BanPlayer $id64"]],
            [['action' => 'unban', 'id' => $id64], ["UnBanPlayer $id64"]],
        ], ['allow', 'op']],
        ['7 Days to Die', 'lp', "0. id=171, Ada, pos=(1.0, 2.0, 3.0), rot=(0.0, 0.0, 0.0), remote=True, health=100, pltfmid=Steam_$id64, crossid=EOS_1, ip=203.0.113.4, ping=13\nTotal of 1 in the game", ['Ada'], [
            [['action' => 'message', 'text' => 'hello'], ['say "hello"']],
            [['action' => 'kick', 'slot' => '171', 'name' => 'Ada'], ['kick 171']],
            [['action' => 'ban', 'id' => "Steam_$id64", 'hours' => 24], ["ban add Steam_$id64 24 hours \"\""]],
            [['action' => 'ban', 'id' => "Steam_$id64", 'text' => 'cheat'], ["ban add Steam_$id64 10 years \"cheat\""]],
            [['action' => 'unban', 'id' => "Steam_$id64"], ["ban remove Steam_$id64"]],
        ], ['allow', 'op']],
        ['Counter-Strike 2', 'status', "---------players--------\n  id     time ping loss      state   rate adr name\n       2    01:08   26    0     active 786432 203.0.113.9:27005 'Sune'\n#end", ['Sune'], [
            [['action' => 'message', 'text' => 'gg'], ['say gg']],
            [['action' => 'kick', 'slot' => '2', 'name' => 'Sune', 'text' => 'afk'], ['kickid 2 "afk"']],
        ], ['ban', 'allow', 'op']],
        ['Garrys Mod', 'status', $status, ['Ada'], [
            [['action' => 'kick', 'slot' => '2', 'name' => 'Ada'], ['kickid 2']],
            [['action' => 'ban', 'slot' => '2', 'id' => 'STEAM_0:1:123', 'hours' => 1], ['banid 60 2 kick', 'writeid']],
            [['action' => 'ban', 'id' => 'STEAM_0:1:123'], ['banid 0 STEAM_0:1:123', 'writeid']],
            [['action' => 'unban', 'id' => 'STEAM_0:1:123'], ['removeid STEAM_0:1:123', 'writeid']],
        ], ['allow', 'op']],
        ['Team Fortress 2', 'status', $status, ['Ada'], [[['action' => 'message', 'text' => 'gg'], ['say gg']]], ['allow']],
        ['Factorio', '/players online', "Online players (1):\n  Zed (online)", ['Zed'], [
            [['action' => 'message', 'text' => 'hello'], ['/shout hello']],
            [['action' => 'kick', 'name' => 'Zed', 'text' => 'take a break'], ['/kick Zed take a break']],
            [['action' => 'ban', 'name' => 'Zed'], ['/ban Zed']],
            [['action' => 'unban', 'name' => 'Zed'], ['/unban Zed']],
            [['action' => 'allow', 'name' => 'Zed'], ['/whitelist add Zed']],
            [['action' => 'disallow', 'name' => 'Zed'], ['/whitelist remove Zed']],
            [['action' => 'op', 'name' => 'Zed'], ['/promote Zed']],
            [['action' => 'deop', 'name' => 'Zed'], ['/demote Zed']],
        ], []],
        ['Unturned', 'Players', 'Ada, Benno', [], [
            [['action' => 'message', 'text' => 'hello'], ['Say hello']],
            [['action' => 'kick', 'name' => 'John Smith', 'text' => 'loud'], ['Kick John Smith/loud']],
            [['action' => 'ban', 'name' => 'Ada', 'hours' => 1], ['Ban Ada/Banned/3600']],
            [['action' => 'ban', 'name' => 'Ada', 'text' => 'cheat'], ['Ban Ada/cheat']],
            [['action' => 'unban', 'id' => $id64], ["Unban $id64"]],
            [['action' => 'allow', 'id' => $id64], ["Permit $id64/panel"]],
            [['action' => 'disallow', 'id' => $id64], ["Unpermit $id64"]],
            [['action' => 'op', 'id' => $id64], ["Admin $id64"]],
            [['action' => 'deop', 'id' => $id64], ["Unadmin $id64"]],
        ], []],
        ["Don't Starve Together", 'c_listallplayers()', '[00:12:01]: [1] (KU_abc123XY) Wilson <wilson>', ['Wilson'], [
            [['action' => 'message', 'text' => 'hello'], ['c_announce("hello")']],
            [['action' => 'kick', 'id' => 'KU_abc123XY'], ['TheNet:Kick("KU_abc123XY")']],
            [['action' => 'ban', 'id' => 'KU_abc123XY', 'hours' => 1], ['TheNet:BanForTime("KU_abc123XY", 3600)']],
            [['action' => 'ban', 'id' => 'KU_abc123XY'], ['TheNet:Ban("KU_abc123XY")']],
        ], []],
    ];
    foreach ($console as [$egg, $command, $answer, $names, $actions, $lacks]) {
        $become($egg);
        $game->replies = [$command => $answer];
        $is("$egg", 200, $ask($full, 'GET', ''));
        $is("$egg names", [$names === [] ? 'raw' : 'ok', $names], [$json('read.how'), array_column((array) $json('people'), 'name')]);
        foreach ($lacks as $lack) {
            $ask($full, 'GET', '');
            $is("$egg has no $lack", [null, true], [$json("features.$lack"), $json("missing.$lack") !== null]);
            $lines = $sent(fn () => $is("$egg refuses $lack", 422, $do(['action' => $lack, 'name' => 'Ada', 'id' => $id64])));
            $is("$egg $lack sends nothing", [], array_values(array_diff($lines, [$command])));
        }
        $routes($egg, $actions[0][0]['action'], $actions[0][0]);
        foreach ($actions as $n => [$body, $want]) {
            $lines = $sent(fn () => $is("$egg do $n {$body['action']}", 200, $do($body)));
            $is("$egg line $n {$body['action']}", $want, $lines);
        }
        if (isset($actions[0][0]['text'])) {
            foreach ($unsafe as $n => $bad) {
                $lines = $sent(fn () => $do(['action' => 'message', 'text' => $bad]));
                $is("$egg unsafe $n stays one value", true, count($lines) <= 1 && preg_match('/[\r\n\x{2028}]|[\\\\"] ?quit/u', implode($lines)) !== 1);
            }
        }
    }

    // The way to the game's own page: only where that extension runs, and only for whoever may open it.
    $become('Factorio');
    $ask($admin, 'GET', '');
    $is('no way to a page that is not there', Extensions::isAvailable('factorio') ? 'factorio' : null, $json('page'));
    $repository = Extensions::getFacadeRoot();
    Extensions::swap(new class($repository)
    {
        public function __construct(private readonly object $real) {}

        public function isAvailable(string $id): bool
        {
            return $id === 'factorio' || $this->real->isAvailable($id);
        }

        public function __call(string $name, array $with): mixed
        {
            return $this->real->$name(...$with);
        }
    });
    // Only in front of the facade: whatever asks the container by type still needs the real one.
    $app->instance($repository::class, $repository);
    $ask($admin, 'GET', '');
    $is('the way to the page of Factorio', 'factorio', $json('page'));
    $ask($viewer, 'GET', '');
    $is('not without the right to see it', null, $json('page'));
    $become('Rust');
    $ask($admin, 'GET', '');
    $is('not on another game', null, $json('page'));
    Extensions::swap($repository);

    // A ban the game knows no end for is lifted by the panel.
    $become('Factorio');
    $is('timed', 200, $do(['action' => 'ban', 'name' => 'Zed', 'hours' => 1]));
    $is('timed waits', 1, DB::table('plrs_log')->where('server_id', $server->id)->whereNotNull('lift_at')->count());
    DB::table('plrs_log')->where('server_id', $server->id)->whereNotNull('lift_at')->update(['lift_at' => time() - 5]);
    $game->state = 'offline';
    $lines = $sent(fn () => Players\Timed::run());
    $is('not while off', [[], 1], [$lines, DB::table('plrs_log')->where('server_id', $server->id)->whereNotNull('lift_at')->count()]);
    $game->state = 'running';
    DB::table('plrs_log')->where('server_id', $server->id)->whereNotNull('lift_at')->update(['lift_at' => time() - 5]);
    $lines = $sent(fn () => Players\Timed::run());
    $is('lifted', [['/unban Zed'], 0], [$lines, DB::table('plrs_log')->where('server_id', $server->id)->whereNotNull('lift_at')->count()]);
    $is('lift logged', true, DB::table('plrs_log')->where('server_id', $server->id)->where('action', 'unban')->whereNull('by_id')->exists());

    // Files: Valheim, DST, ARK and TF2 admins.
    $become('Valheim');
    $files->createDirectory('.config', '/');
    $write('/.config/unity3d/IronGate/Valheim/bannedlist.txt', "// List banned players  ID\nSteam_76561198000000009\n");
    $ask($full, 'GET', '');
    $is('valheim', ['none', ['Steam_76561198000000009'], true], [$json('read.how'), array_column((array) $json('lists.bans.entries'), 'id'), $json('missing.kick') !== null]);
    $routes('valheim', 'ban', ['id' => 'Steam_76561198000000001']);
    $is('valheim ban', 200, $do(['action' => 'ban', 'id' => 'Steam_76561198000000001']));
    $is('valheim file', "// List banned players  ID\nSteam_76561198000000009\nSteam_76561198000000001\n", $files->getContent('/.config/unity3d/IronGate/Valheim/bannedlist.txt'));
    $is('valheim unban', 200, $do(['action' => 'unban', 'id' => 'Steam_76561198000000009']));
    $is('valheim file after', "// List banned players  ID\nSteam_76561198000000001\n", $files->getContent('/.config/unity3d/IronGate/Valheim/bannedlist.txt'));
    $is('valheim allow', 200, $do(['action' => 'allow', 'id' => 'Steam_76561198000000002']));
    $is('valheim op', 200, $do(['action' => 'op', 'id' => 'Steam_76561198000000002']));
    $is('valheim files made', ["Steam_76561198000000002\n", "Steam_76561198000000002\n"], [$files->getContent('/.config/unity3d/IronGate/Valheim/permittedlist.txt'), $files->getContent('/.config/unity3d/IronGate/Valheim/adminlist.txt')]);
    foreach (["Steam_1\nSteam_2", 'x y', '../x', 'Steam_1 //'] as $n => $bad) {
        $is("valheim bad id $n", 422, $do(['action' => 'ban', 'id' => $bad]));
    }
    $become("Don't Starve Together");
    $game->replies = [];
    $files->createDirectory('DoNotStarveTogether', '/');
    $write('/DoNotStarveTogether/config/server/blocklist.txt', "KU_abc123XY\n");
    $ask($full, 'GET', '');
    $is('dst waits', ['wait_off', 'wait_off'], [$json('features.unban.state'), $json('features.op.state')]);
    $is('dst running', 409, $do(['action' => 'unban', 'id' => 'KU_abc123XY']));
    $game->state = 'offline';
    $is('dst off', 200, $do(['action' => 'unban', 'id' => 'KU_abc123XY']));
    $is('dst file', '', $files->getContent('/DoNotStarveTogether/config/server/blocklist.txt'));
    $game->state = 'running';
    $become('Team Fortress 2');
    $write('/tf/addons/sourcemod/configs/admins_simple.ini', "// admins\n");
    $lines = $sent(fn () => $is('tf2 admin', 200, $do(['action' => 'op', 'id' => 'STEAM_0:1:123'])));
    $is('tf2 admin file', ["// admins\n\"STEAM_0:1:123\" \"99:z\"\n", ['sm_reloadadmins']], [$files->getContent('/tf/addons/sourcemod/configs/admins_simple.ini'), $lines]);
    $is('tf2 admin gone', 200, $do(['action' => 'deop', 'id' => 'STEAM_0:1:123']));
    $is('tf2 file back', "// admins\n", $files->getContent('/tf/addons/sourcemod/configs/admins_simple.ini'));

    // RCON and BattlEye, at the server's own address and port only.
    $server->forceFill(['allocation_id' => $local->id])->save();
    $server = $server->fresh();
    $files->createDirectory('ConanSandbox', '/');
    $ini = fn (int $at, string $on = '1') => $write('/ConanSandbox/Saved/Config/LinuxServer/Game.ini', "[RconPlugin]\nRconEnabled=$on\nRconPassword=s3cret-rcon\nRconPort=$at\n");
    $become('Conan Exiles');
    $ini($port);
    $fake('rcon', $port, 's3cret-rcon');
    $is('conan', 200, $ask($full, 'GET', ''));
    $is('conan list', ['ok', 'Ada the Bold', '76561198000000000'], [$json('read.how'), $json('people.0.character'), $json('people.0.id')]);
    $is('conan only reads', [[], true], [array_keys((array) $json('features')), str_contains(implode((array) $json('lists.bans.raw')), 'cheating')]);
    $is('password never shown', false, str_contains($last->getContent(), 's3cret'));
    foreach ([[$port + 1, '1', 'port'], [$port, '0', 'rcon_off']] as [$at, $on, $code]) {
        $ini($at, $on);
        $become('Conan Exiles');
        $ask($full, 'GET', '');
        $is("conan $code", ['setup', $code], [$json('read.how'), $json('read.problem.code')]);
    }
    $write('/ConanSandbox/Saved/Config/LinuxServer/Game.ini', "[RconPlugin]\nRconEnabled=1\nRconPassword=wrong\nRconPort=$port\n");
    $become('Conan Exiles');
    $ask($full, 'GET', '');
    $is('conan wrong password', 'wrong_password', $json('read.problem.code'));
    $stopFakes();
    $port2 = $port;

    $become('Squad');
    $files->createDirectory('SquadGame', '/');
    $write('/SquadGame/ServerConfig/Rcon.cfg', "IP=0.0.0.0\nPort=$port\nPassword=s3cret-rcon\n");
    $write('/SquadGame/ServerConfig/Bans.cfg', "N/A Banned:76561198000000009:0 //tk\n");
    $fake('rcon', $port, 's3cret-rcon');
    $ask($full, 'GET', '');
    $is('squad', ['ok', 'Benno', '76561198000000001', '76561198000000009'], [$json('read.how'), $json('people.0.name'), $json('people.0.id'), $json('lists.bans.entries.0.id')]);
    $routes('squad', 'kick', ['slot' => '7', 'name' => 'Benno']);
    @unlink(__DIR__."/fake-$port.log");
    $is('squad kick', 200, $do(['action' => 'kick', 'slot' => '7', 'name' => 'Benno', 'text' => 'afk']));
    $is('squad ban', 200, $do(['action' => 'ban', 'slot' => '7', 'id' => '76561198000000001', 'name' => 'Benno', 'hours' => 72, 'text' => 'tk']));
    $is('squad message', 200, $do(['action' => 'message', 'text' => 'hi']));
    $is('squad commands', "AdminKickById 7 afk\nAdminBan \"76561198000000001\" 3d tk\nAdminBroadcast hi\n", (string) @file_get_contents(__DIR__."/fake-$port.log"));
    $is('squad hours it cannot', 422, $do(['action' => 'ban', 'id' => '76561198000000001', 'hours' => 1]));
    $is('squad unban', 200, $do(['action' => 'unban', 'id' => '76561198000000009']));
    $is('squad unbanned', '', $files->getContent('/SquadGame/ServerConfig/Bans.cfg'));
    $stopFakes();

    $become('DayZ');
    $files->createDirectory('battleye', '/');
    $write('/battleye/BEServer_x64.cfg', "RConPassword s3cret-be\nRConPort $port\n");
    $fake('battleye', $port, 's3cret-be');
    $ask($full, 'GET', '');
    $is('dayz', ['ok', ['Ada Lovelace', 'Cleo']], [$json('read.how'), array_column((array) $json('people'), 'name')]);
    $is('dayz bans', ['331e64806b30277076963283eea16438'], array_column((array) $json('lists.bans.entries'), 'id'));
    $routes('dayz', 'kick', ['slot' => '0', 'name' => 'Ada']);
    @unlink(__DIR__."/fake-$port.log");
    $do(['action' => 'kick', 'slot' => '0', 'name' => 'Ada', 'text' => 'bye']);
    $do(['action' => 'ban', 'slot' => '0', 'id' => '331e64806b30277076963283eea16438', 'hours' => 1, 'text' => 'x']);
    $do(['action' => 'ban', 'id' => '0123456789abcdef0123456789abcdef']);
    $do(['action' => 'unban', 'id' => '331e64806b30277076963283eea16438']);
    $do(['action' => 'message', 'text' => 'hi']);
    $is('dayz commands', "kick 0 bye\nban 0 60 x\nwriteBans\naddBan 0123456789abcdef0123456789abcdef 0\nwriteBans\nbans\nremoveBan 0\nwriteBans\nsay -1 hi\n", (string) @file_get_contents(__DIR__."/fake-$port.log"));
    $is('dayz unknown ban', 404, $do(['action' => 'unban', 'id' => str_repeat('a', 32)]));
    $is('dayz password never shown', false, str_contains($last->getContent(), 's3cret'));
    $stopFakes();

    $become('Arma Reforger');
    $write('/config.json', json_encode(['rcon' => ['address' => '0.0.0.0', 'port' => $port, 'password' => 's3cret-reforger']]));
    $fake('battleye', $port, 's3cret-reforger');
    $ask($full, 'GET', '');
    $is('reforger', ['ok', 'kolya_500', [1, 24, 72, 168, 720]], [$json('read.how'), $json('people.0.name'), $json('times')]);
    @unlink(__DIR__."/fake-$port.log");
    $uid = '0ac6169c-15e4-4b5d-8073-08e602583069';
    $do(['action' => 'kick', 'slot' => '1', 'name' => 'kolya_500']);
    $do(['action' => 'ban', 'slot' => '1', 'id' => $uid, 'hours' => 1]);
    $do(['action' => 'unban', 'id' => $uid]);
    $is('reforger commands', "kick 1\nban create 1 3600 \"Banned\"\nban remove $uid\n", (string) @file_get_contents(__DIR__."/fake-$port.log"));
    $is('reforger not for good', 422, $do(['action' => 'ban', 'slot' => '1', 'id' => $uid]));
    $stopFakes();

    // FiveM: its own list over HTTP, with the token from server.cfg.
    $become('FiveM');
    $write('/server.cfg', "sv_maxclients 8\n");
    $ask($full, 'GET', '');
    $is('fivem no token', 'no_token', $json('read.problem.code'));
    $write('/server.cfg', "set sv_playersToken \"s3cret-token\"\n");
    $fake('fivem', $port, 's3cret-token');
    $become('FiveM');
    $ask($full, 'GET', '');
    $is('fivem', ['ok', 'Ada', 'license:abc123', '3'], [$json('read.how'), $json('people.0.name'), $json('people.0.id'), $json('people.0.slot')]);
    $is('fivem secrets and addresses', [false, false], [str_contains($last->getContent(), 's3cret'), str_contains($last->getContent(), '203.0.113')]);
    $routes('fivem', 'kick', ['slot' => '3', 'name' => 'Ada']);
    $lines = $sent(fn () => $do(['action' => 'kick', 'slot' => '3', 'name' => 'Ada', 'text' => 'bye']));
    $is('fivem kick', ['clientkick 3 bye'], $lines);
    $is('fivem no ban', 422, $do(['action' => 'ban', 'slot' => '3']));
    $stopFakes();

    // TShock: REST when it is on, the console otherwise.
    $become('TShock');
    $files->createDirectory('tshock', '/');
    $write('/tshock/config.json', json_encode(['Settings' => ['RestApiEnabled' => false]]));
    $game->replies = ['playing' => "Online Players (1/8)\nAda"];
    $ask($full, 'GET', '');
    $is('tshock without rest', ['raw', 'rcon_off', 'setup'], [$json('read.how'), $json('read.problem.code'), $json('features.ban.state')]);
    $write('/tshock/config.json', json_encode(['Settings' => ['RestApiEnabled' => true, 'RestApiPort' => $port, 'ApplicationRestTokens' => ['s3cret-rest' => ['Username' => 'panel']]]]));
    $fake('tshock', $port, 's3cret-rest');
    $become('TShock');
    $ask($full, 'GET', '');
    $is('tshock rest', ['ok', 'Ada', ['name:Benno']], [$json('read.how'), $json('people.0.name'), array_column((array) $json('lists.bans.entries'), 'id')]);
    $is('tshock token never shown', false, str_contains($last->getContent(), 's3cret'));
    @unlink(__DIR__."/fake-$port.log");
    $is('tshock ban', 200, $do(['action' => 'ban', 'name' => 'Cleo', 'hours' => 1, 'text' => 'a & b']));
    $is('tshock ok', true, $json('ok'));
    $is('tshock unban', 200, $do(['action' => 'unban', 'name' => 'Benno', 'id' => 'name:Benno']));
    $requests = (string) @file_get_contents(__DIR__."/fake-$port.log");
    $is('tshock requests', [true, true], [str_contains($requests, 'identifier=name%3ACleo&reason=a%20%26%20b'), str_contains($requests, 'ticketNumber=4')]);
    $stopFakes();
    $server->forceFill(['allocation_id' => $primary])->save();
    $server = $server->fresh();

    // A profile of the owner.
    $settings->setMany(['profiles' => json_encode([['id' => 'mygame', 'name' => 'My game', 'way' => 'console', 'match' => ['eggs' => ['arma 3']], 'list' => ['command' => 'who', 'line' => '^player (?<name>.+)$'], 'actions' => ['kick' => ['run' => ['boot {name}']]]]])]);
    // A game Plans knows and no profile here describes. With Plans, an egg it does not know stays closed until the owner opens it.
    $become('Arma 3');
    $game->replies = ['who' => "player Ada\nplayer Benno"];
    $ask($full, 'GET', '');
    $is('own game', ['mygame', ['Ada', 'Benno'], ['kick']], [$json('profile.id'), array_column((array) $json('people'), 'name'), array_keys((array) $json('features'))]);
    $lines = $sent(fn () => $do(['action' => 'kick', 'name' => 'Ada']));
    $is('own kick', ['boot Ada'], $lines);
    $is('own unsafe', 422, $do(['action' => 'kick', 'name' => 'Ada Lovelace']));

    // Where Plans closed Players for a game the owner described, an administrator can still learn that this is why.
    $closed = function (?User $user) use ($app, $kernel, &$last, &$server): array {
        $app->forgetScopedInstances();
        $request = Request::create("/api/client/extensions/players/closed/$server->uuid", 'GET', server: ['HTTP_ACCEPT' => 'application/json']);
        $app->instance('request', $request);
        $app['auth']->forgetGuards();
        $user && $app['auth']->guard('web')->setUser($user->fresh());
        $last = $kernel->handle($request);

        return [$last->getStatusCode(), data_get(json_decode($last->getContent(), true), 'here')];
    };
    $is('closed: admin, own game', [200, true], $closed($admin));
    foreach ([['owner', $owner, 403], ['stranger', $stranger, 403], ['guest', null, 401]] as [$role, $user, $status]) {
        $is("closed: $role learns nothing", $status, $closed($user)[0]);
    }
    $become('Rust');
    $is('closed: admin, a game of ours', [200, false], $closed($admin));

    // What was done stands in the activity log of the panel.
    $events = ActivityLog::query()->where('event', 'like', 'server:players.%')->whereHas('subjects', fn ($query) => $query->where('subject_id', $server->id)->where('subject_type', $server->getMorphClass()))->pluck('event')->unique()->all();
    foreach (['kick-unsure', 'ban-unsure', 'say-unsure', 'note', 'note-gone', 'ban'] as $event) {
        $is("activity $event", true, in_array("server:players.$event", $events, true));
    }
} finally {
    foreach ($fakes as $process) {
        proc_terminate($process);
    }
    array_map(unlink(...), glob(__DIR__.'/fake-*.log') ?: []);
    if (isset($real)) {
        Daemon::swap($real);
    }
    $settings->setMany(array_filter($before, fn (mixed $value): bool => $value !== null) + ['profiles' => '']);
    $server = $server->fresh();
    $server->forceFill(['egg_id' => $base->id] + (isset($primary) ? ['allocation_id' => $primary] : []))->save();
    app(DeletesServers::class)->withForce()->delete($server->fresh());
    Allocation::query()->whereIn('id', $spare)->delete();
    foreach ($eggs as $egg) {
        $egg->delete();
    }
    User::query()->where('username', 'like', "plrg-$own-%")->get()->each->delete();
}

echo $wrong === 0 ? "$asked right\n" : "$wrong of $asked wrong\n";
exit($wrong === 0 ? 0 : 1);
