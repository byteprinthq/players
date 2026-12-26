<?php

// Everything through the real panel and a real node, on a server of its own that is deleted again. The test game is a pretended one.
// docker cp tests <panel>:/tmp/players-tests && docker exec <panel> php /tmp/players-tests/panel.php
declare(strict_types=1);

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Players\Names;
use Players\Ping;
use Players\Timed;
use Pterodactyl\Contracts\Servers\CreatesServers;
use Pterodactyl\Contracts\Servers\DeletesServers;
use Pterodactyl\Exceptions\Http\Connection\DaemonConnectionException;
use Pterodactyl\Facades\Daemon;
use Pterodactyl\Facades\Extensions;
use Pterodactyl\Models\ActivityLog;
use Pterodactyl\Models\Allocation;
use Pterodactyl\Models\Egg;
use Pterodactyl\Models\Subuser;
use Pterodactyl\Models\User;
use Pterodactyl\Services\Daemon\DaemonManager;

require '/app/vendor/autoload.php';
require __DIR__.'/writer.php';
$app = require '/app/bootstrap/app.php';

/** Stands before the real node and does something of its own at a chosen moment. */
final class Between
{
    /** @param  array<string, callable>  $before  @param  array<string, callable>  $after  @param  array<string, callable>  $instead */
    public function __construct(private readonly object $real, private readonly array $before = [], private readonly array $after = [], private readonly array $instead = []) {}

    public function __call(string $name, array $with): mixed
    {
        isset($this->before[$name]) && $this->before[$name](...$with);
        $answer = isset($this->instead[$name]) ? $this->instead[$name](...$with) : $this->real->$name(...$with);
        isset($this->after[$name]) && $this->after[$name](...$with);

        return in_array($name, ['server', 'files'], true) ? new self($answer, $this->before, $this->after, $this->instead) : $answer;
    }
}
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();
$app->bind(Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class, fn () => new class
{
    public function handle($request, $next)
    {
        return $next($request);
    }
});

// So many questions in a minute are too many for the panel otherwise.
foreach ([Illuminate\Routing\Middleware\ThrottleRequests::class, Illuminate\Routing\Middleware\ThrottleRequestsWithRedis::class] as $limit) {
    $app->bind($limit, fn () => new class
    {
        public function handle($request, $next)
        {
            return $next($request);
        }
    });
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
$ask = function (?User $user, string $method, string $path, array $body = []) use ($app, $kernel, &$last, &$server): int {
    $app->forgetScopedInstances();
    $request = Request::create("/api/client/servers/$server->uuid/extensions/players$path", $method, $method === 'GET' ? $body : [], server: ['HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/json'], content: $method === 'GET' ? null : json_encode($body));
    $app->instance('request', $request);
    $app['auth']->forgetGuards();
    if ($user) {
        $app['auth']->guard('web')->setUser($user->fresh());
    }
    $last = $kernel->handle($request);
    if ($last->getStatusCode() >= 500) {
        echo $last->getStatusCode(), " $path: ", substr($last->getContent(), 0, 600), "\n";
    }

    return $last->getStatusCode();
};
$json = function (?string $key = null) use (&$last): mixed {
    return data_get(json_decode($last->getContent(), true), $key);
};

$admin = User::query()->where('username', 'admin')->firstOrFail();
// A part of its own, so that two runs never meet.
$own = strtolower(Str::random(6));
$person = fn (string $name): User => User::query()->forceCreate(['uuid' => (string) Str::uuid(), 'username' => "players-$own-$name", 'email' => "players-$own-$name@example.test", 'name_first' => 'Players', 'name_last' => $name, 'password' => Str::random(60), 'language' => 'en', 'root_admin' => false]);
[$full, $viewer, $half, $none, $stranger, $alone] = [$person('full'), $person('viewer'), $person('half'), $person('none'), $person('stranger'), $person('alone')];
$server = app(CreatesServers::class)->create(['name' => "Players test $own", 'description' => '', 'owner_id' => $admin->id, 'egg_id' => Egg::query()->where('name', 'Test game')->value('id'), 'image' => '~byteprint-game:1', 'startup' => 'python /game.py', 'environment' => [],
    'memory' => 128, 'swap' => 0, 'disk' => 100, 'io' => 500, 'cpu' => 50, 'database_limit' => 0, 'allocation_limit' => 1, 'backup_limit' => 0, 'allocation_id' => Allocation::query()->whereNull('server_id')->where('port', '>', 59000)->orderByDesc('id')->value('id')]);
$settings = Extensions::settings('players');
$before = collect(['mojang', 'console', 'strict'])->mapWithKeys(fn (string $key): array => [$key => $settings->get($key)])->all();
$settings->setMany(['mojang' => true, 'console' => true, 'strict' => true]);

try {
    for ($wait = 0; $wait < 60 && $server->fresh()->status !== null; $wait++) {
        sleep(1);
    }
    $server = $server->fresh();
    $is('installed', null, $server->status);
    $daemon = Daemon::server($server);
    $files = $daemon->files();
    $state = function (string $want) use ($daemon, $server): bool {
        for ($wait = 0; $wait < 120; $wait++) {
            if (($daemon->details()['state'] ?? '') === $want) {
                Cache::forget("resources:$server->uuid");

                return true;
            }
            usleep(500_000);
        }

        return false;
    };
    $fresh = function () use ($server): void {
        foreach (['people', 'game', 'online', 'start'] as $what) {
            Cache::forget("players:$server->uuid:$what");
        }
        Cache::forget("resources:$server->uuid");
    };
    foreach ([[$full, ['control.console', 'file.read', 'file.read-content', 'file.update', 'ext.players.view', 'ext.players.moderate', 'ext.players.operator', 'ext.players.inventory']],
        [$viewer, ['file.read-content', 'ext.players.view']], [$half, ['file.read-content', 'ext.players.view', 'ext.players.moderate']], [$none, ['control.console', 'file.read-content', 'file.update']], [$alone, []]] as [$user, $rights]) {
        Subuser::query()->forceCreate(['user_id' => $user->id, 'server_id' => $server->id, 'permissions' => ['websocket.connect', ...$rights]]);
    }
    $state('running') || $daemon->power('start');
    $is('runs', true, $state('running'));
    sleep(3);
    $daemon->power('stop');
    $is('off', true, $state('offline'));

    // People in both places and forms.
    $alma = Names::offlineId('Alma');
    $benno = Names::offlineId('Benno');
    $lost = '7c2f6f0e-3b0a-4a51-9c5e-0d7a54b1c001';
    $files->createDirectory('players', '/world');
    $files->createDirectory('data', '/world/players');
    $files->createDirectory('stats', '/world/players');
    $files->putContent("/world/players/data/$alma.dat", newPerson('Alma', time() - 9_000_000, time() - 3600));
    $files->putContent("/world/players/stats/$alma.json", statistics(80));
    $files->putContent("/world/playerdata/$benno.dat", oldPerson());
    $files->putContent("/world/playerdata/$lost.dat", newPerson('Hidden_One', time() - 9_000_000, time() - 7200));
    $files->putContent('/world/playerdata/'.Names::offlineId('Cleo').'.dat', gzencode(str_repeat("\0", 20_000_000)));
    $files->putContent('/world/level.dat', levelDat());
    $files->putContent('/usercache.json', json_encode([['name' => 'Alma', 'uuid' => $alma, 'expiresOn' => '2027-01-22 00:00:00 +0000'], ['name' => 'Benno', 'uuid' => $benno], ['name' => 'Cleo', 'uuid' => Names::offlineId('Cleo')], ['name' => "Bad\nstop", 'uuid' => Names::offlineId('x')], 'x']));
    $files->putContent('/server.properties', "#keep me\nserver-port=1\nonline-mode=false\nwhite-list=false\nop-permission-level=3\nlevel-name=world\n");
    $fresh();

    // Rights.
    foreach (['' => [], '/here' => [], '/person' => ['who' => 'Alma'], '/history' => [], '/faces' => ['ids' => [$alma]]] as $path => $with) {
        $is("nobody $path", 401, $ask(null, 'GET', $path, $with));
        $is("stranger $path", 404, $ask($stranger, 'GET', $path, $with));
        $is("without $path", 403, $ask($none, 'GET', $path, $with));
        $is("viewer $path", 200, $ask($viewer, 'GET', $path, $with));
        $is("admin $path", 200, $ask($admin, 'GET', $path, $with));
    }
    $count = fn (): int => ActivityLog::query()->where('event', 'like', 'server:players.%')->count();
    $logged = $count();
    $is('nobody does', 401, $ask(null, 'POST', '/do', ['action' => 'ban', 'name' => 'Alma']));
    $is('stranger does', 404, $ask($stranger, 'POST', '/do', ['action' => 'ban', 'name' => 'Alma']));
    foreach (array_keys(Players\Rights::ACTIONS) as $action) {
        $all = ['action' => $action, 'name' => 'Alma', 'text' => 'x', 'on' => true, 'mode' => 'survival', 'other' => 'Benno', 'item' => 'dirt', 'world' => 'minecraft:overworld', 'x' => 1, 'y' => 70, 'z' => 1, 'amount' => 6, 'unit' => 'levels', 'slot' => 'container.0', 'mark' => str_repeat('0', 16), 'count' => 1];
        $is("viewer may not $action", 403, $ask($viewer, 'POST', '/do', $all));
        $is("without may not $action", 403, $ask($none, 'POST', '/do', $all));
        $is("half may not $action, files missing", 403, $ask($half, 'POST', '/do', $all));
    }
    $is('nothing logged', $logged, $count());

    // The list.
    // The scheduler of the panel: with nothing to lift it asks once and runs nothing.
    // The panel fills it when its console starts.
    $app->make(Illuminate\Contracts\Console\Kernel::class)->call('schedule:list');
    $jobs = array_values(array_filter($app->make(Illuminate\Console\Scheduling\Schedule::class)->events(), fn ($job): bool => str_starts_with((string) $job->description, 'players:')));
    $is('one job', ['players:lift'], array_column($jobs, 'description'));
    $is('every minute, inside the scheduler', ['* * * * *', false], [$jobs[0]->expression, $jobs[0]->runInBackground]);
    DB::beginTransaction();
    DB::table('plrs_bans')->delete();
    DB::table('plrs_log')->whereNotNull('lift_at')->delete();
    DB::flushQueryLog();
    DB::enableQueryLog();
    $is('nothing set up: does not run', [false, 1], [$jobs[0]->filtersPass($app), count(DB::getQueryLog())]);
    DB::disableQueryLog();
    Timed::keep($server, ['id' => $alma, 'name' => 'Alma'], time() + 30, '');
    $is('not before its time', false, $jobs[0]->filtersPass($app));
    DB::table('plrs_bans')->update(['next_at' => time()]);
    $is('on the second it is over', true, $jobs[0]->filtersPass($app));
    DB::table('plrs_bans')->delete();
    Players\Others\Store::add($server, null, 'n:zed', 'Zed', null, 'ban', '', time() + 30, time() + 30);
    $is('another game: not before its time', false, $jobs[0]->filtersPass($app));
    DB::table('plrs_log')->whereNotNull('lift_at')->update(['lift_at' => time()]);
    $is('another game: when it is over', true, $jobs[0]->filtersPass($app));
    DB::rollBack();

    $ask($viewer, 'GET', '');
    $is('java, off', ['java', 'offline', 'off'], [$json('game'), $json('state'), $json('online.source')]);
    $is('viewer can', ['items' => false, 'moderate' => false, 'operator' => false, 'inventory' => false], Illuminate\Support\Arr::only((array) $json('can'), ['items', 'moderate', 'operator', 'inventory']));
    $names = array_column($json('people'), 'name');
    sort($names);
    // The first is the damaged row: its id is real, its name is not shown.
    $is('everybody', [null, 'Alma', 'Benno', 'Cleo', 'Hidden_One'], $names);
    $is('search', 200, $ask($viewer, 'GET', '', ['search' => 'hidd']));
    $is('search found', ['Hidden_One'], array_column($json('people'), 'name'));
    foreach ([['show' => 'x'], ['sort' => 'id;drop'], ['page' => 0], ['search' => str_repeat('x', 65)], ['search' => ['x']]] as $n => $bad) {
        $is("wrong question $n", 422, $ask($viewer, 'GET', '', $bad));
    }

    // One person.
    $ask($viewer, 'GET', '/person', ['who' => $alma]);
    $is('card', [15, 17, 31, 'survival', 'minecraft:overworld', 23], [(int) $json('body.health'), $json('body.food'), $json('body.level'), $json('body.mode'), $json('body.place.world'), $json('statistics.deaths')]);
    $is('no items for a viewer', [null, null], [$json('body.hotbar'), $json('body.ender')]);
    $ask($full, 'GET', '/person', ['who' => $alma]);
    $is('items', ['Netherite sword', 5, 4], [$json('body.hotbar.0.name'), count($json('body.worn')), count($json('body.ender'))]);
    $ask($full, 'GET', '/person', ['who' => 'benno']);
    $is('old file', ['creative', 'Diamond helmet'], [$json('body.mode'), $json('body.worn.0.name')]);
    $is('bomb', 200, $ask($full, 'GET', '/person', ['who' => 'Cleo']));
    $is('bomb said', [true, null], [$json('unreadable'), $json('body')]);
    foreach (['Nobody', '../../server', "x\ny", '%'] as $who) {
        $is("unknown $who", 404, $ask($full, 'GET', '/person', ['who' => $who]));
    }
    $is('no question', 422, $ask($full, 'GET', '/person'));
    $is('faces wrong', 422, $ask($full, 'GET', '/faces', ['ids' => ['x']]));
    $is('faces drawn', 200, $ask($full, 'GET', '/faces', ['ids' => [$alma]]));
    $is('face of an offline id', [$alma => null], $json('faces'));

    // Changes in the files.
    $do = fn (array $body, ?User $by = null): int => $ask($by ?? $full, 'POST', '/do', $body);
    $read = fn (string $file): mixed => json_decode($files->getContent("/$file"), true);
    foreach ([[], ['action' => 'x', 'name' => 'Alma'], ['action' => 'ban'], ['action' => 'mode', 'name' => 'Alma', 'mode' => 'god'], ['action' => 'op', 'name' => 'Alma', 'level' => 9], ['action' => 'whitelist'], ['action' => 'ban', 'name' => ['x']], ['action' => 'ban', 'name' => "A\nstop"], ['action' => 'allow', 'name' => 'A B'], ['action' => 'ban', 'name' => 'Alma', 'text' => str_repeat('x', 500)]] as $n => $bad) {
        $is("wrong $n", 422, $do($bad));
    }
    $is('only while it runs', 409, $do(['action' => 'kick', 'name' => 'Alma']));
    $is('why', 'offline', $json('stop'));
    $files->putContent('/ops.json', json_encode([['uuid' => $benno, 'name' => 'Benno', 'level' => 4, 'bypassesPlayerLimit' => true, 'mine' => 'keep']]));
    $is('op', 200, $do(['action' => 'op', 'name' => 'Alma', 'level' => 2]));
    $is('op by file', 'file', $json('how'));
    $is('op lower', 200, $do(['action' => 'op', 'name' => 'Benno', 'level' => 1]));
    $is('ops', [['uuid' => $benno, 'name' => 'Benno', 'level' => 1, 'bypassesPlayerLimit' => true, 'mine' => 'keep'], ['uuid' => $alma, 'name' => 'Alma', 'level' => 2, 'bypassesPlayerLimit' => false]], array_map(function (array $row): array {
        return array_replace(array_intersect_key(['uuid' => 0, 'name' => 0, 'level' => 0, 'bypassesPlayerLimit' => 0, 'mine' => 0], $row), $row);
    }, $read('ops.json')));
    $is('deop', 200, $do(['action' => 'deop', 'name' => 'Benno']));
    $is('ops after', ['Alma'], array_column($read('ops.json'), 'name'));
    $is('allow somebody new', 200, $do(['action' => 'allow', 'name' => 'Newcomer']));
    $is('allow twice', 200, $do(['action' => 'allow', 'name' => 'newcomer']));
    $is('whitelist', [['uuid' => Names::offlineId('Newcomer'), 'name' => 'Newcomer']], $read('whitelist.json'));
    $is('floodgate', 409, $do(['action' => 'allow', 'name' => '.Bedrocker']));
    $is('ban', 200, $do(['action' => 'ban', 'name' => 'Benno', 'id' => $benno, 'text' => 'Tore down the bridge @a']));
    $is('bans', [$benno, 'Tore down the bridge @a', 'forever'], [$read('banned-players.json')[0]['uuid'], $read('banned-players.json')[0]['reason'], $read('banned-players.json')[0]['expires']]);
    $is('date', 1, preg_match('/^\d{4}-\d\d-\d\d \d\d:\d\d:\d\d \+0000$/', $read('banned-players.json')[0]['created']));
    $ask($viewer, 'GET', '', ['show' => 'banned']);
    $is('banned shown', ['Benno'], array_column($json('people'), 'name'));
    $is('unban', 200, $do(['action' => 'unban', 'name' => 'Benno', 'id' => $benno]));
    $is('unbanned', '[]', $files->getContent('/banned-players.json'));
    $is('list on', 200, $do(['action' => 'whitelist', 'on' => true]));
    $is('settings', "#keep me\nserver-port=1\nonline-mode=false\nwhite-list=true\nop-permission-level=3\nlevel-name=world\n", $files->getContent('/server.properties'));
    $files->putContent('/ops.json', '[{"uuid": broken');
    $is('broken', 409, $do(['action' => 'op', 'name' => 'Benno']));
    $is('broken why', ['broken', 'ops.json'], [$json('stop'), $json('about')]);
    $is('broken untouched', '[{"uuid": broken', $files->getContent('/ops.json'));
    $ask($viewer, 'GET', '');
    $is('broken said', ['ops.json' => 'broken'], $json('problems'));
    $files->putContent('/ops.json', '[]');
    $is('unknown id', 404, $do(['action' => 'ban', 'name' => 'Alma', 'id' => $server->uuid]));
    $files->putContent('/server.properties', "server-port=1\nonline-mode=true\n");
    $is('real id', 200, $do(['action' => 'allow', 'name' => 'notch']));
    $is('real id written', '069a79f4-44e9-4726-a5be-fca90e38aaf5', last($read('whitelist.json'))['uuid']);
    $is('nobody at Mojang', 404, $do(['action' => 'allow', 'name' => 'zz_nobody_zz9']));
    $settings->setMany(['mojang' => false]);
    $is('Mojang off', 409, $do(['action' => 'allow', 'name' => 'jeb_']));
    $settings->setMany(['mojang' => true]);
    $is('logged', true, $count() > $logged);
    $is('logged what', ['name' => 'notch'], ActivityLog::query()->where('event', 'server:players.allow')->latest('id')->first()->properties->only(['name'])->all());

    // One file that cannot be read takes nothing else with it.
    $reads = ['' => [], '/here' => [], '/person' => ['who' => 'Alma'], '/history' => [], '/faces' => ['ids' => [$alma]]];
    $good = ['server.properties' => "server-port=1\nonline-mode=false\nwhite-list=true\n", 'usercache.json' => json_encode([['name' => 'Alma', 'uuid' => $alma], ['name' => 'Benno', 'uuid' => $benno], ['name' => 'Cleo', 'uuid' => Names::offlineId('Cleo')]]),
        'whitelist.json' => '[{"uuid":"'.$alma.'","name":"Alma"}]', 'ops.json' => '[]', 'banned-players.json' => '[]'];
    $mend = function () use ($files, $good): void {
        foreach ($good as $name => $text) {
            $files->putContent("/$name", $text);
        }
    };
    $mend();
    foreach (['server.properties' => ["\0\1\2 nothing", "#x\n".str_repeat("#0123456789\n", 100_000)], 'usercache.json' => ['[{"name": "Al', '['.str_repeat('{"name":"Alma"},', 300_000).'{}]'],
        'whitelist.json' => ['{"a":1}', str_repeat(' ', 4_200_000)], 'ops.json' => ['x', str_repeat(' ', 4_200_000)], 'banned-players.json' => ['[1]', str_repeat(' ', 4_200_000)]] as $name => [$bad, $big]) {
        foreach (['broken' => $bad, 'large' => $big, 'unread' => null] as $why => $text) {
            if ($text === null) {
                // A folder with the name of the file: the node cannot read it as one.
                $files->deleteFiles('/', [$name]);
                $files->createDirectory($name, '/');
            } else {
                $files->putContent("/$name", $text);
            }
            foreach ($reads as $path => $with) {
                $fresh();
                $is("$name $why $path", 200, $ask($viewer, 'GET', $path, $with));
            }
            $fresh();
            $ask($viewer, 'GET', '');
            $is("$name $why said", [$name => $why], $json('problems'));
            $is("$name $why, the rest is there", ['java', true, true], [$json('game'), in_array($alma, array_column($json('people'), 'id'), true), $json('counts.all') >= 4]);
            if ($name === 'server.properties') {
                $is("$name $why, no guess", [409, $why, null], [$do(['action' => 'allow', 'name' => 'Newcomer']), $json('stop'), null]);
                $is("$name $why, switch", true, $do(['action' => 'whitelist', 'on' => false]) >= 400 && $json('stop') === $why);
            } elseif ($name === 'ops.json') {
                $is("$name $why, not written", true, $do(['action' => 'op', 'name' => 'Alma']) >= 400 && $json('stop') === $why);
            }
            if ($text === null) {
                $files->deleteFiles('/', [$name]);
            }
            $mend();
        }
    }
    $fresh();
    $ask($viewer, 'GET', '');
    $is('nothing wrong any more', [], $json('problems'));
    $files->putContent("/world/players/stats/$alma.json", '{"stats": broken');
    $ask($viewer, 'GET', '/person', ['who' => 'Alma']);
    $is('damaged statistics leave the rest', [true, 17, null], [$json('unreadable'), $json('body.food'), $json('statistics')]);
    $files->putContent("/world/players/stats/$alma.json", statistics(80));

    // Every route with each right alone, and each of ours next to seeing.
    $actions = Players\Rights::ACTIONS;
    $give = function (array $rights) use ($alone, $server): void {
        Subuser::query()->where('user_id', $alone->id)->where('server_id', $server->id)->firstOrFail()->forceFill(['permissions' => ['websocket.connect', ...$rights]])->save();
    };
    // The name is one the game does not take, so that whoever may do it changes nothing.
    $try = fn (string $action): int => $do(['action' => $action, 'name' => 'no name', 'text' => 'x', 'on' => true, 'mode' => 'survival', 'other' => 'Benno', 'item' => 'dirt', 'world' => 'minecraft:overworld', 'x' => 1, 'y' => 70, 'z' => 1, 'amount' => 6, 'unit' => 'levels', 'slot' => 'container.0', 'mark' => str_repeat('0', 16), 'count' => 1], $alone);
    $matrix = function (string $where, string $needs) use ($settings, $give, $try, $is, $ask, $alone, $reads, $actions, $json): void {
        $ours = ['ext.players.view', 'ext.players.moderate', 'ext.players.operator', 'ext.players.inventory'];
        foreach ([true, false] as $strict) {
            $settings->setMany(['strict' => $strict]);
            $mode = $where.($strict ? ', strict' : ', not strict');
            foreach ([...$ours, 'file.read-content', 'file.update', 'control.console'] as $right) {
                $give([$right]);
                $sees = ! $strict && $right === 'ext.players.view';
                foreach ($reads as $path => $with) {
                    $is("$mode: $right alone $path", $sees ? 200 : 403, $ask($alone, 'GET', $path, $with));
                }
                foreach ($actions as $action => $_) {
                    $is("$mode: $right alone $action", 403, $try($action));
                }
            }
            // Everything but seeing.
            $give([...array_slice($ours, 1), 'file.read-content', 'file.update', 'control.console']);
            foreach ($reads as $path => $with) {
                $is("$mode: without view $path", 403, $ask($alone, 'GET', $path, $with));
            }
            foreach ($actions as $action => $_) {
                $is("$mode: without view $action", 403, $try($action));
            }
            foreach (['moderate', 'operator', 'inventory'] as $right) {
                $give(['ext.players.view', "ext.players.$right", ...($strict ? ['file.read-content', $needs] : [])]);
                $is("$mode: view and $right sees", 200, $ask($alone, 'GET', ''));
                $is("$mode: view and $right can", ['items' => $right === 'inventory', 'moderate' => $right === 'moderate', 'operator' => $right === 'operator', 'inventory' => $right === 'inventory'], Illuminate\Support\Arr::only((array) $json('can'), ['items', 'moderate', 'operator', 'inventory']));
                $ask($alone, 'GET', '/person', ['who' => 'Alma']);
                $is("$mode: view and $right items", $right === 'inventory', $json('body.hotbar') !== null);
                foreach ($actions as $action => $wanted) {
                    $is("$mode: view and $right $action", $wanted === $right, $try($action) !== 403);
                }
                if ($strict) {
                    $give(['ext.players.view', "ext.players.$right", 'file.read-content', $needs === 'file.update' ? 'control.console' : 'file.update']);
                    foreach ($actions as $action => $_) {
                        $is("$mode: $right with the wrong right of the panel $action", 403, $try($action));
                    }
                }
            }
        }
        $settings->setMany(['strict' => true]);
    };
    $matrix('off', 'file.update');
    $mend();
    $fresh();

    $newest = fn (): ActivityLog => ActivityLog::query()->where('event', 'like', 'server:players.%')->whereHas('subjects', fn ($query) => $query->where('subject_id', $server->id)->where('subject_type', $server->getMorphClass()))->latest('id')->first();
    // Bans for a time, while the server is off.
    $ends = fn (): object => DB::table('plrs_bans')->where('server_id', $server->id);
    $past = function () use ($ends): void {
        $ends()->update(['until' => time() - 5, 'next_at' => time() - 5]);
        Timed::run();
    };
    foreach ([0, 8761, 'x'] as $bad) {
        $is("wrong length $bad", 422, $do(['action' => 'ban', 'name' => 'Benno', 'hours' => $bad]));
    }
    $is('timed ban', 200, $do(['action' => 'ban', 'name' => 'Benno', 'id' => $benno, 'text' => 'Rest', 'hours' => 24]));
    $end = $read('banned-players.json')[0]['expires'];
    $is('the end is in the file', [1, true], [preg_match('/^\d{4}-\d\d-\d\d \d\d:\d\d:\d\d \+0000$/', $end), abs(strtotime($end) - time() - 86_400) < 60]);
    $is('timed ban logged', 'server:players.ban-until', $newest()->event);
    $ask($viewer, 'GET', '', ['show' => 'banned']);
    $is('the end is shown', [$end], array_column(array_column($json('people'), 'ban'), 'expires'));
    Timed::run();
    $is('not before its time', 1, count($read('banned-players.json')));
    $past();
    $is('lifted, off', [[], 0, 'server:players.lifted'], [$read('banned-players.json'), $ends()->count(), $newest()->event]);
    $do(['action' => 'ban', 'name' => 'Benno', 'id' => $benno, 'hours' => 1]);
    $files->putContent('/banned-players.json', json_encode([['uuid' => $benno, 'name' => 'Benno', 'created' => '2026-12-01 10:00:00 +0000', 'source' => 'Alma', 'expires' => 'forever', 'reason' => 'Another one']]));
    $past();
    $is('the ban of somebody else stays', [1, 0], [count($read('banned-players.json')), $ends()->count()]);
    $do(['action' => 'ban', 'name' => 'Benno', 'id' => $benno, 'hours' => 1]);
    $do(['action' => 'ban', 'name' => 'Benno', 'id' => $benno]);
    $is('for good forgets the end', ['forever', 0], [$read('banned-players.json')[0]['expires'], $ends()->count()]);
    $do(['action' => 'ban', 'name' => 'Benno', 'id' => $benno, 'hours' => 1]);
    $files->putContent('/banned-players.json', '[{');
    $past();
    $is('damaged: kept for later', [1, true], [$ends()->count(), $ends()->value('next_at') > time()]);
    $files->putContent('/banned-players.json', '[]');
    $past();
    $is('lifted by hand: nothing left', 0, $ends()->count());
    $is('a space', [422, 'space'], [$do(['action' => 'allow', 'name' => '.Lina Kh']), $json('stop')]);
    Daemon::swap(new Between(Daemon::getFacadeRoot(), instead: ['details' => fn () => throw new DaemonConnectionException(new RuntimeException('gone'))]));
    $node = [$do(['action' => 'allow', 'name' => 'Alma']), $json('stop')];
    Daemon::clearResolvedInstance(DaemonManager::class);
    app()->forgetInstance(DaemonManager::class);
    $is('the node is away', [502, 'node'], $node);

    // The server starts in the moment the file is written.
    $real = Daemon::getFacadeRoot();
    $files->putContent('/ops.json', '[]');
    $started = false;
    Daemon::swap(new Between($real, after: ['putContent' => function () use ($daemon, $state, &$started): void {
        if (! $started) {
            $started = true;
            $daemon->power('start');
            $state('running');
        }
    }]));
    $lines = $count();
    $is('started meanwhile: not written', [409, 'started'], [$do(['action' => 'op', 'name' => 'Benno', 'level' => 2]), $json('stop')]);
    Daemon::swap($real);
    $is('started meanwhile: the list is as it was, and nothing is logged', ['[]', $lines], [trim($files->getContent('/ops.json')), $count()]);
    $daemon->power('stop');
    $is('off before the next try', true, $state('offline'));
    // It starts right after the file took its place: that is told, as not sure.
    $started = false;
    Daemon::swap(new Between($real, after: ['renameFiles' => function (?string $root, array $moves) use ($daemon, $state, &$started): void {
        if (! $started && str_ends_with($moves[0]['from'], '.byp-new')) {
            $started = true;
            $daemon->power('start');
            $state('running');
        }
    }]));
    $is('started right after', [200, 'file', null], [$do(['action' => 'op', 'name' => 'Benno', 'level' => 2]), $json('how'), $json('ok')]);
    Daemon::swap($real);
    $is('logged as not sure', ['server:players.op-meanwhile', 'Benno'], [$newest()->event, $newest()->properties['name'] ?? null]);
    $daemon->power('stop');
    $is('off again', true, $state('offline'));
    // It starts right before, and the file is left alone.
    $files->putContent('/ops.json', '[]');
    $asks = 0;
    $lines = $count();
    Daemon::swap(new Between($real, before: ['details' => function () use ($daemon, $state, &$asks): void {
        if (++$asks === 2) {
            $daemon->power('start');
            $state('running');
        }
    }]));
    $is('started just before', [409, 'between'], [$do(['action' => 'op', 'name' => 'Benno', 'level' => 2]), $json('stop')]);
    Daemon::swap($real);
    $is('not written, not logged', ['[]', $lines], [trim($files->getContent('/ops.json')), $count()]);
    $daemon->power('stop');
    $is('off once more', true, $state('offline'));
    // Something else is in the file after the write, while it is off: the old contents come back.
    Daemon::swap(new Between($real, instead: ['putContent' => function (string $path, string $text) use ($files): void {
        $files->putContent($path, $text === '[]' ? $text : 'half');
    }]));
    $is('not written whole', [502, 'not_written'], [$do(['action' => 'op', 'name' => 'Benno', 'level' => 2]), $json('stop')]);
    Daemon::swap($real);
    $is('the old one is back', '[]', $files->getContent('/ops.json'));
    // Somebody else changes the list while the new one is written beside it: theirs stays.
    $theirs = '[{"uuid":"'.$alma.'","name":"Alma","level":1,"bypassesPlayerLimit":false}]';
    Daemon::swap(new Between($real, after: ['putContent' => function () use ($files, $theirs): void {
        $files->putContent('/ops.json', $theirs);
    }]));
    $is('changed in between', [409, 'list_changed'], [$do(['action' => 'op', 'name' => 'Benno', 'level' => 2]), $json('stop')]);
    Daemon::swap($real);
    $is('their list stays, nothing beside it', [$theirs, false], [$files->getContent('/ops.json'), in_array('ops.json.byp-new', array_column($files->getDirectory('/'), 'name'), true)]);
    // It breaks off between the two steps, as when the node dies there: only the moved file is left, and the next look puts it back.
    $files->putContent('/ops.json', '[]');
    $moves = 0;
    Daemon::swap(new Between($real, before: ['renameFiles' => function () use (&$moves): void {
        if (++$moves > 1) {
            throw new DaemonConnectionException(new RuntimeException('gone'));
        }
    }]));
    $is('broke off in between', 502, $do(['action' => 'op', 'name' => 'Benno', 'level' => 2]));
    Daemon::swap($real);
    $is('only the moved one is left', false, in_array('ops.json', array_column($files->getDirectory('/'), 'name'), true));
    $fresh();
    $ask($viewer, 'GET', '');
    $is('the next look puts it back', '[]', trim($files->getContent('/ops.json')));

    // While it runs. The pretended game does not know the question that goes behind a command, so what every Java server says to it is put in here.
    $lines = $known = $daemon->logs();
    $follow = function () use ($daemon, &$lines, &$known): array {
        $now = $daemon->logs();
        array_push($lines, ...Players\Console::after($known, $now));
        $known = $now;

        return array_slice($lines, -100);
    };
    $real = new Between($real, instead: ['logs' => $follow, 'commands' => function (array|string $sent) use ($daemon, $follow, &$lines): void {
        $word = '/^data get storage (byp:\w+)$/';
        $daemon->commands(preg_grep($word, (array) $sent, PREG_GREP_INVERT));
        usleep(400_000);
        $follow();
        foreach (preg_grep($word, (array) $sent) as $line) {
            $lines[] = '[12:00:00] [Server thread/INFO]: Storage '.substr($line, 17).' has the following contents: {}';
        }
    }]);
    Daemon::swap($real);
    // The pretended game itself stumbles over a damaged row.
    $files->putContent('/usercache.json', json_encode([['name' => 'Alma', 'uuid' => $alma], ['name' => 'Benno', 'uuid' => $benno]]));
    $files->putContent('/logs/2026-12-20-1.log', "[10:00:00] [Server thread/INFO]: Starting minecraft server version 26.4.1\n[11:00:00] [Server thread/INFO]: Alma joined the game\n[12:00:00] [Server thread/INFO]: Alma left the game\n");
    $daemon->power('start');
    $is('runs again', true, $state('running'));
    sleep(4);
    $fresh();
    $ask($full, 'GET', '');
    $is('three on', [3, 'console', true], [$json('online.count'), $json('online.source'), $json('online.whole')]);
    $on = $json('online.names')[0];
    $here = $json('online.names');
    $ask($full, 'GET', '', ['show' => 'offline']);
    $is('who is not on', [$json('counts.all') - 3, 0], [$json('counts.offline'), count(array_intersect($here, array_column($json('people'), 'name')))]);
    $is('nobody of them is on', [], array_filter(array_column($json('people'), 'online')));
    $is('can now', ['items' => true, 'moderate' => true, 'operator' => true, 'inventory' => true], Illuminate\Support\Arr::only((array) $json('can'), ['items', 'moderate', 'operator', 'inventory']));
    $is('half cannot', 403, $do(['action' => 'kick', 'name' => $on], $half));
    $settings->setMany(['strict' => false]);
    $is('half can when the owner says so', 200, $do(['action' => 'kick', 'name' => $on, 'text' => "Bye\nstop"], $half));
    $settings->setMany(['strict' => true]);
    $is('said', ['command', true, "Kicked $on: Bye stop"], [$json('how'), $json('ok'), $json('said')]);
    $is('still running', 'running', $daemon->details()['state']);
    $ask($full, 'GET', '');
    $is('two on', 2, $json('online.count'));
    $is('nobody there', 200, $do(['action' => 'kick', 'name' => $on]));
    $is('it did not', [false, 'No player was found'], [$json('ok'), $json('said')]);
    $is('ban', 200, $do(['action' => 'ban', 'name' => 'Benno', 'text' => 'Griefing']));
    $is('ban said', 'Banned Benno: Griefing', $json('said'));
    $is('banned in the file', 'Griefing', $read('banned-players.json')[0]['reason']);
    $is('op with another level', 409, $do(['action' => 'op', 'name' => 'Alma', 'level' => 1]));
    $is('op', 200, $do(['action' => 'op', 'name' => 'Alma', 'level' => 4]));
    $is('allow', 200, $do(['action' => 'allow', 'name' => 'Efe']));
    $is('bad item', 422, $do(['action' => 'give', 'name' => 'Alma', 'item' => "dirt\nstop"]));
    $matrix('running', 'control.console');
    $fresh();
    // The server says nothing, or cannot be asked any more: that is not "done".
    foreach (['silent' => fn (): array => ['the same as before'], 'lost' => function () use (&$asks): array {
        return $asks++ === 0 ? [] : throw new DaemonConnectionException(new RuntimeException('gone'));
    }] as $how => $logs) {
        $asks = 0;
        Daemon::swap(new Between($real, instead: ['logs' => $logs]));
        $is("$how", [200, null], [$do(['action' => 'kick', 'name' => 'Nobody_here', 'text' => 'Bye']), $json('ok')]);
        Daemon::swap($real);
        $is("$how, logged as not sure", ['server:players.kick-unsure', 'Nobody_here'], [$newest()->event, $newest()->properties['name'] ?? null]);
    }
    foreach (['en', 'ar', 'de', 'fr', 'es', 'ru', 'zh-Hans'] as $language) {
        foreach (['kick-unsure', 'op-meanwhile', 'ban-until', 'lifted'] as $word) {
            $is("$language has $word", true, str_contains((string) trans("activity.server.players.$word", ['name' => 'WHAT', 'until' => 'x'], $language), 'WHAT'));
        }
    }
    // The console repeats the line that was typed: no answer.
    $asks = 0;
    Daemon::swap(new Between($real, instead: ['logs' => function () use (&$asks): array {
        return $asks++ === 0 ? ['a'] : ['a', 'whitelist add Alma'];
    }]));
    $is('an echo is no answer', [200, null, null], [$do(['action' => 'allow', 'name' => 'Alma']), $json('ok'), $json('said')]);
    Daemon::swap($real);
    // Bans for a time, while it runs.
    $is('timed ban, running', [200, true], [$do(['action' => 'ban', 'name' => 'Lifted_one', 'text' => 'Rest', 'hours' => 1]), $json('ok')]);
    $row = array_find($read('banned-players.json'), fn (array $one): bool => $one['name'] === 'Lifted_one');
    $is('the server knows no end', 'forever', $row['expires']);
    $is('we do', $row['created'], $ends()->value('created'));
    $ask($viewer, 'GET', '', ['show' => 'banned', 'search' => 'lifted']);
    $is('the end is shown, running', true, abs(strtotime($json('people.0.ban.expires')) - time() - 3600) < 60);
    $past();
    $is('lifted, running', [null, 0], [array_find($read('banned-players.json'), fn (array $one): bool => $one['name'] === 'Lifted_one'), $ends()->count()]);
    $is('mode reaches the console', 200, $do(['action' => 'mode', 'name' => 'Alma', 'mode' => 'creative']));
    $is('mode, which the pretended game does not know', [false, 'version'], [$json('ok'), $json('why')]);

    // Days.
    $is('day', 200, $ask($viewer, 'GET', '/history', ['day' => '2026-12-20']));
    $is('day found', [['Alma', '2026-12-20T11:00:00', '2026-12-20T12:00:00', 'left']], array_map(fn (array $one): array => [$one['name'], $one['from'], $one['to'], $one['end']], $json('visits')));
    $is('today', 200, $ask($viewer, 'GET', '/history'));
    $is('today found', true, count($json('visits')) >= 3 && $json('most') === 3);
    $is('wrong day', 422, $ask($viewer, 'GET', '/history', ['day' => '20-12-2026']));

    // The pretended server answers pings, but not where the panel can reach it. A listener of our own stands in for one that can.
    $child = pcntl_fork();
    if ($child === 0) {
        $line = stream_socket_server('tcp://127.0.0.1:39123');
        $talk = stream_socket_accept($line, 10);
        fread($talk, 1024);
        $body = '{"players":{"max":20,"online":1,"sample":[{"name":"Alma","id":"'.$alma.'"}]},"description":"'.str_repeat('x', 200).'"}';
        $varint = fn (int $n): string => chr($n & 127 | 128).chr($n >> 7);
        $body = "\0".$varint(strlen($body)).$body;
        foreach (str_split($varint(strlen($body)).$body, 50) as $part) {
            fwrite($talk, $part);
            usleep(2000);
        }
        posix_kill(getmypid(), SIGKILL);
    }
    usleep(300_000);
    $is('ping', ['count' => 1, 'max' => 20, 'people' => [['name' => 'Alma', 'id' => $alma]]], Ping::ask('127.0.0.1', 39123));
    pcntl_waitpid($child, $status);
    $is('ping, nobody answers', null, Ping::ask('127.0.0.1', 39124));

    // Bedrock.
    $daemon->power('stop');
    $state('offline');
    $files->deleteFiles('/', ['usercache.json', 'ops.json', 'whitelist.json', 'banned-players.json']);
    $files->putContent('/server.properties', "server-name=Test\nserver-port=19132\nserver-portv6=19133\nallow-list=false\nlevel-name=Bedrock level\n");
    $files->putContent('/allowlist.json', '[{"ignoresPlayerLimit":true,"name":"Mia Fox","xuid":"2535400000000001"}]');
    $files->putContent('/permissions.json', '[{"permission":"operator","xuid":"2535400000000001"}]');
    $fresh();
    $ask($full, 'GET', '');
    $is('bedrock', ['bedrock', 'Mia Fox', 1, true], [$json('game'), $json('people.0.name'), $json('people.0.op'), $json('people.0.allowed')]);
    $is('bedrock allow', 200, $do(['action' => 'allow', 'name' => 'Leo Bär 7']));
    $is('bedrock allowlist', ['ignoresPlayerLimit' => false, 'name' => 'Leo Bär 7'], $read('allowlist.json')[1]);
    $is('bedrock deop', 200, $do(['action' => 'deop', 'name' => 'Mia Fox', 'id' => '2535400000000001']));
    $is('bedrock permissions', [], $read('permissions.json'));
    $is('bedrock op', 200, $do(['action' => 'op', 'name' => 'Mia Fox', 'id' => '2535400000000001']));
    $is('bedrock op written', [['permission' => 'operator', 'xuid' => '2535400000000001']], $read('permissions.json'));
    $is('bedrock op without a number', 409, $do(['action' => 'op', 'name' => 'Leo Bär 7']));
    $is('bedrock ban', 422, $do(['action' => 'ban', 'name' => 'Mia Fox']));
    $is('bedrock list on', 200, $do(['action' => 'whitelist', 'on' => true]));
    $is('bedrock settings', true, str_contains($files->getContent('/server.properties'), 'allow-list=true'));

    $files->deleteFiles('/', ['server.properties', 'allowlist.json', 'permissions.json']);
    $fresh();
    $ask($full, 'GET', '');
    $is('no game', null, $json('game'));
    $is('no game, no change', 409, $do(['action' => 'allow', 'name' => 'Alma']));
} finally {
    $settings->setMany(array_filter($before, fn (mixed $value): bool => $value !== null) + ['mojang' => true, 'console' => true, 'strict' => true]);
    app(DeletesServers::class)->withForce()->delete($server->fresh());
    User::query()->where('username', 'like', "players-$own-%")->delete();
}
echo $wrong ? "$wrong of $asked wrong\n" : "$asked right\n";
exit($wrong ? 1 : 0);
